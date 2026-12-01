<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassGroup;
use App\Models\Invoice;
use App\Models\LeaveType;
use App\Models\TrialWaitlist;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

/** Proves creating brand-new data from ZERO across roles connects end-to-end without relying on seeded data. */
class LiveDemoEndToEndFlowsTest extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_brand_new_program_direct_enrollment_midtrans_direct_sync_and_placement_work_from_scratch(): void
    {
        config([
            'services.midtrans.mode' => 'sandbox',
            'services.midtrans.is_production' => false,
            'services.midtrans.server_key' => 'SB-Mid-server-test',
            'services.midtrans.client_key' => 'SB-Mid-client-test',
        ]);

        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-live-tok-99',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-live-tok-99',
            ], 201),
            'https://api.sandbox.midtrans.com/v2/*/status' => Http::response([
                'status_code' => '200',
                'transaction_id' => 'mid-tx-live-99',
                'transaction_status' => 'settlement',
                'fraud_status' => 'accept',
                'payment_type' => 'qris',
            ], 200),
        ]);

        $bdg = Branch::create(['name' => 'Cabang Baru', 'code' => 'NEW', 'is_active' => true]);
        $admin = $this->makeUser('management', ['manage programs', 'manage classes', 'assign trainers', 'manage invoices']);
        $trainer = $this->makeUser('trainer');
        $trainer->branches()->sync([$bdg->id]);
        $parent = $this->makeUser('parent');

        // 1. Admin creates a BRAND-NEW Program with auto_setup_defaults=true -> Levels & Rubrics immediately exist!
        Sanctum::actingAs($admin);
        $progRes = $this->postJson('/api/programs', [
            'name' => 'AI Robotics Live',
            'jenjang' => 'SMP',
            'tipe' => 'online',
            'price' => 550000,
            'sessions_quota' => 8,
            'is_active' => true,
            'auto_setup_defaults' => true,
        ])->assertCreated();
        $progId = $progRes->json('data.id');
        $levelId = $progRes->json('data.levels.0.id');
        $this->assertNotNull($levelId);
        $this->assertCount(3, $progRes->json('data.rubric_criteria'));

        // 2. Admin creates a brand-new Class using that auto-created level & assigns trainer
        $clsId = $this->postJson('/api/class-groups', [
            'branch_id' => $bdg->id, 'program_id' => $progId, 'level_id' => $levelId,
            'name' => 'AI Robotics Live A', 'capacity' => 8,
        ])->assertCreated()->json('data.id');
        $this->postJson('/api/trainer-assignments', [
            'class_group_id' => $clsId, 'trainer_id' => $trainer->id, 'role' => 'utama',
        ])->assertCreated();

        // 3. Brand-new Parent does Direct Enrollment without trial -> immediately gets Invoice
        Sanctum::actingAs($parent);
        $directRes = $this->postJson('/api/parent/direct-enrollments', [
            'student_name' => 'Zaki Pratama',
            'education_level' => 'smp',
            'origin_school' => 'SMPN 2 Bandung',
            'program_id' => $progId,
            'branch_id' => $bdg->id,
            'consent' => true,
        ])->assertCreated();
        $invId = $directRes->json('data.invoice.id');

        // 4. Parent starts Midtrans Sandbox checkout & calls Direct Status Sync (ZERO domain/Notification URL needed!)
        $txId = $this->postJson("/api/parent/invoices/{$invId}/checkout", ['channel' => 'qris'])
            ->assertCreated()
            ->json('data.id');

        $this->postJson("/api/parent/invoices/{$invId}/checkout/{$txId}/sync")
            ->assertOk()
            ->assertJsonPath('data.transaction_status', 'settlement')
            ->assertJsonPath('invoice_status', 'paid');

        $this->assertSame('paid', Invoice::findOrFail($invId)->status);
    }

    public function test_global_null_branch_records_are_visible_to_branch_staff_while_other_branch_stays_isolated(): void
    {
        $bdg = Branch::create(['name' => 'Bandung', 'code' => 'BDG', 'is_active' => true]);
        $jkt = Branch::create(['name' => 'Jakarta', 'code' => 'JKT', 'is_active' => true]);
        $program = $this->makeProgram(500000);

        Voucher::create(['code' => 'GLOBAL10', 'name' => 'Promo Global', 'discount_type' => 'percent', 'discount_value' => 10, 'branch_id' => null, 'is_active' => true]);
        Voucher::create(['code' => 'JKT10', 'name' => 'Promo Jakarta', 'discount_type' => 'percent', 'discount_value' => 10, 'branch_id' => $jkt->id, 'is_active' => true]);

        TrialWaitlist::create(['program_id' => $program->id, 'branch_id' => null, 'child_name' => 'Waitlist Global', 'education_level' => 'sd', 'origin_school' => 'SD 1', 'parent_name' => 'Ibu A', 'parent_email' => 'a@test.id', 'parent_phone' => '08111', 'status' => 'waiting']);
        TrialWaitlist::create(['program_id' => $program->id, 'branch_id' => $jkt->id, 'child_name' => 'Waitlist JKT', 'education_level' => 'sd', 'origin_school' => 'SD 2', 'parent_name' => 'Ibu B', 'parent_email' => 'b@test.id', 'parent_phone' => '08112', 'status' => 'waiting']);

        $bdgStaff = $this->makeUser('management', ['manage invoices', 'manage leads']);
        $bdgStaff->update(['branch_scope' => 'assigned']);
        $bdgStaff->branches()->sync([$bdg->id]);

        Sanctum::actingAs($bdgStaff);
        $vouchers = collect($this->getJson('/api/vouchers')->assertOk()->json('data'))->pluck('code')->all();
        $this->assertContains('GLOBAL10', $vouchers);
        $this->assertNotContains('JKT10', $vouchers);

        $waitlists = collect($this->getJson('/api/trial-waitlists')->assertOk()->json('data'))->pluck('child_name')->all();
        $this->assertContains('Waitlist Global', $waitlists);
        $this->assertNotContains('Waitlist JKT', $waitlists);
    }

    public function test_sync_users_auto_provisions_hr_profiles_so_new_staff_immediately_works_in_ess(): void
    {
        $bdg = Branch::create(['name' => 'Bandung', 'code' => 'BDG', 'is_active' => true]);
        LeaveType::create(['code' => 'ANNUAL', 'name' => 'Cuti Tahunan', 'default_annual_quota' => 12, 'is_paid' => true]);
        $hr = $this->makeUser('hr');
        $newTrainer = $this->makeUser('trainer');
        $newTrainer->branches()->sync([$bdg->id]);

        Sanctum::actingAs($hr);
        $this->postJson('/api/hr/employees/sync-users')
            ->assertOk()
            ->assertJsonPath('data.created_count', 2);

        // Brand-new trainer can immediately open /api/ess/overview with has_profile = true!
        Sanctum::actingAs($newTrainer);
        $this->getJson('/api/ess/overview')
            ->assertOk()
            ->assertJsonPath('data.has_profile', true);
    }
}
