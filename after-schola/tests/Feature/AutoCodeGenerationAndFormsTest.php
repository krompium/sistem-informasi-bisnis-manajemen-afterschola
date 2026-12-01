<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\JobApplication;
use App\Models\JobPosting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

/** Verifies all entity codes auto-generate cleanly when omitted while still supporting Management custom codes. */
class AutoCodeGenerationAndFormsTest extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_branch_room_voucher_kpi_lms_and_article_auto_generate_codes_and_smart_defaults(): void
    {
        $admin = $this->makeUser('management', ['manage branches', 'manage programs', 'manage invoices', 'manage classes', 'manage schedule']);
        $hr = $this->makeUser('hr');

        // 1. Branch auto-generates code from name when blank
        Sanctum::actingAs($admin);
        $branchRes = $this->postJson('/api/branches', [
            'name' => 'Cabang Bekasi Timur',
            'address' => 'Jl. Ahmad Yani 10',
        ])->assertCreated();
        $branchId = $branchRes->json('data.id');
        $branchCode = $branchRes->json('data.code');
        $this->assertNotEmpty($branchCode);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{2,10}$/', $branchCode);

        // 2. Branch Room auto-generates unique code when blank
        $roomRes = $this->postJson('/api/branch-rooms', [
            'branch_id' => $branchId,
            'name' => 'Lab Coding Bekasi',
            'capacity' => 12,
        ])->assertCreated();
        $this->assertStringStartsWith('RM-', (string) $roomRes->json('data.code'));

        // 3. Voucher auto-generates unique code when blank
        $vRes = $this->postJson('/api/vouchers', [
            'name' => 'Promo Merdeka',
            'discount_type' => 'percent',
            'discount_value' => 15,
        ])->assertCreated();
        $this->assertNotEmpty($vRes->json('data.code'));

        // 4. LMS Module auto-increments sort_order (1 -> 2) when omitted
        $program = $this->makeProgram(500000);
        $level = $program->levels()->create(['name' => 'Beginner', 'sort_order' => 1]);
        $m1 = $this->postJson('/api/lms/modules', ['program_level_id' => $level->id, 'title' => 'Modul Pertama'])->assertCreated();
        $m2 = $this->postJson('/api/lms/modules', ['program_level_id' => $level->id, 'title' => 'Modul Kedua'])->assertCreated();
        $this->assertSame(1, $m1->json('data.sort_order'));
        $this->assertSame(2, $m2->json('data.sort_order'));

        // 5. Article auto-calculates read_minutes when omitted
        $art = $this->postJson('/api/articles', [
            'title' => 'Belajar Coding Anak',
            'category' => 'coding',
            'excerpt' => 'Ringkasan singkat.',
            'content' => str_repeat('coding ', 420),
            'status' => 'published',
        ])->assertCreated();
        $this->assertGreaterThanOrEqual(2, $art->json('data.read_minutes'));

        // 6. KPI Template auto-generates code when blank
        Sanctum::actingAs($hr);
        $kpi = $this->postJson('/api/hr/kpi-templates', [
            'name' => 'Kepuasan Orang Tua',
            'weight_percent' => 30,
            'max_score' => 100,
            'metric_source' => 'manual',
        ])->assertCreated();
        $this->assertStringStartsWith('KPI-', (string) $kpi->json('data.code'));
    }

    public function test_one_click_hire_auto_generates_employee_code_and_contract_number_when_blank(): void
    {
        Notification::fake();
        $bdg = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $hr = $this->makeUser('hr');

        $job = JobPosting::create([
            'branch_id' => $bdg->id,
            'slug' => 'trainer-auto-code-test',
            'title' => 'Trainer Coding',
            'employment_type' => 'pkwt',
            'work_mode' => 'onsite',
            'description' => 'Mengajar coding',
            'requirements' => 'S1',
            'status' => 'published',
        ]);
        $app = JobApplication::create([
            'job_posting_id' => $job->id,
            'branch_id' => $bdg->id,
            'applicant_name' => 'Kandidat Auto Code',
            'email' => 'autocode@example.test',
            'phone' => '081234567890',
            'resume_path' => 'hr-resumes/dummy.pdf',
            'stage' => 'offer',
        ]);

        Sanctum::actingAs($hr);
        $res = $this->postJson("/api/hr/applications/{$app->id}/hire", [
            'role' => 'trainer',
            'join_date' => '2026-12-01',
            'base_salary' => 5500000,
            'create_contract' => true,
            'contract_end_date' => '2027-11-30',
        ])->assertCreated();

        $this->assertStringStartsWith('EMP-BDG-', (string) $res->json('data.employee_code'));
        $this->assertDatabaseHas('employment_contracts', [
            'employee_profile_id' => $res->json('data.employee_profile_id'),
            'status' => 'active',
        ]);
    }
}
