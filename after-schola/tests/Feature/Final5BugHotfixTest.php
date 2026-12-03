<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassGroup;
use App\Models\Enrollment;
use App\Models\Evaluation;
use App\Models\HotIssue;
use App\Models\Invoice;
use App\Models\Student;
use App\Support\BrandStudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

class Final5BugHotfixTest extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_bundle_locks_second_invoice_supports_reversed_invoice_action_and_refunded_receipt_pdf_downloads(): void
    {
        Storage::fake('public');
        Notification::fake();
        config(['services.midtrans.mode' => 'mock']);

        $branch = Branch::create(['name' => 'Bandung', 'code' => 'BDG', 'is_active' => true]);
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

        // 1. Create bundle passing [inv2, inv1] in reversed order
        $bundleTx = $this->postJson('/api/parent/checkout-bundle', [
            'invoice_ids' => [$inv2Id, $inv1Id],
            'channel' => 'qris',
        ])->assertCreated()
            ->assertJsonPath('data.payment_bundle_id', fn ($v) => $v !== null);
        $txId = $bundleTx->json('data.id');

        // 2. BOTH invoices MUST report has_pending_gateway = true and can_pay_manual = false
        $list = $this->getJson('/api/parent/invoices')->assertOk()->json('data');
        $row1 = collect($list)->firstWhere('id', $inv1Id);
        $row2 = collect($list)->firstWhere('id', $inv2Id);
        $this->assertTrue($row1['has_pending_gateway']);
        $this->assertFalse($row1['can_pay_manual']);
        $this->assertTrue($row2['has_pending_gateway']);
        $this->assertFalse($row2['can_pay_manual']);

        // 3. Uploading manual proof on invoice #2 while bundled MUST be rejected (422)
        $this->post("/api/parent/invoices/{$inv2Id}/payments", [
            'proof' => UploadedFile::fake()->image('bukti.jpg', 300, 300),
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        // 4. Starting individual checkout on invoice #2 while bundled MUST be rejected (422)
        $this->postJson("/api/parent/invoices/{$inv2Id}/checkout", ['channel' => 'qris'])->assertUnprocessable();

        // 5. Simulating settlement via inv2Id URL (not inv1Id) MUST succeed (no 404!) and settle both
        $this->postJson("/api/parent/invoices/{$inv2Id}/checkout/{$txId}/simulate", ['outcome' => 'settlement'])
            ->assertOk();
        $this->assertSame('paid', Invoice::findOrFail($inv1Id)->status);
        $this->assertSame('paid', Invoice::findOrFail($inv2Id)->status);

        // 6. Bug #2: Refund invoice #1 -> Credit Note PDF MUST download cleanly (200 application/pdf) for both Finance & Parent
        $fin = $this->makeUser('finance', ['manage invoices', 'confirm payments']);
        $fin->update(['branch_scope' => 'all']);
        Sanctum::actingAs($fin);
        $this->postJson("/api/invoices/{$inv1Id}/refund", [
            'amount' => 500000, 'method' => 'transfer', 'reason' => 'Batal sebelum mulai',
        ])->assertOk()->assertJsonPath('data.status', 'refunded');

        $finPdf = $this->get("/api/invoices/{$inv1Id}/receipt")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $finPdf->getContent());

        Sanctum::actingAs($parent);
        $parentPdf = $this->get("/api/parent/invoices/{$inv1Id}/receipt")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $parentPdf->getContent());
    }

    public function test_hot_issue_date_only_today_stays_active_and_report_blade_uses_rubric_snapshot(): void
    {
        // Bug #4: HotIssue with date-only expires_at = today (WIB) remains active all day
        $admin = $this->makeUser('management', ['manage hot issues']);
        $admin->update(['branch_scope' => 'all']);
        Sanctum::actingAs($admin);

        $todayWib = now('Asia/Jakarta')->toDateString();
        $this->postJson('/api/hot-issues', [
            'title' => 'Berlaku Hari Ini',
            'message' => 'Harus tampil sampai 23:59:59 WIB',
            'severity' => 'info',
            'expires_at' => $todayWib,
        ])->assertCreated()
            ->assertJsonPath('data.expires_at', $todayWib);

        $this->getJson('/api/hot-issues/active')
            ->assertOk()
            ->assertJsonFragment(['title' => 'Berlaku Hari Ini']);

        // Bug #5: report.blade.php renders rubric snapshot name & max_score even after criterion is mutated
        $branch = Branch::create(['name' => 'Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $level = $program->levels()->create(['name' => 'Beginner', 'sort_order' => 1]);
        $crit = $program->rubricCriteria()->create(['name' => 'Algoritma Snapshot Asli', 'max_score' => 10]);
        $trainer = $this->makeUser('trainer');
        $parent = $this->makeUser('parent');
        $cg = ClassGroup::create(['branch_id' => $branch->id, 'program_id' => $program->id, 'level_id' => $level->id, 'name' => 'SD 1', 'capacity' => 8, 'is_active' => true]);
        $student = Student::create(['name' => 'Hana', 'branch_id' => $branch->id, 'parent_id' => $parent->id]);
        $enroll = Enrollment::create(['class_group_id' => $cg->id, 'student_id' => $student->id, 'start_date' => now()->toDateString(), 'status' => 'aktif']);

        $eval = Evaluation::create(['enrollment_id' => $enroll->id, 'period' => '2026-12', 'summary' => 'Bagus', 'evaluator_id' => $trainer->id]);
        $eval->report()->create(['status' => 'terkirim', 'sent_at' => now()]);
        $eval->criteria()->sync([$crit->id => ['score' => 9, 'criterion_name_snapshot' => 'Algoritma Snapshot Asli', 'max_score_snapshot' => 10]]);

        $crit->update(['name' => 'Nama Baru Yang Harus Diabaikan', 'max_score' => 50]);

        $eval->load(['enrollment.student', 'enrollment.classGroup.program.rubricCriteria', 'enrollment.classGroup.level', 'enrollment.classGroup.branch', 'evaluator', 'criteria', 'report']);
        $html = view('exports.report', [
            'evaluation' => $eval,
            'branch' => $branch,
            'attendanceSummary' => ['hadir' => 8, 'izin' => 0, 'sakit' => 0, 'alpha' => 0, 'total' => 8],
        ] + BrandStudio::pdfContext('report'))->render();

        $this->assertStringContainsString('Algoritma Snapshot Asli', $html);
        $this->assertStringNotContainsString('Nama Baru Yang Harus Diabaikan', $html);
    }
}
