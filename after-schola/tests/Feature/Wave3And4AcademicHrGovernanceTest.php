<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\EmployeeProfile;
use App\Models\Enrollment;
use App\Models\Evaluation;
use App\Models\Holiday;
use App\Models\HotIssue;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\LearningModule;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\ModuleSubmission;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\ProgressReport;
use App\Models\SalaryStructure;
use App\Models\Student;
use App\Models\TrainerAssignment;
use App\Models\User;
use App\Support\OperationalPolicy;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

class Wave3And4AcademicHrGovernanceTest extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_wave3_makeup_cap_past_session_guard_lms_delete_guard_rubric_snapshot_recall_and_qr_reopen(): void
    {
        $branch = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(600000);
        $level = $program->levels()->create(['name' => 'Beginner', 'sort_order' => 1]);
        $crit = $program->rubricCriteria()->create(['name' => 'Logika Awal', 'max_score' => 10]);

        $trainer = $this->makeUser('trainer');
        $trainer->branches()->sync([$branch->id]);
        $coord = $this->makeUser('management', ['review reports', 'manage schedule']);
        $coord->update(['branch_scope' => 'all']);
        $parent = $this->makeUser('parent');

        $cg = ClassGroup::create([
            'branch_id' => $branch->id, 'program_id' => $program->id, 'level_id' => $level->id,
            'name' => 'Coding SD 1', 'capacity' => 8, 'is_active' => true,
        ]);
        TrainerAssignment::create(['class_group_id' => $cg->id, 'trainer_id' => $trainer->id, 'role' => 'utama']);
        $student = Student::create(['name' => 'Nadia', 'branch_id' => $branch->id, 'parent_id' => $parent->id]);
        $enrollment = Enrollment::create([
            'class_group_id' => $cg->id, 'student_id' => $student->id,
            'start_date' => now()->subDays(5)->toDateString(), 'status' => 'aktif',
            'sessions_quota' => 8, 'sessions_used' => 0,
        ]);

        // 1. MF-36: Past session rejected (422)
        $pastSession = ClassSession::create([
            'class_group_id' => $cg->id, 'trainer_id' => $trainer->id,
            'date' => now()->subDays(2)->toDateString(), 'start_time' => '09:00', 'end_time' => '10:30',
            'meeting_no' => 1, 'mode' => 'online',
        ]);
        Sanctum::actingAs($parent);
        $this->postJson('/api/parent/absence-notices', [
            'class_session_id' => $pastSession->id, 'student_id' => $student->id,
            'reason_type' => 'sakit', 'reason' => 'Demam',
        ])->assertUnprocessable();

        // 2. D-04: Timedoor Make-Up Credit cap (max 2 per cycle)
        OperationalPolicy::current()->update(['max_makeup_credits_per_cycle' => 2, 'makeup_credit_notice_hours' => 4]);
        $s1 = ClassSession::create(['class_group_id' => $cg->id, 'trainer_id' => $trainer->id, 'date' => now()->addDays(2)->toDateString(), 'start_time' => '09:00', 'end_time' => '10:30', 'meeting_no' => 2, 'mode' => 'online']);
        $s2 = ClassSession::create(['class_group_id' => $cg->id, 'trainer_id' => $trainer->id, 'date' => now()->addDays(4)->toDateString(), 'start_time' => '09:00', 'end_time' => '10:30', 'meeting_no' => 3, 'mode' => 'online']);
        $s3 = ClassSession::create(['class_group_id' => $cg->id, 'trainer_id' => $trainer->id, 'date' => now()->addDays(6)->toDateString(), 'start_time' => '09:00', 'end_time' => '10:30', 'meeting_no' => 4, 'mode' => 'online']);

        $this->postJson('/api/parent/absence-notices', ['class_session_id' => $s1->id, 'student_id' => $student->id, 'reason_type' => 'sakit', 'reason' => 'Izin 1'])
            ->assertCreated()->assertJsonPath('makeup_credit_granted', true);
        $this->postJson('/api/parent/absence-notices', ['class_session_id' => $s2->id, 'student_id' => $student->id, 'reason_type' => 'izin', 'reason' => 'Izin 2'])
            ->assertCreated()->assertJsonPath('makeup_credit_granted', true);
        $this->postJson('/api/parent/absence-notices', ['class_session_id' => $s3->id, 'student_id' => $student->id, 'reason_type' => 'izin', 'reason' => 'Izin 3'])
            ->assertCreated()
            ->assertJsonPath('makeup_credit_granted', false)
            ->assertJsonPath('makeup_credit_capped', true);

        // 3. MF-46: Cannot delete LMS module that already has student submissions
        $mod = LearningModule::create([
            'program_level_id' => $level->id, 'sort_order' => 1, 'title' => 'Modul 1', 'is_published' => true,
        ]);
        ModuleSubmission::create([
            'learning_module_id' => $mod->id, 'enrollment_id' => $enrollment->id, 'student_id' => $student->id,
            'submission_url' => 'https://scratch.mit.edu/projects/1', 'status' => 'submitted',
        ]);
        Sanctum::actingAs($trainer);
        $this->deleteJson("/api/lms/modules/{$mod->id}")->assertUnprocessable();

        // 4. MF-49 (Rubric Snapshot), E-06 (Recall to Draft), & MF-50 (Public QR under_revision when reopened)
        $eval = Evaluation::create(['enrollment_id' => $enrollment->id, 'period' => '2026-12', 'summary' => 'Mantap', 'evaluator_id' => $trainer->id]);
        $report = $eval->report()->create(['status' => 'draft']);

        $this->putJson("/api/evaluations/{$eval->id}", [
            'summary' => 'Sangat berkembang!',
            'scores' => [['criterion_id' => $crit->id, 'score' => 9]],
        ])->assertOk();

        // Mutate rubric criterion after scoring -> EvaluationResource MUST keep snapshot!
        $crit->update(['name' => 'Nama Rubrik Baru Diubah', 'max_score' => 100]);
        $this->getJson("/api/evaluations/{$eval->id}")
            ->assertOk()
            ->assertJsonPath('data.criteria.0.name', 'Logika Awal')
            ->assertJsonPath('data.criteria.0.max_score', 10);

        // Submit -> Recall back to draft (E-06) -> Re-submit -> Approve -> Reopen -> Public QR shows under_revision (MF-50)
        $this->postJson("/api/progress-reports/{$report->id}/submit")->assertOk();
        $this->postJson("/api/progress-reports/{$report->id}/recall")->assertOk()->assertJsonPath('data.report.status', 'draft');
        $this->postJson("/api/progress-reports/{$report->id}/submit")->assertOk();

        Sanctum::actingAs($coord);
        $approved = $this->postJson("/api/progress-reports/{$report->id}/approve")->assertOk();
        $certCode = $report->fresh()->certificate_code;
        $this->assertNotEmpty($certCode);

        $this->getJson("/api/public/certificates/{$certCode}")
            ->assertOk()
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.criteria.0.name', 'Logika Awal');

        $this->postJson("/api/progress-reports/{$report->id}/reopen", ['reason' => 'Perbaiki typo nilai'])
            ->assertOk();

        $this->getJson("/api/public/certificates/{$certCode}")
            ->assertOk()
            ->assertJsonPath('data.valid', false)
            ->assertJsonPath('data.status', 'under_revision');
    }

    public function test_wave4_workday_leave_cancel_refund_anti_double_payroll_ats_parent_hire_contract_sync_reactivate_and_hot_issue(): void
    {
        Notification::fake();
        $bdg = Branch::create(['name' => 'Bandung', 'code' => 'BDG', 'is_active' => true]);
        $jkt = Branch::create(['name' => 'Jakarta', 'code' => 'JKT', 'is_active' => true]);

        $hr = $this->makeUser('hr', ['manage employees', 'approve leaves', 'manage payroll', 'manage recruitment']);
        $hr->update(['branch_scope' => 'all']);
        $trainer = $this->makeUser('trainer');
        $trainer->branches()->sync([$bdg->id]);
        $staffJkt = $this->makeUser('finance');
        $staffJkt->branches()->sync([$jkt->id]);

        $empBdg = EmployeeProfile::create([
            'user_id' => $trainer->id, 'branch_id' => $bdg->id, 'employee_code' => 'EMP-BDG-3001',
            'employment_type' => 'pkwt', 'employment_status' => 'aktif', 'join_date' => '2026-01-01', 'ptkp_status' => 'TK/0',
        ]);
        $empJkt = EmployeeProfile::create([
            'user_id' => $staffJkt->id, 'branch_id' => $jkt->id, 'employee_code' => 'EMP-JKT-3002',
            'employment_type' => 'pkwtt', 'employment_status' => 'aktif', 'join_date' => '2026-01-01', 'ptkp_status' => 'TK/0',
            'bank_name' => 'BCA', 'bank_account_number' => '1234567890',
        ]);

        // 1. F-03: Active contract auto-syncs base_salary to SalaryStructure
        Sanctum::actingAs($hr);
        $this->postJson("/api/hr/employees/{$empBdg->id}/contracts", [
            'contract_type' => 'pkwt',
            'start_date' => '2026-11-01',
            'end_date' => '2027-10-31',
            'base_salary' => 5500000,
            'status' => 'active',
        ])->assertCreated();
        $this->assertEquals(5500000.0, (float) SalaryStructure::where('employee_profile_id', $empBdg->id)->value('base_salary'));
        SalaryStructure::create(['employee_profile_id' => $empJkt->id, 'base_salary' => 6000000]);

        // 2. MF-54: Leave Fri->Mon crossing Sunday + a Holiday counts ONLY working days (not raw calendar days!)
        $annual = LeaveType::create(['code' => 'ANNUAL', 'name' => 'Cuti Tahunan', 'default_annual_quota' => 12, 'is_paid' => true, 'requires_attachment' => false, 'is_active' => true]);
        $nextFri = Carbon::now('Asia/Jakarta')->next(Carbon::FRIDAY);
        $nextMon = $nextFri->copy()->addDays(3); // Fri, Sat, Sun (skip), Mon (holiday -> skip) = 2 working days!
        Holiday::create(['branch_id' => null, 'date' => $nextMon->toDateString(), 'name' => 'Libur Uji']);

        Sanctum::actingAs($trainer);
        $leaveRes = $this->postJson('/api/ess/leaves', [
            'leave_type_id' => $annual->id,
            'start_date' => $nextFri->toDateString(),
            'end_date' => $nextMon->toDateString(),
            'reason' => 'Acara keluarga',
        ])->assertCreated();
        $this->assertEquals(2.0, (float) $leaveRes->json('data.days_count'));
        $leaveId = $leaveRes->json('data.id');

        // Approve then cancel approved leave before start_date -> balance refunded (MF-57)
        Sanctum::actingAs($hr);
        $this->postJson("/api/hr/leaves/{$leaveId}/approve")->assertOk();
        $bal = LeaveBalance::where('employee_profile_id', $empBdg->id)->where('leave_type_id', $annual->id)->firstOrFail();
        $this->assertEquals(2.0, (float) $bal->used_days);

        Sanctum::actingAs($trainer);
        $this->postJson("/api/ess/leaves/{$leaveId}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertEquals(0.0, (float) $bal->fresh()->used_days);

        // 3. MF-55: Anti-Double Payroll (Branch BDG run + Global run MUST NOT pay BDG twice!) & MF-58 (Bank CSV strict check)
        Sanctum::actingAs($hr);
        $bdgRun = $this->postJson('/api/hr/payrolls/generate', ['period_month' => '2026-12', 'run_type' => 'regular', 'branch_id' => $bdg->id])
            ->assertCreated();
        $bdgRunId = $bdgRun->json('data.id');
        // BDG employee has no bank account -> strict=1 returns 422
        $this->getJson("/api/hr/payrolls/{$bdgRunId}/export/bank-csv?strict=1")->assertUnprocessable();

        // Global run skips BDG employee automatically and only includes JKT employee!
        $globalRun = $this->postJson('/api/hr/payrolls/generate', ['period_month' => '2026-12', 'run_type' => 'regular'])
            ->assertCreated();
        $this->assertSame(1, PayrollItem::where('payroll_run_id', $globalRun->json('data.id'))->count());
        $this->assertSame(1, PayrollItem::where('employee_profile_id', $empBdg->id)->count());

        // 4. MF-56: 1-Click Hire ATS preserves existing 'parent' role safely!
        $existingParent = $this->makeUser('parent');
        $existingParent->update(['email' => 'ortu.pelamar@gmail.com']);
        $job = JobPosting::create([
            'branch_id' => $bdg->id, 'slug' => 'trainer-coding-uji', 'title' => 'Trainer Coding',
            'employment_type' => 'pkwt', 'work_mode' => 'onsite', 'description' => 'Desc', 'requirements' => 'Req', 'status' => 'published',
        ]);
        $app = JobApplication::create([
            'job_posting_id' => $job->id, 'branch_id' => $bdg->id, 'applicant_name' => 'Ibu Pelamar',
            'email' => 'ortu.pelamar@gmail.com', 'phone' => '+628123456789', 'resume_path' => 'hr-resumes/test-cv.pdf', 'stage' => 'offer',
        ]);
        $this->postJson("/api/hr/applications/{$app->id}/hire", [
            'role' => 'trainer', 'join_date' => '2026-12-10',
        ])->assertCreated();
        $existingParent->refresh();
        $this->assertTrue($existingParent->hasRole('parent'));
        $this->assertTrue($existingParent->hasRole('trainer'));

        // 5. F-04: Offboarding resign deactivates user; reversing back to aktif reactivates login!
        $this->putJson("/api/hr/employees/{$empBdg->id}", [
            'branch_id' => $bdg->id, 'employee_code' => $empBdg->employee_code,
            'employment_type' => 'pkwt', 'employment_status' => 'resign',
            'join_date' => '2026-01-01', 'end_date' => '2026-12-01', 'ptkp_status' => 'TK/0',
        ])->assertOk();
        $this->assertFalse((bool) $trainer->fresh()->is_active);

        $this->putJson("/api/hr/employees/{$empBdg->id}", [
            'branch_id' => $bdg->id, 'employee_code' => $empBdg->employee_code,
            'employment_type' => 'pkwt', 'employment_status' => 'aktif',
            'join_date' => '2026-01-01', 'ptkp_status' => 'TK/0',
        ])->assertOk();
        $this->assertTrue((bool) $trainer->fresh()->is_active);

        // 6. G-03: Expired HotIssue is automatically excluded from /api/hot-issues/active
        $admin = $this->makeUser('management', ['manage hot issues']);
        $admin->update(['branch_scope' => 'all']);
        Sanctum::actingAs($admin);

        HotIssue::create(['title' => 'Pengumuman Kadaluarsa', 'message' => 'Lama', 'severity' => 'info', 'is_active' => true, 'expires_at' => now()->subHour(), 'created_by' => $admin->id]);
        HotIssue::create(['title' => 'Pengumuman Masih Berlaku', 'message' => 'Baru', 'severity' => 'warning', 'is_active' => true, 'expires_at' => now()->addDay(), 'created_by' => $admin->id]);

        $this->getJson('/api/hot-issues/active')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Pengumuman Masih Berlaku');
    }
}
