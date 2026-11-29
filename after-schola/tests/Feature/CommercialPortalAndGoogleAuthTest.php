<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassGroup;
use App\Models\Enrollment;
use App\Models\Evaluation;
use App\Models\Lead;
use App\Models\ProgressReport;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

/** Patch 14: Parent register + Google Sign-In, public portal summary, QR certificate verification & waitlist. */
class CommercialPortalAndGoogleAuthTest extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_parent_register_and_google_signin_mock_and_live_verification(): void
    {
        config(['services.google.mode' => 'mock']);

        // 1. Standard parent registration returns flat {token, user} with parent role.
        $this->postJson('/api/register', [
            'name' => 'Ibu Rina', 'email' => 'rina@gmail.com', 'phone' => '081234567890',
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
        ])->assertCreated()
            ->assertJsonStructure(['token', 'user'])
            ->assertJsonPath('user.roles.0', 'parent');

        // 2. Google Sign-In (mock) for new Gmail creates verified parent user.
        $res = $this->postJson('/api/auth/google', ['mock_email' => 'budi.ortu@gmail.com', 'mock_name' => 'Pak Budi'])
            ->assertCreated()
            ->assertJsonStructure(['token', 'user'])
            ->assertJsonPath('user.roles.0', 'parent');
        $budi = User::where('email', 'budi.ortu@gmail.com')->firstOrFail();
        $this->assertNotNull($budi->google_id);
        $this->assertNotNull($budi->email_verified_at);

        // 3. Google Sign-In (live) validates aud and email_verified via Google tokeninfo.
        config(['services.google.mode' => 'live', 'services.google.client_id' => 'test-client-id.apps.googleusercontent.com']);
        Http::fake([
            'https://oauth2.googleapis.com/tokeninfo*' => Http::response([
                'aud' => 'test-client-id.apps.googleusercontent.com',
                'sub' => 'google-sub-999',
                'email' => 'siti.gmail@gmail.com',
                'email_verified' => 'true',
                'name' => 'Ibu Siti',
            ], 200),
        ]);

        $this->postJson('/api/auth/google', ['id_token' => 'valid-jwt-token'])
            ->assertCreated()
            ->assertJsonPath('user.email', 'siti.gmail@gmail.com')
            ->assertJsonPath('user.roles.0', 'parent');

        // Inactive existing user cannot bypass login via Google.
        $budi->update(['is_active' => false]);
        config(['services.google.mode' => 'mock']);
        $this->postJson('/api/auth/google', ['mock_email' => 'budi.ortu@gmail.com'])->assertUnprocessable();
    }

    public function test_certificate_code_auto_generation_public_verification_and_parent_pdf(): void
    {
        $branch = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $level = $program->levels()->create(['name' => 'Beginner', 'sort_order' => 1]);
        $c1 = $program->rubricCriteria()->create(['name' => 'Logika', 'max_score' => 10]);
        $c2 = $program->rubricCriteria()->create(['name' => 'Kreativitas', 'max_score' => 10]);
        $group = ClassGroup::create(['program_id' => $program->id, 'level_id' => $level->id, 'branch_id' => $branch->id, 'name' => 'Coding A', 'capacity' => 10]);

        $parent = $this->makeUser('parent');
        $otherParent = $this->makeUser('parent');
        $trainer = $this->makeUser('trainer');
        $coord = $this->makeUser('management', ['review reports']);

        $student = Student::create(['name' => 'Hana', 'branch_id' => $branch->id, 'parent_id' => $parent->id]);
        $enrollment = Enrollment::create(['class_group_id' => $group->id, 'student_id' => $student->id, 'start_date' => '2026-10-01', 'status' => 'aktif']);
        $eval = Evaluation::create(['enrollment_id' => $enrollment->id, 'period' => '2026-11', 'summary' => 'Progres sangat baik', 'evaluator_id' => $trainer->id]);
        $eval->criteria()->attach([$c1->id => ['score' => 9], $c2->id => ['score' => 8]]);
        $report = ProgressReport::create(['evaluation_id' => $eval->id, 'status' => 'ditinjau']);

        // Coordinator approves report -> certificate_code is generated.
        Sanctum::actingAs($coord);
        $this->postJson("/api/progress-reports/{$report->id}/approve")->assertOk();
        $code = $report->fresh()->certificate_code;
        $this->assertNotNull($code);

        // Public verification works without login and returns 85% mastery.
        $this->getJson("/api/public/certificates/{$code}")->assertOk()
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.student_name', 'Hana')
            ->assertJsonPath('data.mastery_pct', 85);
        $this->getJson('/api/public/certificates/INVALID-CODE')->assertNotFound();

        // Owner parent can download certificate PDF; other parent receives 404.
        Sanctum::actingAs($otherParent);
        $this->get("/api/parent/reports/{$eval->id}/certificate/pdf")->assertNotFound();

        Sanctum::actingAs($parent);
        $this->get("/api/parent/reports/{$eval->id}/certificate/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_public_portal_summary_and_trial_waitlist_branch_isolation(): void
    {
        $bdg = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $jkt = Branch::create(['name' => 'Cabang Jakarta', 'code' => 'JKT', 'is_active' => true]);
        $program = $this->makeProgram(450000);

        $this->getJson('/api/public/portal-summary')->assertOk()
            ->assertJsonPath('data.stats.programs_count', 1)
            ->assertJsonPath('data.stats.branches_count', 2);

        // Public parent joins waitlist for Jakarta branch.
        $waitId = $this->postJson('/api/public/trial-waitlists', [
            'program_id' => $program->id, 'branch_id' => $jkt->id, 'child_name' => 'Raka',
            'education_level' => 'sd', 'origin_school' => 'SDN 1 JKT',
            'parent_name' => 'Ibu Raka', 'parent_email' => 'raka@gmail.com', 'parent_phone' => '08123456789',
            'preferred_schedule' => 'Sabtu pagi',
        ])->assertCreated()->json('data.id');

        // Bandung marketing manager cannot view or update Jakarta waitlist (404).
        $mktBdg = $this->makeUser('management', ['manage leads']);
        $mktBdg->update(['branch_scope' => 'assigned']);
        $mktBdg->branches()->sync([$bdg->id]);
        Sanctum::actingAs($mktBdg);
        $this->getJson('/api/trial-waitlists')->assertOk()->assertJsonCount(0, 'data');
        $this->putJson("/api/trial-waitlists/{$waitId}", ['status' => 'contacted'])->assertNotFound();

        // HQ manager can update waitlist.
        Sanctum::actingAs($this->makeUser('management', ['manage leads']));
        $this->putJson("/api/trial-waitlists/{$waitId}", ['status' => 'contacted', 'notes' => 'Sudah WA'])->assertOk()
            ->assertJsonPath('data.status', 'contacted');
    }
}
