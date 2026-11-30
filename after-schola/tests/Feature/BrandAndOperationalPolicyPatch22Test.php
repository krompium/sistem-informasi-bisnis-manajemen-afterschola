<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\EmployeeProfile;
use App\Models\Enrollment;
use App\Models\Evaluation;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\ProgressNote;
use App\Models\ProgressReport;
use App\Models\Student;
use App\Models\TrainerAssignment;
use App\Models\TrainerAttendance;
use App\Models\TrialSlot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

/** Patch 22: Global Brand & Logo propagation, Banner CRUD + isolation, Role-owned Doc Templates, 4 Dynamic PDFs & Operational Policy Engine. */
class BrandAndOperationalPolicyPatch22Test extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_brand_global_logo_and_promo_banner_crud_with_branch_isolation(): void
    {
        Storage::fake('public');
        $bdg = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $jkt = Branch::create(['name' => 'Cabang Jakarta', 'code' => 'JKT', 'is_active' => true]);
        $hq = $this->makeUser('management', ['manage programs', 'manage branches']);
        $bdgAdmin = $this->makeUser('management', ['manage programs']);
        $bdgAdmin->update(['branch_scope' => 'assigned']);
        $bdgAdmin->branches()->sync([$bdg->id]);

        Sanctum::actingAs($hq);
        $this->post('/api/brand-settings', [
            'brand_name' => 'AfterSchola Academy',
            'primary_color' => '#0B2A5B',
            'accent_color' => '#F8B21B',
            'hero_headline' => 'Belajar Hari Ini, Berkarya untuk Indonesia Emas 2045',
            'global_logo' => UploadedFile::fake()->image('logo-as.png', 120, 120),
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.brand_name', 'AfterSchola Academy');

        $bannerRes = $this->post('/api/promo-banners', [
            'branch_id' => $jkt->id,
            'placement' => 'both',
            'badge' => 'EVENT',
            'title' => 'CROC 2026 Jakarta',
            'subtitle' => 'Kompetisi Coding',
            'voucher_code' => 'croc20',
            'poster' => UploadedFile::fake()->image('croc.png', 640, 360),
            'attachment' => UploadedFile::fake()->create('juknis.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.voucher_code', 'CROC20');
        $jktBannerId = $bannerRes->json('data.id');

        $this->getJson('/api/public/brand')->assertOk()->assertJsonCount(1, 'data.banners');

        $this->post("/api/promo-banners/{$jktBannerId}", [
            'title' => 'CROC 2026 Jakarta Updated',
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.title', 'CROC 2026 Jakarta Updated');

        Sanctum::actingAs($bdgAdmin);
        $this->post("/api/promo-banners/{$jktBannerId}", ['title' => 'Hack'], ['Accept' => 'application/json'])->assertNotFound();
        $this->deleteJson("/api/promo-banners/{$jktBannerId}")->assertNotFound();
    }

    public function test_role_owned_document_templates_and_all_four_dynamic_pdfs_render(): void
    {
        Storage::fake('public');
        $bdg = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $lvl = $program->levels()->create(['name' => 'Explorer', 'sort_order' => 1]);
        $c1 = $program->rubricCriteria()->create(['name' => 'Logika', 'max_score' => 100]);
        $grp = ClassGroup::create(['program_id' => $program->id, 'level_id' => $lvl->id, 'branch_id' => $bdg->id, 'name' => 'Coding A', 'capacity' => 10]);

        $acad = $this->makeUser('management', ['review reports', 'manage programs']);
        $acad->syncPermissions(['review reports', 'manage programs']);
        $finance = $this->makeUser('finance');
        $hr = $this->makeUser('hr');
        $trainer = $this->makeUser('trainer');
        $parent = $this->makeUser('parent');

        Sanctum::actingAs($acad);
        $this->post('/api/brand-settings', ['global_logo' => UploadedFile::fake()->image('global.png')], ['Accept' => 'application/json'])->assertOk();

        $this->post('/api/document-templates/report', [
            'title' => 'RAPORT KREATIF AFTERSCHOLA',
            'signature_1' => UploadedFile::fake()->image('ttd.png'),
            'stamp' => UploadedFile::fake()->image('cap.png'),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.title', 'RAPORT KREATIF AFTERSCHOLA');
        $this->postJson('/api/document-templates/receipt', ['title' => 'Hack'])->assertForbidden();
        $this->postJson('/api/document-templates/payslip', ['title' => 'Hack'])->assertForbidden();

        Sanctum::actingAs($finance);
        $this->post('/api/document-templates/receipt', [
            'title' => 'KUITANSI RESMI AFTERSCHOLA',
            'use_global_logo' => 0,
            'custom_logo' => UploadedFile::fake()->image('fin.png'),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.use_global_logo', false);
        $this->postJson('/api/document-templates/payslip', ['title' => 'Hack'])->assertForbidden();

        Sanctum::actingAs($hr);
        $this->post('/api/document-templates/payslip', ['title' => 'SLIP GAJI RESMI AFTERSCHOLA'], ['Accept' => 'application/json'])->assertOk();
        $this->postJson('/api/document-templates/report', ['title' => 'Hack'])->assertForbidden();

        $student = Student::create(['name' => 'Hana Wijaya', 'branch_id' => $bdg->id, 'parent_id' => $parent->id]);
        $enroll = Enrollment::create(['class_group_id' => $grp->id, 'student_id' => $student->id, 'start_date' => '2026-10-01', 'status' => 'aktif']);
        $sess = ClassSession::create(['class_group_id' => $grp->id, 'trainer_id' => $trainer->id, 'date' => '2026-11-10', 'start_time' => '15:00', 'end_time' => '16:30', 'meeting_no' => 1, 'mode' => 'onsite']);
        ProgressNote::create(['class_session_id' => $sess->id, 'student_id' => $student->id, 'trainer_id' => $trainer->id, 'note' => 'Karya game bagus', 'project_title' => 'Space Catcher', 'project_url' => 'https://scratch.mit.edu/projects/1']);
        $eval = Evaluation::create(['enrollment_id' => $enroll->id, 'period' => '2026-11', 'summary' => 'Progres mantap', 'evaluator_id' => $trainer->id]);
        $eval->criteria()->attach([$c1->id => ['score' => 92]]);
        ProgressReport::create(['evaluation_id' => $eval->id, 'status' => 'terkirim', 'certificate_code' => 'AS-CERT-P22-1', 'sent_at' => now()]);

        Sanctum::actingAs($parent);
        $this->get("/api/parent/reports/{$eval->id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get("/api/parent/reports/{$eval->id}/certificate/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');

        $reg = $this->makeRegistration(['status' => 'terverifikasi', 'branch_id' => $bdg->id], $program);
        $inv = Invoice::create(['registration_id' => $reg->id, 'number' => 'INV/BDG/202611/0999', 'subtotal' => 500000, 'amount' => 500000, 'due_date' => now()->toDateString(), 'status' => 'paid', 'issued_at' => now(), 'paid_at' => now()]);
        Sanctum::actingAs($finance);
        $this->get("/api/invoices/{$inv->id}/receipt")->assertOk()->assertHeader('content-type', 'application/pdf');

        EmployeeProfile::create(['user_id' => $trainer->id, 'branch_id' => $bdg->id, 'employee_code' => 'EMP-PDF-1', 'employment_type' => 'mitra_trainer', 'employment_status' => 'aktif', 'join_date' => '2026-01-01', 'ptkp_status' => 'TK/0']);
        Sanctum::actingAs($hr);
        $runRes = $this->postJson('/api/hr/payrolls/generate', ['period_month' => '2026-11', 'branch_id' => $bdg->id])->assertCreated();
        $itemId = $runRes->json('data.items.0.id');
        $this->get("/api/hr/payroll-items/{$itemId}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_operational_policy_engine_controls_trainer_honor_reschedule_and_refund_rules(): void
    {
        $bdg = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $lvl = $program->levels()->create(['name' => 'Dasar', 'sort_order' => 1]);
        $grp = ClassGroup::create(['program_id' => $program->id, 'level_id' => $lvl->id, 'branch_id' => $bdg->id, 'name' => 'Coding A', 'capacity' => 10]);
        $hr = $this->makeUser('hr');
        $finance = $this->makeUser('finance');
        $coord = $this->makeUser('management', ['manage classes']);
        $trainer = $this->makeUser('trainer');
        $parent = $this->makeUser('parent');

        Sanctum::actingAs($hr);
        $this->putJson('/api/operational-settings', [
            'default_session_rate_utama' => 100000,
            'online_session_rate_multiplier' => 0.80,
            'weekend_session_bonus' => 25000,
            'late_checkin_honor_deduction_pct' => 10,
        ])->assertOk();
        $this->assertDatabaseHas('activity_logs', ['action' => 'operational_settings.updated']);

        EmployeeProfile::create(['user_id' => $trainer->id, 'branch_id' => $bdg->id, 'employee_code' => 'EMP-POL-1', 'employment_type' => 'mitra_trainer', 'employment_status' => 'aktif', 'join_date' => '2026-01-01', 'ptkp_status' => 'TK/0']);
        TrainerAssignment::create(['class_group_id' => $grp->id, 'trainer_id' => $trainer->id, 'role' => 'utama']);

        // Online weekday (Thu 2026-11-05) hadir => 100,000 * 0.80 = 80,000.
        $s1 = ClassSession::create(['class_group_id' => $grp->id, 'trainer_id' => $trainer->id, 'date' => '2026-11-05', 'start_time' => '15:00', 'end_time' => '16:30', 'meeting_no' => 1, 'mode' => 'online']);
        // Onsite Saturday (Sat 2026-11-07) terlambat => (100,000 * 0.90) + 25,000 = 115,000.
        $s2 = ClassSession::create(['class_group_id' => $grp->id, 'trainer_id' => $trainer->id, 'date' => '2026-11-07', 'start_time' => '09:00', 'end_time' => '10:30', 'meeting_no' => 2, 'mode' => 'onsite']);
        TrainerAttendance::create(['class_session_id' => $s1->id, 'trainer_id' => $trainer->id, 'status' => 'hadir', 'check_in_at' => now()]);
        TrainerAttendance::create(['class_session_id' => $s2->id, 'trainer_id' => $trainer->id, 'status' => 'terlambat', 'check_in_at' => now()]);

        $this->postJson('/api/hr/payrolls/generate', ['period_month' => '2026-11', 'branch_id' => $bdg->id])
            ->assertCreated()
            ->assertJsonPath('data.items.0.teaching_honor', 195000);

        Sanctum::actingAs($coord);
        $this->putJson('/api/operational-settings', ['max_trial_reschedules' => 0])->assertOk();
        $slot1 = TrialSlot::create(['branch_id' => $bdg->id, 'program_id' => $program->id, 'trainer_id' => $trainer->id, 'starts_at' => now()->addDays(2), 'capacity' => 5, 'is_open' => true]);
        $slot2 = TrialSlot::create(['branch_id' => $bdg->id, 'program_id' => $program->id, 'trainer_id' => $trainer->id, 'starts_at' => now()->addDays(4), 'capacity' => 5, 'is_open' => true]);
        $lead = Lead::create(['name' => 'Raka', 'education_level' => 'sd', 'origin_school' => 'SD 1', 'parent_email' => $parent->email, 'parent_id' => $parent->id, 'branch_id' => $bdg->id, 'program_id' => $program->id, 'trial_slot_id' => $slot1->id, 'status' => 'trial_scheduled']);
        Sanctum::actingAs($parent);
        $this->postJson("/api/parent/children/{$lead->id}/reschedule", ['trial_slot_id' => $slot2->id])->assertUnprocessable();

        Sanctum::actingAs($finance);
        $this->putJson('/api/operational-settings', ['allow_partial_refund' => false])->assertOk();
        $reg = $this->makeRegistration(['status' => 'terverifikasi', 'branch_id' => $bdg->id], $program);
        $inv = Invoice::create(['registration_id' => $reg->id, 'number' => 'INV/BDG/202611/0998', 'subtotal' => 500000, 'amount' => 500000, 'due_date' => now()->toDateString(), 'status' => 'paid', 'issued_at' => now(), 'paid_at' => now()]);
        $this->postJson("/api/invoices/{$inv->id}/refund", ['amount' => 100000, 'method' => 'transfer', 'reason' => 'Sebagian'])->assertUnprocessable();
        $this->postJson("/api/invoices/{$inv->id}/refund", ['amount' => 500000, 'method' => 'transfer', 'reason' => 'Penuh'])->assertOk();
    }
}
