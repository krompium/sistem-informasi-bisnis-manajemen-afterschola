<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassGroup;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\ProgramLevel;
use App\Models\Student;
use App\Models\TrialSlot;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

class Wave2RegistrationAndPaymentTest extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_trial_exposes_trainer_locks_education_level_prevents_duplicate_and_allows_cancel(): void
    {
        Notification::fake();
        $branch = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $sdProgram = $this->makeProgram(500000);
        $sdProgram->update(['jenjang' => 'SD']);
        $smpProgram = $this->makeProgram(650000);
        $smpProgram->update(['jenjang' => 'SMP']);
        $trainer = $this->makeUser('trainer');
        $trainer->update(['name' => 'Kak Rina']);

        $sdSlot = TrialSlot::create([
            'branch_id' => $branch->id, 'program_id' => $sdProgram->id, 'trainer_id' => $trainer->id,
            'starts_at' => now()->addDays(3), 'capacity' => 5, 'is_open' => true,
        ]);
        $smpSlot = TrialSlot::create([
            'branch_id' => $branch->id, 'program_id' => $smpProgram->id, 'trainer_id' => $trainer->id,
            'starts_at' => now()->addDays(4), 'capacity' => 5, 'is_open' => true,
        ]);

        // M-35: Public trial slot exposes trainer name
        $this->getJson('/api/public/trial-slots?program_id='.$sdProgram->id)
            ->assertOk()
            ->assertJsonPath('data.0.trainer.name', 'Kak Rina');

        // M-34: SD child blocked from booking SMP trial slot (422)
        $this->postJson('/api/public/trial-registrations', [
            'parent_name' => 'Ibu Uji',
            'parent_email' => 'uji.level@gmail.com',
            'parent_phone' => '+6281234567890',
            'name' => 'Budi SD',
            'birth_date' => '2017-05-10',
            'education_level' => 'sd',
            'origin_class' => 'Kelas 3 SD',
            'origin_school' => 'SDN 035 Soka',
            'trial_slot_id' => $smpSlot->id,
            'consent' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('trial_slot_id');

        // M-33 & DEF-02: Valid SD booking stores birth_date & origin_class; retry within 10m does NOT duplicate
        $payload = [
            'parent_name' => 'Ibu Uji',
            'parent_email' => 'uji.level@gmail.com',
            'parent_phone' => '+6281234567890',
            'name' => 'Budi SD',
            'birth_date' => '2017-05-10',
            'education_level' => 'sd',
            'origin_class' => 'Kelas 3 SD',
            'origin_school' => 'SDN 035 Soka',
            'trial_slot_id' => $sdSlot->id,
            'consent' => true,
        ];
        $first = $this->postJson('/api/public/trial-registrations', $payload)->assertCreated();
        $second = $this->postJson('/api/public/trial-registrations', $payload)->assertOk();
        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, Lead::count());

        $lead = Lead::firstOrFail();
        $this->assertSame('2017-05-10', $lead->birth_date->toDateString());
        $this->assertSame('Kelas 3 SD', $lead->origin_class);

        // MF-08: Parent can cancel trial and release seat immediately
        Sanctum::actingAs($lead->parent);
        $this->postJson("/api/parent/children/{$lead->id}/cancel-trial", ['reason' => 'Berhalangan hadir'])
            ->assertOk()
            ->assertJsonPath('data.stage', 'tidak_lanjut');
        $this->assertNull($lead->fresh()->trial_slot_id);
    }

    public function test_unpaid_direct_enrollment_is_locked_from_student_pin_panel_and_full_refund_revokes_tokens(): void
    {
        Notification::fake();
        $branch = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(600000);
        $program->update(['jenjang' => 'SD']);
        $level = $program->levels()->create(['name' => 'Beginner', 'sort_order' => 1]);
        $parent = $this->makeUser('parent');
        $parent->update(['phone' => '+6281234567890']);

        Sanctum::actingAs($parent);

        // 1. Direct enrollment creates unpaid invoice — MUST NOT expose child in Student Portal PIN panel (DEF-03)
        $res = $this->postJson('/api/parent/direct-enrollments', [
            'student_name' => 'Alya Unpaid',
            'birth_date' => '2016-08-12',
            'gender' => 'P',
            'education_level' => 'sd',
            'origin_class' => 'Kelas 4 SD',
            'origin_school' => 'SDN 035 Soka',
            'program_id' => $program->id,
            'branch_id' => $branch->id,
            'emergency_contact_name' => 'Ayah Alya',
            'emergency_contact_phone' => '+6281299988877',
            'consent' => true,
        ])->assertCreated();

        $this->getJson('/api/parent/learning-extras')
            ->assertOk()
            ->assertJsonCount(0, 'data.students');

        // B-05: Repeating direct enrollment reuses the same unpaid invoice instead of duplicating
        $retry = $this->postJson('/api/parent/direct-enrollments', [
            'student_name' => 'Alya Unpaid',
            'education_level' => 'sd',
            'origin_school' => 'SDN 035 Soka',
            'program_id' => $program->id,
            'branch_id' => $branch->id,
            'consent' => true,
        ])->assertOk()
            ->assertJsonPath('data.reused_existing', true);
        $this->assertSame($res->json('data.invoice.id'), $retry->json('data.invoice.id'));

        // 2. Once paid & enrolled actively, child appears in Student Portal PIN panel
        $inv = Invoice::findOrFail($res->json('data.invoice.id'));
        $inv->update(['status' => 'paid', 'paid_at' => now()]);
        $student = Student::where('parent_id', $parent->id)->firstOrFail();
        $cg = ClassGroup::create([
            'branch_id' => $branch->id, 'program_id' => $program->id, 'level_id' => $level->id,
            'name' => 'Coding SD A', 'capacity' => 8, 'is_active' => true,
        ]);
        Enrollment::create([
            'class_group_id' => $cg->id, 'student_id' => $student->id,
            'start_date' => now()->toDateString(), 'status' => 'aktif',
        ]);
        $student->update(['pin_enabled' => true]);
        DB::table('student_portal_tokens')->insert([
            'student_id' => $student->id, 'token_hash' => hash('sha256', 'std_test_tok'),
            'expires_at' => now()->addDays(7), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->getJson('/api/parent/learning-extras')
            ->assertOk()
            ->assertJsonCount(1, 'data.students')
            ->assertJsonPath('data.students.0.name', 'Alya Unpaid');

        // 3. Full 100% refund by Finance releases enrollment & revokes Student Portal tokens (C-03, MF-43)
        $fin = $this->makeUser('finance', ['manage invoices', 'confirm payments']);
        $fin->update(['branch_scope' => 'all']);
        Sanctum::actingAs($fin);

        $this->postJson("/api/invoices/{$inv->id}/refund", [
            'amount' => 600000,
            'method' => 'transfer',
            'reason' => 'Batal sebelum kelas dimulai',
        ])->assertOk()
            ->assertJsonPath('data.status', 'refunded');

        $this->assertFalse((bool) $student->fresh()->pin_enabled);
        $this->assertSame(0, DB::table('student_portal_tokens')->where('student_id', $student->id)->count());
        $this->assertSame(0, Enrollment::where('student_id', $student->id)->where('status', 'aktif')->count());
    }

    public function test_hybrid_payment_mutual_exclusion_reuse_token_cancel_bundle_and_void_voucher_rollback(): void
    {
        Storage::fake('public');
        Notification::fake();
        config(['services.midtrans.mode' => 'mock']);

        $branch = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $program->update(['jenjang' => 'SD']);
        $parent = $this->makeUser('parent');
        $parent->update(['phone' => '+6281234567890']);

        Sanctum::actingAs($parent);

        $d1 = $this->postJson('/api/parent/direct-enrollments', [
            'student_name' => 'Anak Satu', 'education_level' => 'sd', 'origin_school' => 'SDN 035 Soka',
            'program_id' => $program->id, 'branch_id' => $branch->id, 'consent' => true,
        ])->assertCreated();
        $inv1Id = $d1->json('data.invoice.id');

        $d2 = $this->postJson('/api/parent/direct-enrollments', [
            'student_name' => 'Anak Dua', 'education_level' => 'sd', 'origin_school' => 'SDN 035 Soka',
            'program_id' => $program->id, 'branch_id' => $branch->id, 'consent' => true,
        ])->assertCreated();
        $inv2Id = $d2->json('data.invoice.id');

        // 1. MF-24: Reuse active Midtrans pending tx for same channel
        $tx1 = $this->postJson("/api/parent/invoices/{$inv1Id}/checkout", ['channel' => 'qris'])->assertCreated();
        $tx1Again = $this->postJson("/api/parent/invoices/{$inv1Id}/checkout", ['channel' => 'qris'])->assertCreated();
        $this->assertSame($tx1->json('data.order_id'), $tx1Again->json('data.order_id'));

        // 2. Mutual exclusion: manual proof upload blocked while Midtrans pending is active
        $this->post("/api/parent/invoices/{$inv1Id}/payments", [
            'proof' => UploadedFile::fake()->image('bukti.jpg', 400, 400),
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        // 3. C-02: Cancel Midtrans tx -> now manual proof upload succeeds -> Midtrans blocked until manual cancelled (MF-25)
        $txId = $tx1->json('data.id');
        $this->postJson("/api/parent/invoices/{$inv1Id}/checkout/{$txId}/cancel")->assertOk();

        $payRes = $this->post("/api/parent/invoices/{$inv1Id}/payments", [
            'proof' => UploadedFile::fake()->image('bukti.jpg', 400, 400),
        ], ['Accept' => 'application/json'])->assertCreated();
        $payId = $payRes->json('data.id');

        $this->postJson("/api/parent/invoices/{$inv1Id}/checkout", ['channel' => 'qris'])->assertUnprocessable();

        // Cancel pending manual proof -> unlocks Midtrans again!
        $this->deleteJson("/api/parent/invoices/{$inv1Id}/payments/{$payId}")->assertOk();

        // 4. C-05: Multi-Child Bundle Checkout settles BOTH invoices atomically
        $bundleTx = $this->postJson('/api/parent/checkout-bundle', [
            'invoice_ids' => [$inv1Id, $inv2Id],
            'channel' => 'qris',
        ])->assertCreated()
            ->assertJsonPath('data.gross_amount', 1000000);

        $bTxId = $bundleTx->json('data.id');
        $this->postJson("/api/parent/invoices/{$inv1Id}/checkout/{$bTxId}/simulate", ['outcome' => 'settlement'])
            ->assertOk();

        $this->assertSame('paid', Invoice::findOrFail($inv1Id)->status);
        $this->assertSame('paid', Invoice::findOrFail($inv2Id)->status);

        // 5. MF-21: Voiding an invoice with a voucher rolls back voucher.used_count
        $d3 = $this->postJson('/api/parent/direct-enrollments', [
            'student_name' => 'Anak Tiga', 'education_level' => 'sd', 'origin_school' => 'SDN 035 Soka',
            'program_id' => $program->id, 'branch_id' => $branch->id, 'consent' => true,
        ])->assertCreated();
        $inv3Id = $d3->json('data.invoice.id');

        $voucher = Voucher::create([
            'code' => 'ROLLBACK10', 'name' => 'Promo Rollback', 'discount_type' => 'percent',
            'discount_value' => 10, 'quota' => 5, 'used_count' => 0, 'is_active' => true,
        ]);
        $this->postJson("/api/parent/invoices/{$inv3Id}/apply-voucher", ['code' => 'ROLLBACK10'])->assertOk();
        $this->assertSame(1, $voucher->fresh()->used_count);

        $fin = $this->makeUser('finance', ['manage invoices']);
        $fin->update(['branch_scope' => 'all']);
        Sanctum::actingAs($fin);
        $this->postJson("/api/invoices/{$inv3Id}/void", ['reason' => 'Batal daftar'])->assertOk();
        $this->assertSame(0, $voucher->fresh()->used_count);
    }
}
