<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\EmployeeProfile;
use App\Models\TrialSlot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

class Wave1AuthIdentityAndSecurityTest extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_google_only_user_manual_login_returns_specific_code_and_can_set_first_password_without_current(): void
    {
        config(['services.google.mode' => 'mock']);

        // 1. Register new Google user -> has_password=false
        $googleRes = $this->postJson('/api/auth/google', [
            'mock_email' => '  Ortu.Google@Gmail.com ',
            'mock_name' => 'Ibu Google',
        ])->assertCreated()
            ->assertJsonPath('user.has_password', false)
            ->assertJsonPath('user.has_google', true)
            ->assertJsonPath('user.needs_profile_completion', true);

        // 2. Attempting manual email+password login returns GOOGLE_ONLY_ACCOUNT (422)
        $this->postJson('/api/login', [
            'email' => 'ortu.google@gmail.com',
            'password' => 'sembarang123',
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'GOOGLE_ONLY_ACCOUNT');

        // 3. Setting first password via PUT /api/me/password succeeds WITHOUT current_password
        $user = User::where('email', 'ortu.google@gmail.com')->firstOrFail();
        Sanctum::actingAs($user);

        $this->putJson('/api/me/password', [
            'password' => 'rahasia1234',
            'password_confirmation' => 'rahasia1234',
        ])->assertOk()
            ->assertJsonPath('user.has_password', true);

        // 4. Now manual login with new password works cleanly!
        $this->postJson('/api/login', [
            'email' => 'ORTU.GOOGLE@gmail.com',
            'password' => 'rahasia1234',
        ])->assertOk()
            ->assertJsonPath('user.has_password', true);

        // 5. Subsequent password change DOES require current_password
        Sanctum::actingAs($user->fresh());
        $this->putJson('/api/me/password', [
            'password' => 'barulagi1234',
            'password_confirmation' => 'barulagi1234',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');
    }

    public function test_complete_profile_accepts_optional_first_password_and_trial_parent_gets_password_not_set_code(): void
    {
        config(['services.google.mode' => 'mock']);
        Notification::fake();

        // A. Complete profile with optional password
        $this->postJson('/api/auth/google', [
            'mock_email' => 'onboard.pwd@gmail.com',
            'mock_name' => 'Ayah Onboard',
        ])->assertCreated();

        $gUser = User::where('email', 'onboard.pwd@gmail.com')->firstOrFail();
        Sanctum::actingAs($gUser);

        $this->postJson('/api/me/complete-profile', [
            'name' => 'Ayah Onboard',
            'phone' => '+6281234567890',
            'consent' => true,
            'password' => 'sandipertama1',
            'password_confirmation' => 'sandipertama1',
        ])->assertOk()
            ->assertJsonPath('data.has_password', true)
            ->assertJsonPath('data.needs_profile_completion', false);

        $this->postJson('/api/login', [
            'email' => 'onboard.pwd@gmail.com',
            'password' => 'sandipertama1',
        ])->assertOk();

        // B. Public trial parent has pdp_consented_at set & has_password=false -> PASSWORD_NOT_SET on wrong manual login
        $branch = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $trainer = $this->makeUser('trainer');
        $slot = TrialSlot::create([
            'branch_id' => $branch->id,
            'program_id' => $program->id,
            'trainer_id' => $trainer->id,
            'starts_at' => now()->addDays(2),
            'capacity' => 6,
            'is_open' => true,
        ]);

        $this->postJson('/api/public/trial-registrations', [
            'parent_name' => 'Ibu Trial',
            'parent_email' => 'trial.nopwd@gmail.com',
            'parent_phone' => '+6281234567891',
            'name' => 'Raka',
            'education_level' => 'sd',
            'origin_school' => 'SDN 035 Soka',
            'trial_slot_id' => $slot->id,
            'consent' => true,
        ])->assertCreated();

        $trialParent = User::where('email', 'trial.nopwd@gmail.com')->firstOrFail();
        $this->assertNotNull($trialParent->pdp_consented_at);
        $this->assertFalse($trialParent->hasLocalPassword());
        $this->assertFalse($trialParent->needsProfileCompletion());

        $this->postJson('/api/login', [
            'email' => 'trial.nopwd@gmail.com',
            'password' => 'belumset123',
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'PASSWORD_NOT_SET');

        // C. Reset password flips has_password=true
        $token = Password::createToken($trialParent);
        $this->postJson('/api/reset-password', [
            'token' => $token,
            'email' => 'TRIAL.NOPWD@gmail.com',
            'password' => 'sanditrial99',
            'password_confirmation' => 'sanditrial99',
        ])->assertOk();

        $this->assertTrue($trialParent->fresh()->hasLocalPassword());
    }

    public function test_inactive_user_gets_account_inactive_code_and_admin_email_change_detaches_google_id_and_blocks_self_lockout(): void
    {
        config(['services.google.mode' => 'mock']);
        Notification::fake();

        $branch = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $admin = $this->makeUser('management', ['manage users']);
        $admin->update(['branch_scope' => 'all']);

        $staff = $this->makeUser('trainer');
        $staff->update([
            'google_id' => 'google-sub-old-123',
            'avatar_url' => 'https://example.com/old.png',
            'branch_scope' => 'assigned',
        ]);
        $staff->branches()->sync([$branch->id]);
        $staff->createToken('old-device');

        // 1. Inactive account returns ACCOUNT_INACTIVE on both manual & Google login
        $inactive = $this->makeUser('trainer');
        $inactive->update(['is_active' => false, 'email' => 'nonaktif@gmail.com']);

        $this->postJson('/api/login', ['email' => 'nonaktif@gmail.com', 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'ACCOUNT_INACTIVE');

        $this->postJson('/api/auth/google', ['mock_email' => 'nonaktif@gmail.com'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'ACCOUNT_INACTIVE');

        // 2. Changing staff email detaches google_id, avatar_url & revokes tokens (MF-01)
        Sanctum::actingAs($admin);
        $this->putJson("/api/users/{$staff->id}", [
            'name' => $staff->name,
            'email' => '  New.Staff@Gmail.com ',
            'phone' => '+6281200011122',
            'role' => 'trainer',
            'branch_scope' => 'assigned',
            'branch_ids' => [$branch->id],
        ])->assertOk()
            ->assertJsonPath('data.email', 'new.staff@gmail.com')
            ->assertJsonPath('data.phone', '+6281200011122')
            ->assertJsonPath('data.has_google', false);

        $staff->refresh();
        $this->assertNull($staff->google_id);
        $this->assertNull($staff->avatar_url);
        $this->assertSame(0, $staff->tokens()->count());

        // 3. Self-lockout guard (MF-61): admin cannot remove own management role or own manage users permission
        $this->putJson("/api/users/{$admin->id}", [
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => 'trainer',
            'branch_scope' => 'all',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('role');

        $this->putJson("/api/users/{$admin->id}", [
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => 'management',
            'branch_scope' => 'all',
            'permissions' => [],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('permissions');

        // 4. Resend activation link works for Management (/users) & HR (/hr/employees)
        $this->postJson("/api/users/{$staff->id}/send-activation")
            ->assertOk()
            ->assertJsonFragment(['message' => 'Tautan atur kata sandi telah dikirim ulang ke new.staff@gmail.com.']);

        $hr = $this->makeUser('hr', ['manage employees']);
        $hr->update(['branch_scope' => 'all']);
        $emp = EmployeeProfile::firstOrCreate(['user_id' => $staff->id], [
            'branch_id' => $branch->id,
            'employee_code' => 'EMP-BDG-8801',
            'employment_type' => 'pkwt',
            'employment_status' => 'aktif',
            'join_date' => '2026-11-01',
            'ptkp_status' => 'TK/0',
        ]);

        Sanctum::actingAs($hr);
        $this->postJson("/api/hr/employees/{$emp->id}/send-activation")
            ->assertOk();
    }

    public function test_voucher_store_forces_auto_code_for_non_management_actor(): void
    {
        $fin = $this->makeUser('finance', ['manage vouchers']);
        $fin->update(['branch_scope' => 'all']);
        Sanctum::actingAs($fin);

        $res = $this->postJson('/api/vouchers', [
            'code' => 'MANUAL-OVERRIDE',
            'name' => 'Promo Akhir Tahun',
            'discount_type' => 'percent',
            'discount_value' => 10,
        ])->assertCreated();

        $this->assertNotSame('MANUAL-OVERRIDE', $res->json('data.code'));
    }
}
