<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\TrialSlot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

class Slice1AuthAndTrialBlockerTest extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_new_google_parent_requires_profile_completion_then_completes_wa_and_pdp(): void
    {
        config([
            'services.google.mode' => 'live',
            'services.google.client_id' => 'client-123.apps.googleusercontent.com',
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/tokeninfo*' => Http::response([
                'aud' => 'client-123.apps.googleusercontent.com',
                'iss' => 'https://accounts.google.com',
                'sub' => 'sub-parent-001',
                'email' => 'ortu.baru@gmail.com',
                'email_verified' => 'true',
                'name' => 'Ibu Baru',
                'picture' => 'https://lh3.googleusercontent.com/a/photo',
            ], 200),
        ]);

        $this->postJson('/api/auth/google', ['id_token' => 'jwt-new-parent'])
            ->assertCreated()
            ->assertJsonPath('user.roles.0', 'parent')
            ->assertJsonPath('user.needs_profile_completion', true);

        $user = User::where('email', 'ortu.baru@gmail.com')->firstOrFail();
        $this->assertNull($user->phone);
        $this->assertNull($user->pdp_consented_at);

        // Must reject without UU PDP consent or valid phone.
        Sanctum::actingAs($user);
        $this->postJson('/api/me/complete-profile', [
            'name' => 'Ibu Baru',
            'phone' => '123',
            'consent' => false,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['phone', 'consent']);

        // Completing profile flips needs_profile_completion to false.
        $this->postJson('/api/me/complete-profile', [
            'name' => 'Ibu Baru Lengkap',
            'phone' => '081234567890',
            'consent' => true,
        ])->assertOk()
            ->assertJsonPath('data.name', 'Ibu Baru Lengkap')
            ->assertJsonPath('data.phone', '081234567890')
            ->assertJsonPath('data.needs_profile_completion', false);

        $this->assertNotNull($user->fresh()->pdp_consented_at);
    }

    public function test_google_login_preserves_all_existing_staff_roles_without_profile_gate(): void
    {
        config([
            'services.google.mode' => 'live',
            'services.google.client_id' => 'client-123.apps.googleusercontent.com',
        ]);

        $roles = ['management', 'finance', 'hr', 'trainer', 'developer'];
        $staffByRole = [];
        $tokenPayloads = [];

        foreach ($roles as $idx => $role) {
            $email = "{$role}.demo@gmail.com";
            $staff = $this->makeUser($role);
            $staff->update(['email' => $email, 'phone' => null]);
            $staffByRole[$role] = $staff;
            $tokenPayloads["jwt-{$role}"] = [
                'aud' => 'client-123.apps.googleusercontent.com',
                'iss' => 'https://accounts.google.com',
                'sub' => "sub-staff-{$idx}",
                'email' => $email,
                'email_verified' => 'true',
                'name' => ucfirst($role).' User',
            ];
        }

        // Register a single dynamic Http::fake handler so each token returns its own payload.
        Http::fake(function (HttpRequest $request) use ($tokenPayloads) {
            $token = (string) ($request['id_token'] ?? '');
            if (isset($tokenPayloads[$token])) {
                return Http::response($tokenPayloads[$token], 200);
            }

            return Http::response(['error' => 'invalid_token'], 400);
        });

        foreach ($roles as $idx => $role) {
            $this->postJson('/api/auth/google', ['id_token' => "jwt-{$role}"])
                ->assertOk()
                ->assertJsonPath('user.roles.0', $role)
                ->assertJsonPath('user.needs_profile_completion', false);

            $this->assertSame("sub-staff-{$idx}", $staffByRole[$role]->fresh()->google_id);
        }
    }

    public function test_google_live_handles_connection_exception_with_422_instead_of_500(): void
    {
        config([
            'services.google.mode' => 'live',
            'services.google.client_id' => 'client-123.apps.googleusercontent.com',
        ]);

        Http::fake(fn () => throw new ConnectionException('cURL error 28: timeout'));

        $this->postJson('/api/auth/google', ['id_token' => 'jwt-any'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['google']);
    }

    public function test_trial_registration_normalizes_email_and_handles_turnstile_connection_error(): void
    {
        $branch = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $trainer = $this->makeUser('trainer');
        $slot = TrialSlot::create([
            'branch_id' => $branch->id,
            'program_id' => $program->id,
            'trainer_id' => $trainer->id,
            'starts_at' => now()->addDays(2),
            'capacity' => 5,
            'is_open' => true,
        ]);

        // Single stateful fake handler: fails on first call, succeeds on second call.
        config(['services.turnstile.mode' => 'live', 'services.turnstile.secret_key' => 'secret-live']);
        $simulateNetworkDown = true;
        Http::fake(function () use (&$simulateNetworkDown) {
            if ($simulateNetworkDown) {
                throw new ConnectionException('Turnstile unreachable');
            }

            return Http::response(['success' => true], 200);
        });

        $payload = [
            'parent_name' => 'Ibu Dini',
            'parent_email' => '  DINI.TEST@GMAIL.COM  ',
            'parent_phone' => '081234567890',
            'name' => 'Fajar',
            'education_level' => 'sd',
            'origin_school' => 'SDN 1 Bandung',
            'trial_slot_id' => $slot->id,
            'consent' => true,
            'cf_turnstile_response' => 'tok-123',
        ];

        // Live Turnstile connection failure returns clean 422 (not 500).
        $this->postJson('/api/public/trial-registrations', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cf_turnstile_response']);

        // When Turnstile succeeds, email is lowercased and pdp_consented_at is persisted.
        $simulateNetworkDown = false;
        $this->postJson('/api/public/trial-registrations', $payload)
            ->assertCreated()
            ->assertJsonPath('data.parent_email', 'dini.test@gmail.com');

        $parent = User::where('email', 'dini.test@gmail.com')->firstOrFail();
        $this->assertNotNull($parent->pdp_consented_at);
    }
}
