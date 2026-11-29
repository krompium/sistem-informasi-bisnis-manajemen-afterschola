<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchRoom;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Holiday;
use App\Models\Invoice;
use App\Models\LearningModule;
use App\Models\Student;
use App\Support\StudentPlacement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

/** Patch 20: Session quota + alerts, invoice refund + net income, direct enrollment, multi-program, Student Portal PIN, make-up credit, rooms & holidays. */
class CommercialWave2Patch20Test extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_direct_enrollment_multi_program_and_quota_low_alert(): void
    {
        $bdg = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $coding = $this->makeProgram(500000);
        $coding->update(['name' => 'Coding Kids', 'sessions_quota' => 2]);
        $english = $this->makeProgram(400000);
        $english->update(['name' => 'English Club', 'sessions_quota' => 4]);
        $lvlC = $coding->levels()->create(['name' => 'Basic', 'sort_order' => 1]);
        $lvlE = $english->levels()->create(['name' => 'Starter', 'sort_order' => 1]);
        $grpC = ClassGroup::create(['program_id' => $coding->id, 'level_id' => $lvlC->id, 'branch_id' => $bdg->id, 'name' => 'Coding A', 'capacity' => 10]);
        $grpE = ClassGroup::create(['program_id' => $english->id, 'level_id' => $lvlE->id, 'branch_id' => $bdg->id, 'name' => 'English A', 'capacity' => 10]);
        $parent = $this->makeUser('parent');
        $parent->update(['phone' => '081234567890']);
        $trainer = $this->makeUser('trainer');
        $coord = $this->makeUser('management', ['manage classes', 'manage schedule']);

        // Direct enrollment without trial immediately creates verified registration + unpaid invoice.
        Sanctum::actingAs($parent);
        $res1 = $this->postJson('/api/parent/direct-enrollments', [
            'student_name' => 'Hana', 'education_level' => 'sd', 'origin_school' => 'SDN 1',
            'program_id' => $coding->id, 'branch_id' => $bdg->id, 'consent' => true,
        ])->assertCreated();
        $inv1 = Invoice::findOrFail($res1->json('data.invoice.id'));
        $inv1->update(['status' => 'paid', 'paid_at' => now()]);

        // Second direct enrollment for the SAME child into a DIFFERENT program (English) reuses Student record.
        $res2 = $this->postJson('/api/parent/direct-enrollments', [
            'student_name' => 'Hana', 'education_level' => 'sd', 'origin_school' => 'SDN 1',
            'program_id' => $english->id, 'branch_id' => $bdg->id, 'consent' => true,
        ])->assertCreated();
        $inv2 = Invoice::findOrFail($res2->json('data.invoice.id'));
        $inv2->update(['status' => 'paid', 'paid_at' => now()]);

        $this->assertSame(1, Student::where('parent_id', $parent->id)->count());

        // Place same student into BOTH Coding and English (multi-program works!).
        $placement = app(StudentPlacement::class);
        $e1 = $placement->place($inv1->registration->fresh(), $grpC, null);
        $e2 = $placement->place($inv2->registration->fresh(), $grpE, null);
        $this->assertSame($e1->student_id, $e2->student_id);
        $this->assertSame(2, $e1->sessions_quota);

        // Locking 1 session consumes 1/2 quota -> remaining = 1 -> triggers low-quota renewal alert.
        $session = ClassSession::create([
            'class_group_id' => $grpC->id, 'trainer_id' => $trainer->id,
            'date' => now(config('app.display_timezone'))->toDateString(), 'start_time' => '15:00', 'end_time' => '16:30', 'meeting_no' => 1, 'mode' => 'onsite',
        ]);
        Sanctum::actingAs($coord);
        $this->postJson("/api/class-sessions/{$session->id}/lock")->assertOk();

        $this->assertSame(1, $e1->fresh()->sessions_used);
        $this->assertNotNull($e1->fresh()->quota_alerted_at);
        $this->assertDatabaseHas('communication_logs', ['event' => 'quota_low']);
    }

    public function test_invoice_refund_updates_status_net_income_and_audit_log(): void
    {
        $bdg = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(600000);
        $finance = $this->makeUser('finance');
        $parent = $this->makeUser('parent');
        $reg = $this->makeRegistration(['status' => 'terverifikasi', 'branch_id' => $bdg->id], $program);
        $inv = Invoice::create(['registration_id' => $reg->id, 'number' => 'INV/BDG/202611/0500', 'subtotal' => 600000, 'amount' => 600000, 'due_date' => now()->toDateString(), 'status' => 'paid', 'issued_at' => now(), 'paid_at' => now()]);
        $inv->payments()->create(['amount' => 600000, 'method' => 'transfer', 'paid_date' => now()->toDateString(), 'status' => 'confirmed', 'confirmed_at' => now()]);

        Sanctum::actingAs($finance);
        $this->postJson("/api/invoices/{$inv->id}/refund", [
            'amount' => 600000, 'method' => 'transfer', 'reference_no' => 'RF-001', 'reason' => 'Batal sebelum kelas mulai',
        ])->assertOk()->assertJsonPath('data.status', 'refunded');

        $this->assertDatabaseHas('activity_logs', ['action' => 'invoice.refunded', 'subject_id' => $inv->id]);

        $this->getJson('/api/finance/income?from='.now()->subDay()->toDateString().'&to='.now()->addDay()->toDateString())
            ->assertOk()
            ->assertJsonPath('data.refunds_total', 600000);
    }

    public function test_isolated_student_portal_pin_login_and_blocked_from_parent_billing(): void
    {
        $bdg = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $lvl = $program->levels()->create(['name' => 'Dasar', 'sort_order' => 1]);
        $grp = ClassGroup::create(['program_id' => $program->id, 'level_id' => $lvl->id, 'branch_id' => $bdg->id, 'name' => 'Coding A', 'capacity' => 10]);
        $parent = $this->makeUser('parent');
        $student = Student::create(['name' => 'Hana', 'branch_id' => $bdg->id, 'parent_id' => $parent->id]);
        $enroll = Enrollment::create(['class_group_id' => $grp->id, 'student_id' => $student->id, 'start_date' => '2026-10-01', 'status' => 'aktif']);
        $mod = LearningModule::create(['program_level_id' => $lvl->id, 'sort_order' => 1, 'title' => 'Modul Scratch 1', 'is_published' => true]);

        // Parent enables 6-digit PIN for Hana.
        Sanctum::actingAs($parent);
        $pinRes = $this->putJson("/api/parent/students/{$student->id}/portal-pin", ['pin_enabled' => true, 'pin' => '123456'])
            ->assertOk();
        $code = $pinRes->json('data.student_code');

        // Student logs in with Code + PIN.
        $login = $this->postJson('/api/student/login', ['student_code' => $code, 'pin' => '123456'])->assertOk();
        $stdToken = $login->json('token');

        // Student views overview and submits LMS project.
        $this->withHeader('Authorization', 'Bearer '.$stdToken)->getJson('/api/student/overview')
            ->assertOk()->assertJsonPath('data.classes.0.modules.0.title', 'Modul Scratch 1');
        $this->withHeader('Authorization', 'Bearer '.$stdToken)->postJson("/api/student/modules/{$mod->id}/submissions", [
            'enrollment_id' => $enroll->id, 'submission_url' => 'https://scratch.mit.edu/projects/555',
        ])->assertCreated();

        // Reset Sanctum auth so we verify student token is strictly rejected (401) on Parent billing API.
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$stdToken)->getJson('/api/parent/invoices')->assertUnauthorized();
    }

    public function test_makeup_credit_auto_granted_and_room_clash_and_holiday_auto_skip(): void
    {
        $bdg = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $lvl = $program->levels()->create(['name' => 'Dasar', 'sort_order' => 1]);
        $grpA = ClassGroup::create(['program_id' => $program->id, 'level_id' => $lvl->id, 'branch_id' => $bdg->id, 'name' => 'Coding A', 'capacity' => 10]);
        $grpB = ClassGroup::create(['program_id' => $program->id, 'level_id' => $lvl->id, 'branch_id' => $bdg->id, 'name' => 'Coding B', 'capacity' => 10]);
        $trainer1 = $this->makeUser('trainer');
        $trainer1->update(['branch_scope' => 'all']);
        $trainer2 = $this->makeUser('trainer');
        $trainer2->update(['branch_scope' => 'all']);
        $coord = $this->makeUser('management', ['manage branches', 'manage classes', 'manage schedule']);
        $parent = $this->makeUser('parent');
        $student = Student::create(['name' => 'Bima', 'branch_id' => $bdg->id, 'parent_id' => $parent->id]);
        Enrollment::create(['class_group_id' => $grpA->id, 'student_id' => $student->id, 'start_date' => '2026-10-01', 'status' => 'aktif']);

        // Create Lab Room + National Holiday on 2026-12-25.
        Sanctum::actingAs($coord);
        $roomId = $this->postJson('/api/branch-rooms', ['branch_id' => $bdg->id, 'code' => 'LAB-1', 'name' => 'Lab Robotik 1', 'capacity' => 12])->assertCreated()->json('data.id');
        $this->postJson('/api/holidays', ['date' => '2026-12-25', 'name' => 'Hari Raya Natal'])->assertCreated();

        // Recurring generator starting 2026-12-18 (2 weekly sessions) skips holiday 2026-12-25 -> creates 12-18 & 01-01.
        $rec = $this->postJson('/api/class-sessions/recurring', [
            'class_group_id' => $grpA->id, 'start_date' => '2026-12-18', 'start_time' => '15:00', 'end_time' => '16:30',
            'start_meeting_no' => 1, 'count' => 2, 'interval_days' => 7, 'mode' => 'onsite', 'branch_room_id' => $roomId, 'trainer_id' => $trainer1->id,
        ])->assertCreated();
        $this->assertSame(['2026-12-18', '2027-01-01'], collect($rec->json('data'))->pluck('date')->all());

        // Different trainer booking the SAME room at overlapping time on 2026-12-18 -> rejected 422!
        $this->postJson('/api/class-sessions', [
            'class_group_id' => $grpB->id, 'date' => '2026-12-18', 'start_time' => '15:30', 'end_time' => '17:00',
            'meeting_no' => 1, 'mode' => 'onsite', 'branch_room_id' => $roomId, 'trainer_id' => $trainer2->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('branch_room_id');

        // Parent sends absence notice >4h before session -> automatically grants 1 Make-Up Class Credit.
        $sessionId = $rec->json('data.0.id');
        Sanctum::actingAs($parent);
        $this->postJson('/api/parent/absence-notices', [
            'class_session_id' => $sessionId, 'student_id' => $student->id, 'reason_type' => 'sakit', 'reason' => 'Flu',
        ])->assertCreated()->assertJsonPath('makeup_credit_granted', true);
        $this->assertDatabaseHas('makeup_class_credits', ['student_id' => $student->id, 'status' => 'available']);
    }
}
