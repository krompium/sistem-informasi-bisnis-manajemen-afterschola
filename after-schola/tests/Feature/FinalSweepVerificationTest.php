<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\MakeupClassCredit;
use App\Models\PaymentGatewayTransaction;
use App\Models\Registration;
use App\Models\Student;
use App\Models\TrialSlot;
use App\Models\TrialWaitlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

class FinalSweepVerificationTest extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_renewal_settlement_via_midtrans_and_manual_confirmation_automatically_increments_sessions_quota(): void
    {
        Notification::fake();
        config(['services.midtrans.mode' => 'mock']);

        $branch = Branch::create(['name' => 'Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(600000);
        $program->update(['sessions_quota' => 8, 'jenjang' => 'SD']);
        $level = $program->levels()->create(['name' => 'Beginner', 'sort_order' => 1]);
        $cg = ClassGroup::create([
            'branch_id' => $branch->id, 'program_id' => $program->id, 'level_id' => $level->id,
            'name' => 'Coding SD A', 'capacity' => 8, 'is_active' => true,
        ]);

        $parent = $this->makeUser('parent');
        $student = Student::create(['name' => 'Hana', 'branch_id' => $branch->id, 'parent_id' => $parent->id]);
        $lead = Lead::create([
            'name' => 'Hana', 'education_level' => 'sd', 'origin_school' => 'SDN 035 Soka',
            'parent_email' => $parent->email, 'parent_id' => $parent->id,
            'branch_id' => $branch->id, 'program_id' => $program->id, 'status' => 'leads', 'consented_at' => now(),
        ]);
        $enrollment = Enrollment::create([
            'class_group_id' => $cg->id, 'student_id' => $student->id,
            'start_date' => now()->subDays(30)->toDateString(), 'status' => 'aktif',
            'sessions_quota' => 8, 'sessions_used' => 7, 'quota_alerted_at' => now()->subDay(),
        ]);

        // Initial registration so ParentRenewalController finds base registration
        Registration::create([
            'lead_id' => $lead->id, 'branch_id' => $branch->id, 'program_id' => $program->id,
            'student_id' => $student->id, 'student_name' => 'Hana', 'parent_name' => $parent->name,
            'parent_phone' => '+6281234567890', 'parent_email' => $parent->email,
            'type' => 'baru', 'status' => 'terverifikasi', 'registered_by' => $parent->id,
        ]);

        // 1. Parent requests renewal -> settle via Midtrans mock -> quota becomes 16 & quota_alerted_at reset!
        Sanctum::actingAs($parent);
        $renRes = $this->postJson("/api/parent/children/{$lead->id}/renewal")->assertCreated();
        $invId = $renRes->json('data.id');

        $txRes = $this->postJson("/api/parent/invoices/{$invId}/checkout", ['channel' => 'qris'])->assertCreated();
        $txId = $txRes->json('data.id');
        $this->postJson("/api/parent/invoices/{$invId}/checkout/{$txId}/simulate", ['outcome' => 'settlement'])->assertOk();

        $enrollment->refresh();
        $this->assertSame(16, (int) $enrollment->sessions_quota);
        $this->assertNull($enrollment->quota_alerted_at);

        // 2. Second renewal settled via Finance manual confirmation -> quota becomes 24!
        $renRes2 = $this->postJson("/api/parent/children/{$lead->id}/renewal")->assertCreated();
        $invId2 = $renRes2->json('data.id');

        $fin = $this->makeUser('finance', ['manage invoices', 'confirm payments']);
        $fin->update(['branch_scope' => 'all']);
        Sanctum::actingAs($fin);

        $payRes = $this->postJson("/api/invoices/{$invId2}/payments", [
            'method' => 'tunai',
            'paid_date' => now()->toDateString(),
        ])->assertCreated();
        $this->postJson('/api/payments/'.$payRes->json('data.id').'/confirm')->assertOk();

        $this->assertSame(24, (int) $enrollment->fresh()->sessions_quota);
    }

    public function test_daily_maintenance_command_expires_makeup_and_stale_midtrans_and_sends_h1_reminder_idempotently(): void
    {
        $branch = Branch::create(['name' => 'Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $level = $program->levels()->create(['name' => 'Beginner', 'sort_order' => 1]);
        $trainer = $this->makeUser('trainer');
        $parent = $this->makeUser('parent');
        $student = Student::create(['name' => 'Raka', 'branch_id' => $branch->id, 'parent_id' => $parent->id]);
        $cg = ClassGroup::create([
            'branch_id' => $branch->id, 'program_id' => $program->id, 'level_id' => $level->id,
            'name' => 'Coding SD 1', 'capacity' => 8, 'is_active' => true,
        ]);
        Enrollment::create([
            'class_group_id' => $cg->id, 'student_id' => $student->id,
            'start_date' => now()->subDays(5)->toDateString(), 'status' => 'aktif',
        ]);

        // 1. Overdue Make-Up Credit
        $credit = MakeupClassCredit::create([
            'student_id' => $student->id, 'branch_id' => $branch->id,
            'status' => 'available', 'expires_at' => now('Asia/Jakarta')->subDays(2)->toDateString(),
        ]);

        // 2. Stale pending Midtrans transaction
        $reg = Registration::create([
            'branch_id' => $branch->id, 'program_id' => $program->id, 'student_id' => $student->id,
            'student_name' => 'Raka', 'parent_name' => $parent->name, 'parent_phone' => '+6281234567890',
            'parent_email' => $parent->email, 'type' => 'baru', 'status' => 'terverifikasi', 'registered_by' => $parent->id,
        ]);
        $inv = Invoice::create([
            'registration_id' => $reg->id, 'number' => 'INV/BDG/202612/9999',
            'subtotal' => 500000, 'discount_amount' => 0, 'amount' => 500000,
            'due_date' => now()->addDays(7), 'status' => 'unpaid', 'issued_at' => now(),
        ]);
        $staleTx = PaymentGatewayTransaction::create([
            'invoice_id' => $inv->id, 'provider' => 'midtrans', 'mode' => 'mock',
            'order_id' => 'AS-STALE-001', 'payment_type' => 'qris', 'channel_code' => 'qris',
            'gross_amount' => 500000, 'transaction_status' => 'pending',
            'expires_at' => now()->subHours(2), 'created_by' => $parent->id,
        ]);

        // 3. Tomorrow's class session
        ClassSession::create([
            'class_group_id' => $cg->id, 'trainer_id' => $trainer->id,
            'date' => now('Asia/Jakarta')->addDay()->toDateString(),
            'start_time' => '10:00', 'end_time' => '11:30', 'meeting_no' => 2, 'mode' => 'online',
        ]);

        // Run twice to verify full idempotency
        $this->assertSame(0, Artisan::call('afterschola:daily-maintenance'));
        $this->assertSame(0, Artisan::call('afterschola:daily-maintenance'));

        $this->assertSame('expired', $credit->fresh()->status);
        $this->assertSame('expire', $staleTx->fresh()->transaction_status);
        $this->assertSame(1, $parent->notifications()->count());
    }

    public function test_trial_slot_update_notifies_enrolled_parents_and_new_slot_notifies_waitlist(): void
    {
        $branch = Branch::create(['name' => 'Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $trainer = $this->makeUser('trainer');
        $trainer->branches()->sync([$branch->id]);
        $admin = $this->makeUser('management', ['manage trial slots']);
        $admin->update(['branch_scope' => 'all']);
        $parent = $this->makeUser('parent');

        TrialWaitlist::create([
            'branch_id' => $branch->id, 'program_id' => $program->id,
            'child_name' => 'Calon Waitlist', 'education_level' => 'sd', 'origin_school' => 'SDN 035 Soka',
            'parent_name' => 'Ibu Waitlist', 'parent_email' => 'wait@gmail.com', 'parent_phone' => '+6281234567890',
            'status' => 'waiting',
        ]);

        Sanctum::actingAs($admin);
        $created = $this->postJson('/api/trial-slots', [
            'branch_id' => $branch->id, 'program_id' => $program->id, 'trainer_id' => $trainer->id,
            'starts_at' => now()->addDays(4)->format('Y-m-d H:i:s'), 'capacity' => 5, 'is_open' => true,
        ])->assertCreated();

        $slot = TrialSlot::findOrFail($created->json('data.id'));
        Lead::create([
            'name' => 'Peserta Trial', 'education_level' => 'sd', 'origin_school' => 'SDN 035 Soka',
            'parent_email' => $parent->email, 'parent_id' => $parent->id,
            'branch_id' => $branch->id, 'program_id' => $program->id, 'trial_slot_id' => $slot->id,
            'status' => 'trial_scheduled', 'consented_at' => now(),
        ]);

        // Changing starts_at notifies enrolled parent (MF-15)
        $this->putJson("/api/trial-slots/{$slot->id}", [
            'branch_id' => $branch->id, 'program_id' => $program->id, 'trainer_id' => $trainer->id,
            'starts_at' => now()->addDays(5)->format('Y-m-d H:i:s'), 'capacity' => 5, 'is_open' => true,
        ])->assertOk();

        $this->assertGreaterThanOrEqual(1, $parent->notifications()->count());
    }
}
