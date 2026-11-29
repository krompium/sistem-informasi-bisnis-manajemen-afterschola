<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\EmployeeProfile;
use App\Models\Enrollment;
use App\Models\Evaluation;
use App\Models\ProgressReport;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

/** Patch 18: HR auto-offboarding, D-07 4-hour check-in window, enrollment complete, MGT-52 reopen report & seeder. */
class FinalOperationalStitchPatch18Test extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_hr_offboarding_auto_deactivates_user_and_revokes_tokens(): void
    {
        $bdg = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $hr = $this->makeUser('hr');
        $staff = $this->makeUser('trainer');
        $staff->createToken('web-spa');
        $emp = EmployeeProfile::create([
            'user_id' => $staff->id, 'branch_id' => $bdg->id, 'employee_code' => 'EMP-OFF-1',
            'employment_type' => 'pkwt', 'employment_status' => 'aktif', 'join_date' => '2026-01-01', 'ptkp_status' => 'TK/0',
        ]);

        Sanctum::actingAs($hr);
        $this->putJson("/api/hr/employees/{$emp->id}", [
            'branch_id' => $bdg->id, 'employee_code' => 'EMP-OFF-1', 'employment_type' => 'pkwt',
            'employment_status' => 'resign', 'join_date' => '2026-01-01', 'ptkp_status' => 'TK/0',
        ])->assertOk();

        $this->assertFalse($staff->fresh()->is_active);
        $this->assertSame(0, $staff->tokens()->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'hr.offboarded', 'subject_id' => $emp->id]);
    }

    public function test_d07_rejects_regular_trainer_checkin_after_4_hours_from_session_end(): void
    {
        Storage::fake('public');
        config(['app.enforce_trainer_checkin_window' => true, 'app.force_checkin_window_in_tests' => true, 'app.trainer_checkin_max_hours_after_end' => 4]);

        $bdg = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $level = $program->levels()->create(['name' => 'Beginner', 'sort_order' => 1]);
        $group = ClassGroup::create(['program_id' => $program->id, 'level_id' => $level->id, 'branch_id' => $bdg->id, 'name' => 'Coding A', 'capacity' => 10]);
        $trainer = $this->makeUser('trainer');
        $session = ClassSession::create([
            'class_group_id' => $group->id, 'trainer_id' => $trainer->id, 'date' => '2026-11-29',
            'start_time' => '09:00', 'end_time' => '10:30', 'meeting_no' => 1, 'mode' => 'online',
        ]);

        // 15:00 WIB is 4.5 hours after 10:30 -> must fail 422 per D-07.
        Carbon::setTestNow(Carbon::create(2026, 11, 29, 15, 0, 0, 'Asia/Jakarta'));
        Sanctum::actingAs($trainer);
        $this->post("/api/class-sessions/{$session->id}/trainer-attendance", [
            'status' => 'hadir', 'photo' => UploadedFile::fake()->image('ss.png'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('check_in');
    }

    public function test_enrollment_complete_and_mgt52_reopen_published_report_with_audit_log(): void
    {
        $bdg = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $level = $program->levels()->create(['name' => 'Beginner', 'sort_order' => 1]);
        $group = ClassGroup::create(['program_id' => $program->id, 'level_id' => $level->id, 'branch_id' => $bdg->id, 'name' => 'Coding A', 'capacity' => 10]);
        $coord = $this->makeUser('management', ['manage classes', 'review reports']);
        $trainer = $this->makeUser('trainer');
        $parent = $this->makeUser('parent');
        $student = Student::create(['name' => 'Hana', 'branch_id' => $bdg->id, 'parent_id' => $parent->id]);
        $enroll = Enrollment::create(['class_group_id' => $group->id, 'student_id' => $student->id, 'start_date' => '2026-09-01', 'status' => 'aktif']);
        $eval = Evaluation::create(['enrollment_id' => $enroll->id, 'period' => '2026-11', 'summary' => 'Baik', 'evaluator_id' => $trainer->id]);
        $report = ProgressReport::create(['evaluation_id' => $eval->id, 'status' => 'terkirim', 'certificate_code' => 'AS-CERT-1', 'sent_at' => now()]);

        Sanctum::actingAs($coord);
        $this->postJson("/api/enrollments/{$enroll->id}/complete", ['reason' => 'Lulus level Beginner'])
            ->assertOk()->assertJsonPath('data.status', 'selesai');
        $this->assertDatabaseHas('activity_logs', ['action' => 'enrollment.completed', 'subject_id' => $enroll->id]);

        $this->postJson("/api/progress-reports/{$report->id}/reopen", ['reason' => 'Koreksi salah ketik nilai'])
            ->assertOk()->assertJsonPath('data.status', 'draft');
        $this->assertDatabaseHas('activity_logs', ['action' => 'progress_report.reopened', 'subject_id' => $report->id]);
    }
}
