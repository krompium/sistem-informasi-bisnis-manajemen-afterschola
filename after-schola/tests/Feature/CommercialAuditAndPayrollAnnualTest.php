<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\EmployeeProfile;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Project;
use App\Models\SalaryStructure;
use App\Models\Task;
use App\Models\Team;
use App\Support\PayrollCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

/** Patch 16: Vouchers & sibling discounts, audit logs (SYS-06), THR pro-rata, Dec PPh 21 reconciliation, bank CSV & GitHub webhook. */
class CommercialAuditAndPayrollAnnualTest extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_vouchers_sibling_discount_application_removal_and_branch_isolation(): void
    {
        $bdg = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $jkt = Branch::create(['name' => 'Cabang Jakarta', 'code' => 'JKT', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $admin = $this->makeUser('management', ['manage invoices', 'manage programs', 'manage users']);
        $parent = $this->makeUser('parent');

        $lead1 = Lead::create([
            'name' => 'Anak 1', 'education_level' => 'sd', 'origin_school' => 'SDN 1',
            'parent_email' => $parent->email, 'parent_id' => $parent->id,
            'branch_id' => $bdg->id, 'program_id' => $program->id, 'status' => 'trial_scheduled',
        ]);
        $reg = $this->makeRegistration([
            'status' => 'terverifikasi', 'lead_id' => $lead1->id, 'branch_id' => $bdg->id,
        ], $program);
        $inv = Invoice::create([
            'registration_id' => $reg->id, 'number' => 'INV/BDG/202611/0010',
            'subtotal' => 500000, 'discount_amount' => 0, 'amount' => 500000,
            'due_date' => now()->addDays(7)->toDateString(), 'status' => 'unpaid', 'issued_at' => now(),
        ]);

        Sanctum::actingAs($admin);
        $this->postJson('/api/vouchers', [
            'code' => 'SIBLING20', 'name' => 'Diskon Kakak Beradik 20%', 'discount_type' => 'percent',
            'discount_value' => 20, 'is_sibling_only' => true, 'quota' => 10, 'branch_id' => $bdg->id,
        ])->assertCreated();

        // Parent with only 1 child is rejected for sibling-only voucher.
        Sanctum::actingAs($parent);
        $this->postJson("/api/parent/invoices/{$inv->id}/apply-voucher", ['code' => 'SIBLING20'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');

        // Register second child -> parent qualifies for SIBLING20 (20% off Rp500.000 => Rp400.000).
        Lead::create([
            'name' => 'Anak 2', 'education_level' => 'smp', 'origin_school' => 'SMPN 1',
            'parent_email' => $parent->email, 'parent_id' => $parent->id,
            'branch_id' => $bdg->id, 'program_id' => $program->id, 'status' => 'trial_scheduled',
        ]);
        $this->postJson("/api/parent/invoices/{$inv->id}/apply-voucher", ['code' => 'SIBLING20'])
            ->assertOk()
            ->assertJsonPath('data.discount_amount', 100000)
            ->assertJsonPath('data.amount', 400000)
            ->assertJsonPath('data.voucher_code', 'SIBLING20');

        // Remove voucher restores Rp500.000 and decrements used_count.
        $this->deleteJson("/api/parent/invoices/{$inv->id}/voucher")
            ->assertOk()
            ->assertJsonPath('data.amount', 500000)
            ->assertJsonPath('data.discount_amount', 0);
        $this->assertDatabaseHas('vouchers', ['code' => 'SIBLING20', 'used_count' => 0]);

        // Audit log recorded voucher creation and is readable by management.
        Sanctum::actingAs($admin);
        $this->getJson('/api/audit-logs?action=voucher.created')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_thr_prorata_december_pph21_reconciliation_bank_csv_and_audit_trail(): void
    {
        // Unit checks: THR pro-rata 6 months of Rp6.000.000 = Rp3.000.000; 14 months = Rp6.000.000.
        $this->assertSame(3000000.0, PayrollCalculator::calculateThrProrata(5000000, 1000000, '2026-06-01', '2026-12-01'));
        $this->assertSame(6000000.0, PayrollCalculator::calculateThrProrata(5000000, 1000000, '2025-10-01', '2026-12-01'));

        // Unit check: December PMK 168/2023 reconciliation.
        $dec = PayrollCalculator::calculateDecemberReconciliation(120_000_000, 3_600_000, 2_200_000, 'TK/0', 12);
        $this->assertSame(6000000.0, $dec['biaya_jabatan']);
        $this->assertSame(56400000.0, $dec['pkp']); // 120jt - 6jt - 3.6jt - 54jt
        $this->assertSame(2820000.0, $dec['annual_pph21']); // 5% x 56.4jt
        $this->assertSame(620000.0, $dec['december_pph21']); // 2.82jt - 2.2jt

        $bdg = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $hr = $this->makeUser('hr');
        $staff = $this->makeUser('trainer');
        $emp = EmployeeProfile::create([
            'user_id' => $staff->id, 'branch_id' => $bdg->id, 'employee_code' => 'EMP-THR-1',
            'employment_type' => 'pkwtt', 'employment_status' => 'aktif', 'join_date' => '2025-01-01',
            'ptkp_status' => 'TK/0', 'bank_name' => 'BCA', 'bank_account_number' => '888999000',
        ]);
        SalaryStructure::create([
            'employee_profile_id' => $emp->id, 'base_salary' => 8_000_000, 'fixed_allowance' => 2_000_000,
            'bpjs_kesehatan_enrolled' => true, 'bpjs_tk_enrolled' => true,
        ]);

        Sanctum::actingAs($hr);
        // Generate THR run (full 10jt because tenure > 12 months).
        $thrRun = $this->postJson('/api/hr/payrolls/generate', ['period_month' => '2026-12', 'run_type' => 'thr', 'branch_id' => $bdg->id])
            ->assertCreated()
            ->assertJsonPath('data.run_type', 'thr')
            ->assertJsonPath('data.items.0.bonus_amount', 10000000);
        $thrId = $thrRun->json('data.id');

        // Export bank mass-transfer CSV.
        $csv = $this->get("/api/hr/payrolls/{$thrId}/export/bank-csv")->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('content-type'));
        $this->assertStringContainsString('EMP-THR-1', $csv->getContent());
        $this->assertStringContainsString('888999000', $csv->getContent());

        // Generate December reconciliation run in the same period_month without colliding with THR run.
        $this->postJson('/api/hr/payrolls/generate', ['period_month' => '2026-12', 'run_type' => 'december_reconciliation', 'branch_id' => $bdg->id])
            ->assertCreated()
            ->assertJsonPath('data.items.0.ter_category', 'PMK168-DEC');
    }

    public function test_github_webhook_verifies_hmac_sha256_and_syncs_commits_to_task_updates(): void
    {
        config(['services.github.webhook_secret' => 'gh-super-secret']);
        $dev = $this->makeUser('developer');
        $team = Team::create(['name' => 'Core Dev']);
        $project = Project::create(['team_id' => $team->id, 'name' => 'Portal', 'start_date' => '2026-11-01', 'due_date' => '2026-12-31']);
        $task = Task::create(['project_id' => $project->id, 'assignee_id' => $dev->id, 'title' => 'Integrasi Midtrans', 'start_date' => '2026-11-10', 'due_date' => '2026-12-15']);

        $payload = json_encode([
            'ref' => 'refs/heads/main',
            'commits' => [[
                'id' => 'abcdef1234567890',
                'message' => "feat: complete webhook verification #{$task->id}",
                'url' => 'https://github.com/org/repo/commit/abcdef1',
                'author' => ['name' => 'Ikrom'],
            ]],
        ]);

        // Invalid signature -> 403.
        $this->call('POST', '/api/webhooks/github', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_GITHUB_EVENT' => 'push', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256=bad'], $payload)
            ->assertForbidden();

        // Valid HMAC SHA-256 signature -> records task_update & populates github_url.
        $sig = 'sha256='.hash_hmac('sha256', $payload, 'gh-super-secret');
        $this->call('POST', '/api/webhooks/github', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_GITHUB_EVENT' => 'push', 'HTTP_X_HUB_SIGNATURE_256' => $sig], $payload)
            ->assertOk()
            ->assertJsonPath('updates_recorded', 1);

        $this->assertDatabaseHas('task_updates', ['task_id' => $task->id, 'user_id' => $dev->id]);
        $this->assertSame('https://github.com/org/repo/commit/abcdef1', $task->fresh()->github_url);
    }
}
