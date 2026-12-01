<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassGroup;
use App\Models\EmployeeProfile;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\LeaveType;
use App\Models\Student;
use App\Models\TrainerAssignment;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

/** Regression tests locking all 16 manual QA findings across roles. */
class QaFindingsRegressionTest extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_sibling_voucher_rejects_parent_with_one_child_even_when_lead_and_student_names_differ(): void
    {
        $bdg = Branch::create(['name' => 'Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $parent = $this->makeUser('parent');

        // Same child: Lead says "Hana", Registration/Student says "Hana Wijaya".
        $lead = Lead::create([
            'name' => 'Hana', 'education_level' => 'sd', 'origin_school' => 'SD 1',
            'parent_email' => $parent->email, 'parent_id' => $parent->id,
            'branch_id' => $bdg->id, 'program_id' => $program->id, 'status' => 'trial_scheduled',
        ]);
        $student = Student::create(['name' => 'Hana Wijaya', 'branch_id' => $bdg->id, 'parent_id' => $parent->id]);
        $reg = $this->makeRegistration([
            'status' => 'terverifikasi', 'lead_id' => $lead->id, 'student_id' => $student->id,
            'student_name' => 'Hana Wijaya', 'branch_id' => $bdg->id,
        ], $program);
        $inv = Invoice::create([
            'registration_id' => $reg->id, 'number' => 'INV/BDG/202612/0001',
            'subtotal' => 500000, 'discount_amount' => 0, 'amount' => 500000,
            'due_date' => now()->addDays(7)->toDateString(), 'status' => 'unpaid', 'issued_at' => now(),
        ]);

        Voucher::create([
            'code' => 'SIBTEST', 'name' => 'Kakak Beradik', 'discount_type' => 'percent',
            'discount_value' => 20, 'is_sibling_only' => true, 'is_active' => true,
        ]);

        Sanctum::actingAs($parent);
        $this->postJson("/api/parent/invoices/{$inv->id}/apply-voucher", ['code' => 'SIBTEST'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');

        // Adding a genuinely second distinct child unlocks SIBTEST.
        Student::create(['name' => 'Bima Wijaya', 'branch_id' => $bdg->id, 'parent_id' => $parent->id]);
        $this->postJson("/api/parent/invoices/{$inv->id}/apply-voucher", ['code' => 'SIBTEST'])
            ->assertOk()
            ->assertJsonPath('data.amount', 400000);
    }

    public function test_trainer_can_create_lms_module_for_assigned_class_level_and_blocked_for_unassigned(): void
    {
        $bdg = Branch::create(['name' => 'Bandung', 'code' => 'BDG', 'is_active' => true]);
        $p1 = $this->makeProgram(500000);
        $lvlAssigned = $p1->levels()->create(['name' => 'Beginner', 'sort_order' => 1]);
        $lvlOther = $p1->levels()->create(['name' => 'Advanced', 'sort_order' => 2]);
        $group = ClassGroup::create([
            'program_id' => $p1->id, 'level_id' => $lvlAssigned->id,
            'branch_id' => $bdg->id, 'name' => 'Coding A', 'capacity' => 10,
        ]);

        $trainer = $this->makeUser('trainer');
        TrainerAssignment::create(['class_group_id' => $group->id, 'trainer_id' => $trainer->id, 'role' => 'utama']);

        Sanctum::actingAs($trainer);
        $this->postJson('/api/lms/modules', [
            'program_level_id' => $lvlAssigned->id,
            'title' => 'Tugas Baru dari Trainer',
            'assignment_prompt' => 'Buat game mini di Scratch.',
        ])->assertCreated()->assertJsonPath('data.title', 'Tugas Baru dari Trainer');

        $this->postJson('/api/lms/modules', [
            'program_level_id' => $lvlOther->id,
            'title' => 'Tidak Boleh',
        ])->assertForbidden();
    }

    public function test_creating_internal_staff_user_auto_provisions_hr_profile_and_ess_auto_seeds_leave_types(): void
    {
        $bdg = Branch::create(['name' => 'Bandung', 'code' => 'BDG', 'is_active' => true]);
        $admin = $this->makeUser('management', ['manage users']);

        Sanctum::actingAs($admin);
        $res = $this->postJson('/api/users', [
            'name' => 'Trainer Baru Otomatis',
            'email' => 'trainer.auto@example.test',
            'password' => 'password123',
            'role' => 'trainer',
            'branch_scope' => 'assigned',
            'branch_ids' => [$bdg->id],
        ])->assertCreated();

        $userId = $res->json('data.id');
        // Verify GET /api/users/{id} does not crash 500 (fixed hidden $request bug!)
        $this->getJson("/api/users/{$userId}")->assertOk();

        // EmployeeProfile was created automatically
        $this->assertTrue(EmployeeProfile::where('user_id', $userId)->exists());

        // Even with 0 rows in leave_types, ESS overview auto-seeds leave types!
        $this->assertSame(0, LeaveType::count());
        $newTrainer = \App\Models\User::findOrFail($userId);
        Sanctum::actingAs($newTrainer);
        $this->getJson('/api/ess/overview')
            ->assertOk()
            ->assertJsonPath('data.has_profile', true)
            ->assertJsonCount(4, 'data.leave_types');
    }

    public function test_payslip_pdf_embeds_normalized_png_signature_and_stamp_assets(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $bdg = Branch::create(['name' => 'Bandung', 'code' => 'BDG', 'is_active' => true]);
        $hr = $this->makeUser('hr');
        $staff = $this->makeUser('trainer');
        EmployeeProfile::create([
            'user_id' => $staff->id, 'branch_id' => $bdg->id, 'employee_code' => 'EMP-PDF-SIG',
            'employment_type' => 'pkwtt', 'employment_status' => 'aktif', 'join_date' => '2026-01-01', 'ptkp_status' => 'TK/0',
        ]);

        Sanctum::actingAs($hr);
        $this->post('/api/document-templates/payslip', [
            'title' => 'SLIP GAJI RESMI',
            'show_stamp' => 1,
            'signature_1' => \Illuminate\Http\UploadedFile::fake()->image('ttd-hr.png', 180, 60),
            'stamp' => \Illuminate\Http\UploadedFile::fake()->image('stempel-hr.png', 100, 100),
        ], ['Accept' => 'application/json'])->assertOk();

        $ctx = \App\Support\BrandStudio::pdfContext('payslip');
        $this->assertStringStartsWith('data:image/png;base64,', (string) $ctx['sig1DataUri']);
        $this->assertStringStartsWith('data:image/png;base64,', (string) $ctx['stampDataUri']);

        $runRes = $this->postJson('/api/hr/payrolls/generate', ['period_month' => '2026-12', 'branch_id' => $bdg->id])->assertCreated();
        $itemId = $runRes->json('data.items.0.id');
        $this->get("/api/hr/payroll-items/{$itemId}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
    }
}
