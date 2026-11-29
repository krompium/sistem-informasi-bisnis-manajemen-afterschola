<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Department;
use App\Models\EmployeeProfile;
use App\Models\JobPosition;
use App\Models\Program;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\TrainerAttendance;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesBranchFixtures;
use Tests\TestCase;

/** HR Slice 4: KPI performance reviews with operational metrics, public careers /karir, ATS pipeline & 1-click hire. */
class HrPerformanceAndRecruitmentTest extends TestCase
{
    use MakesBranchFixtures, RefreshDatabase;

    private Branch $bdg;

    private Branch $jkt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->bdg = $this->makeBranch('Cabang Bandung', 'BDG');
        $this->jkt = $this->makeBranch('Cabang Jakarta', 'JKT');
    }

    public function test_kpi_templates_and_performance_review_auto_pull_metrics_and_publish_to_ess(): void
    {
        $hr = $this->makeStaff('hr', 'all');
        $trainer = $this->makeStaff('trainer', 'assigned', [$this->bdg->id]);
        $emp = EmployeeProfile::create([
            'user_id' => $trainer->id, 'branch_id' => $this->bdg->id, 'employee_code' => 'EMP-KPI-1',
            'employment_type' => 'pkwtt', 'employment_status' => 'aktif', 'join_date' => '2026-01-01', 'ptkp_status' => 'TK/0',
        ]);

        // Seed operational data: 2 teaching sessions (1 on-time, 1 late => 50% punctuality), 2 student records (1 present => 50%), 1 staff attendance on-time (100%).
        $program = Program::create(['name' => 'Coding Kids', 'jenjang' => 'SD', 'tipe' => 'offline', 'price' => 500000, 'is_active' => true]);
        $level = $program->levels()->create(['name' => 'Dasar', 'sort_order' => 1]);
        $group = ClassGroup::create(['program_id' => $program->id, 'level_id' => $level->id, 'branch_id' => $this->bdg->id, 'name' => 'Coding A', 'capacity' => 10]);
        $s1 = ClassSession::create(['class_group_id' => $group->id, 'trainer_id' => $trainer->id, 'date' => '2026-10-10', 'start_time' => '15:00', 'end_time' => '16:30', 'meeting_no' => 1, 'mode' => 'onsite']);
        $s2 = ClassSession::create(['class_group_id' => $group->id, 'trainer_id' => $trainer->id, 'date' => '2026-10-17', 'start_time' => '15:00', 'end_time' => '16:30', 'meeting_no' => 2, 'mode' => 'onsite']);
        TrainerAttendance::create(['class_session_id' => $s1->id, 'trainer_id' => $trainer->id, 'status' => 'hadir', 'check_in_at' => now()]);
        TrainerAttendance::create(['class_session_id' => $s2->id, 'trainer_id' => $trainer->id, 'status' => 'terlambat', 'check_in_at' => now()]);

        $student = Student::create(['name' => 'Budi', 'branch_id' => $this->bdg->id]);
        StudentAttendance::create(['class_session_id' => $s1->id, 'student_id' => $student->id, 'is_present' => true]);
        StudentAttendance::create(['class_session_id' => $s2->id, 'student_id' => $student->id, 'is_present' => false]);
        StaffAttendance::create(['employee_profile_id' => $emp->id, 'branch_id' => $this->bdg->id, 'date' => '2026-10-10', 'work_mode' => 'onsite', 'clock_in_at' => now(), 'status' => 'hadir']);

        Sanctum::actingAs($hr);
        $tplId = $this->postJson('/api/hr/kpi-templates', [
            'code' => 'KPI-TEACH', 'name' => 'Kualitas Mengajar', 'weight_percent' => 60, 'max_score' => 100, 'metric_source' => 'manual',
        ])->assertCreated()->json('data.id');

        $this->getJson("/api/hr/employees/{$emp->id}/metrics?period_start=2026-10-01&period_end=2026-10-31")
            ->assertOk()
            ->assertJsonPath('data.metric_trainer_sessions', 2)
            ->assertJsonPath('data.metric_trainer_punctuality_pct', 50)
            ->assertJsonPath('data.metric_student_attendance_pct', 50)
            ->assertJsonPath('data.metric_staff_punctuality_pct', 100);

        // Weighted score: (90/100)*60% + (80/100)*40% = 54 + 32 = 86 => rating "exceeds".
        $reviewRes = $this->postJson('/api/hr/reviews', [
            'employee_profile_id' => $emp->id, 'period_label' => '2026-Q4',
            'period_start' => '2026-10-01', 'period_end' => '2026-10-31',
            'strengths' => 'Sabar mengajar anak SD', 'improvements' => 'Ketepatan jam hadir',
            'scores' => [
                ['kpi_template_id' => $tplId, 'kpi_name' => 'Kualitas Mengajar', 'weight_percent' => 60, 'max_score' => 100, 'score' => 90],
                ['kpi_name' => 'Kedisiplinan', 'weight_percent' => 40, 'max_score' => 100, 'score' => 80],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.final_score', 86)
            ->assertJsonPath('data.rating', 'exceeds')
            ->assertJsonPath('data.metrics.trainer_sessions', 2);
        $reviewId = $reviewRes->json('data.id');

        // Draft review is hidden in ESS until finalized.
        Sanctum::actingAs($trainer);
        $this->getJson('/api/ess/overview')->assertOk()->assertJsonCount(0, 'data.performance_reviews');

        Sanctum::actingAs($hr);
        $this->postJson("/api/hr/reviews/{$reviewId}/finalize")->assertOk()->assertJsonPath('data.status', 'finalized');
        $this->putJson("/api/hr/reviews/{$reviewId}", ['scores' => [['kpi_name' => 'X', 'weight_percent' => 100, 'max_score' => 100, 'score' => 50]]])->assertUnprocessable();

        // Finalized review now appears in ESS.
        Sanctum::actingAs($trainer);
        $this->getJson('/api/ess/overview')->assertOk()
            ->assertJsonCount(1, 'data.performance_reviews')
            ->assertJsonPath('data.performance_reviews.0.final_score', 86);
    }

    public function test_public_careers_ats_pipeline_and_one_click_hire_onboards_employee(): void
    {
        Storage::fake('local');
        Notification::fake();
        $hr = $this->makeStaff('hr', 'all');
        $dept = Department::create(['code' => 'ACAD', 'name' => 'Akademik']);
        $pos = JobPosition::create(['department_id' => $dept->id, 'code' => 'TRN-CODING', 'title' => 'Coding Trainer']);

        Sanctum::actingAs($hr);
        $pubJob = $this->postJson('/api/hr/jobs', [
            'branch_id' => $this->bdg->id, 'department_id' => $dept->id, 'job_position_id' => $pos->id,
            'title' => 'Trainer Coding Kids Bandung', 'employment_type' => 'pkwt', 'work_mode' => 'onsite',
            'salary_min' => 5000000, 'salary_max' => 7000000, 'quota' => 2,
            'description' => 'Mengajar coding Scratch & Python untuk siswa SD/SMP.',
            'requirements' => 'S1 Informatika/Pendidikan, sabar dengan anak.',
            'status' => 'published',
        ])->assertCreated();
        $slug = $pubJob->json('data.slug');

        // Draft job must not appear publicly.
        $draftSlug = $this->postJson('/api/hr/jobs', [
            'branch_id' => $this->bdg->id, 'title' => 'Draft Internal', 'employment_type' => 'pkwtt', 'work_mode' => 'onsite',
            'description' => 'Draft', 'requirements' => 'Draft', 'status' => 'draft',
        ])->assertCreated()->json('data.slug');

        // Public career board shows only published job.
        $this->getJson('/api/public/careers')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', $slug);
        $this->getJson("/api/public/careers/{$draftSlug}")->assertNotFound();

        // Applicant submits CV publicly; duplicate email rejected 422.
        $appRes = $this->post("/api/public/careers/{$slug}/apply", [
            'applicant_name' => 'Nadia Putri', 'email' => 'nadia.kandidat@example.com', 'phone' => '08123456789',
            'education' => 'S1 Teknik Informatika', 'experience_years' => 2,
            'resume' => UploadedFile::fake()->create('cv-nadia.pdf', 120, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.stage', 'applied');
        $appId = $appRes->json('data.id');

        $this->post("/api/public/careers/{$slug}/apply", [
            'applicant_name' => 'Nadia Duplicate', 'email' => 'nadia.kandidat@example.com', 'phone' => '0812',
            'resume' => UploadedFile::fake()->create('cv2.pdf', 50, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('email');

        // HR downloads private CV, advances stage to micro_teaching, then executes 1-Click Hire.
        Sanctum::actingAs($hr);
        $this->get("/api/hr/applications/{$appId}/resume")->assertOk();
        $this->putJson("/api/hr/applications/{$appId}/stage", ['stage' => 'micro_teaching', 'rating' => 5, 'notes' => 'Mengajar sangat interaktif'])
            ->assertOk()->assertJsonPath('data.stage', 'micro_teaching');

        $hireRes = $this->postJson("/api/hr/applications/{$appId}/hire", [
            'role' => 'trainer', 'employee_code' => 'EMP-BDG-NEW1', 'join_date' => '2026-12-01',
            'ptkp_status' => 'TK/0', 'base_salary' => 5500000,
            'contract_number' => 'PKWT/2026/NEW1', 'contract_end_date' => '2027-11-30',
        ])->assertCreated()
            ->assertJsonPath('data.employee_code', 'EMP-BDG-NEW1')
            ->assertJsonPath('data.application.stage', 'hired');

        $newUser = User::findOrFail($hireRes->json('data.user_id'));
        $this->assertTrue($newUser->hasRole('trainer'));
        $this->assertDatabaseHas('employee_profiles', ['user_id' => $newUser->id, 'employee_code' => 'EMP-BDG-NEW1', 'employment_status' => 'probation']);
        $this->assertDatabaseHas('employment_contracts', ['contract_number' => 'PKWT/2026/NEW1', 'status' => 'active']);
        $this->assertDatabaseHas('salary_structures', ['base_salary' => 5500000]);
        Notification::assertSentTo($newUser, ResetPassword::class);
    }

    public function test_branch_isolation_returns_404_and_non_hr_roles_receive_403(): void
    {
        Storage::fake('local');
        $hrBdg = $this->makeStaff('hr', 'assigned', [$this->bdg->id]);
        $hrJkt = $this->makeStaff('hr', 'assigned', [$this->jkt->id]);

        Sanctum::actingAs($hrJkt);
        $jktJob = $this->postJson('/api/hr/jobs', [
            'branch_id' => $this->jkt->id, 'title' => 'Admin Jakarta', 'employment_type' => 'pkwtt', 'work_mode' => 'onsite',
            'description' => 'Admin cabang Jakarta', 'requirements' => 'Rapi', 'status' => 'published',
        ])->assertCreated();
        $jktSlug = $jktJob->json('data.slug');
        $jktJobId = $jktJob->json('data.id');

        $appId = $this->post("/api/public/careers/{$jktSlug}/apply", [
            'applicant_name' => 'Pelamar JKT', 'email' => 'jkt@example.com', 'phone' => '08111',
            'resume' => UploadedFile::fake()->create('cv.pdf', 80, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        // Bandung HR gets 404 on Jakarta jobs & applications.
        Sanctum::actingAs($hrBdg);
        $this->getJson('/api/hr/jobs')->assertOk()->assertJsonCount(0, 'data');
        $this->putJson("/api/hr/jobs/{$jktJobId}", ['status' => 'closed'])->assertNotFound();
        $this->getJson('/api/hr/applications')->assertOk()->assertJsonCount(0, 'data');
        $this->putJson("/api/hr/applications/{$appId}/stage", ['stage' => 'screening'])->assertNotFound();
        $this->get("/api/hr/applications/{$appId}/resume")->assertNotFound();

        // Non-HR roles receive 403.
        foreach (['trainer', 'parent', 'finance', 'developer'] as $role) {
            Sanctum::actingAs($this->makeStaff($role));
            $this->getJson('/api/hr/reviews')->assertForbidden();
            $this->getJson('/api/hr/jobs')->assertForbidden();
        }
    }
}
