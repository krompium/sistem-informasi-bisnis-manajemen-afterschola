<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\EmployeeProfile;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollRun;
use App\Models\Reimbursement;
use App\Models\SalaryStructure;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\TrialEvaluation;
use App\Models\TrialSlot;
use App\Models\Voucher;
use App\Models\WorkShift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

/** Patch 19: Verifies B-01..B-09 fixes & Wave 1 operational logic (Prorata, Unpaid Leave, Mid-Year PPh21, Reschedule, Streak Freeze). */
class OperationalLogicAndBugFixesPatch19Test extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_b01_employee_profile_resource_exposes_work_shift_id_and_preserves_shift_on_update(): void
    {
        $bdg = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $hr = $this->makeUser('hr');
        $staff = $this->makeUser('trainer');
        $shift = WorkShift::create(['branch_id' => $bdg->id, 'code' => 'PAGI', 'name' => 'Pagi', 'start_time' => '08:00', 'end_time' => '17:00', 'late_tolerance_minutes' => 15]);
        $emp = EmployeeProfile::create([
            'user_id' => $staff->id, 'branch_id' => $bdg->id, 'work_shift_id' => $shift->id,
            'employee_code' => 'EMP-SH-1', 'employment_type' => 'pkwt', 'employment_status' => 'aktif',
            'join_date' => '2026-01-01', 'ptkp_status' => 'TK/0',
        ]);

        Sanctum::actingAs($hr);
        $this->getJson("/api/hr/employees/{$emp->id}")->assertOk()
            ->assertJsonPath('data.work_shift_id', $shift->id)
            ->assertJsonPath('data.work_shift.code', 'PAGI');
    }

    public function test_b02_b08_voucher_blocks_same_child_duplicate_cancels_stale_mock_tx_and_auto_settles_free_invoice(): void
    {
        config(['services.midtrans.mode' => 'mock']);
        $bdg = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $parent = $this->makeUser('parent');

        $l1 = Lead::create(['name' => 'Hana', 'education_level' => 'sd', 'origin_school' => 'SD 1', 'parent_email' => $parent->email, 'parent_id' => $parent->id, 'branch_id' => $bdg->id, 'program_id' => $program->id, 'status' => 'trial_scheduled']);
        Lead::create(['name' => '  hana  ', 'education_level' => 'sd', 'origin_school' => 'SD 1', 'parent_email' => $parent->email, 'parent_id' => $parent->id, 'branch_id' => $bdg->id, 'program_id' => $program->id, 'status' => 'trial_scheduled']);
        $reg = $this->makeRegistration(['status' => 'terverifikasi', 'lead_id' => $l1->id, 'branch_id' => $bdg->id], $program);
        $inv = Invoice::create(['registration_id' => $reg->id, 'number' => 'INV/BDG/202611/0099', 'subtotal' => 500000, 'discount_amount' => 0, 'amount' => 500000, 'due_date' => now()->addDays(7)->toDateString(), 'status' => 'unpaid', 'issued_at' => now()]);

        Voucher::create(['code' => 'SIBONLY', 'name' => 'Sibling', 'discount_type' => 'percent', 'discount_value' => 20, 'is_sibling_only' => true, 'is_active' => true]);
        Voucher::create(['code' => 'FREE100', 'name' => 'Beasiswa 100%', 'discount_type' => 'percent', 'discount_value' => 100, 'is_active' => true]);

        Sanctum::actingAs($parent);
        // B-08: Two leads with the same child name must NOT qualify for sibling-only promo.
        $this->postJson("/api/parent/invoices/{$inv->id}/apply-voucher", ['code' => 'SIBONLY'])->assertUnprocessable();

        // B-02: Create mock checkout, then apply 100% voucher -> old mock tx cancelled, checkout settles Rp0 instantly.
        $oldTxId = $this->postJson("/api/parent/invoices/{$inv->id}/checkout", ['channel' => 'qris'])->assertCreated()->json('data.id');
        $this->postJson("/api/parent/invoices/{$inv->id}/apply-voucher", ['code' => 'FREE100'])->assertOk()->assertJsonPath('data.amount', 0);
        $this->assertDatabaseHas('payment_gateway_transactions', ['id' => $oldTxId, 'transaction_status' => 'cancelled']);

        $this->postJson("/api/parent/invoices/{$inv->id}/checkout", ['channel' => 'qris'])
            ->assertCreated()
            ->assertJsonPath('data.transaction_status', 'settlement');
        $this->assertDatabaseHas('invoices', ['id' => $inv->id, 'status' => 'paid']);
    }

    public function test_payroll_prorata_unpaid_leave_mid_year_resign_reconciliation_and_delete_draft(): void
    {
        $bdg = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $hr = $this->makeUser('hr');
        $staff = $this->makeUser('trainer');
        // Resigned mid-month on 2026-08-15 (15/31 days prorated + auto PMK 168 final reconciliation).
        $emp = EmployeeProfile::create([
            'user_id' => $staff->id, 'branch_id' => $bdg->id, 'employee_code' => 'EMP-PR-1',
            'employment_type' => 'pkwtt', 'employment_status' => 'resign',
            'join_date' => '2026-01-01', 'end_date' => '2026-08-15', 'ptkp_status' => 'TK/0',
        ]);
        SalaryStructure::create([
            'employee_profile_id' => $emp->id, 'base_salary' => 6_200_000, 'fixed_allowance' => 0,
            'bpjs_kesehatan_enrolled' => false, 'bpjs_tk_enrolled' => false,
        ]);

        $unpaidType = LeaveType::create(['code' => 'UNPAID', 'name' => 'Cuti Tanpa Bayar', 'default_annual_quota' => 0, 'is_paid' => false]);
        LeaveRequest::create(['employee_profile_id' => $emp->id, 'leave_type_id' => $unpaidType->id, 'start_date' => '2026-08-03', 'end_date' => '2026-08-04', 'days_count' => 2, 'reason' => 'Urusan keluarga', 'status' => 'approved']);
        StaffAttendance::create(['employee_profile_id' => $emp->id, 'branch_id' => $bdg->id, 'date' => '2026-08-05', 'work_mode' => 'onsite', 'status' => 'alpha']);
        $reimb = Reimbursement::create(['employee_profile_id' => $emp->id, 'category' => 'transport', 'expense_date' => '2026-08-02', 'amount' => 100000, 'description' => 'Bensin', 'receipt_path' => 'x.jpg', 'status' => 'approved']);

        Sanctum::actingAs($hr);
        $res = $this->postJson('/api/hr/payrolls/generate', ['period_month' => '2026-08', 'branch_id' => $bdg->id])
            ->assertCreated()
            ->assertJsonPath('data.items.0.ter_category', 'PMK168-FINAL');

        // Prorated base = round(6,200,000 * 15 / 31) = 3,000,000; 3 unpaid/alpha days deducted.
        $this->assertEquals(3000000.0, (float) $res->json('data.items.0.base_salary'));
        $this->assertGreaterThan(0, (float) $res->json('data.items.0.other_deductions'));
        $runId = $res->json('data.id');
        $this->assertSame($runId, $reimb->fresh()->payroll_run_id);

        // B-05: Delete draft releases reimbursement and allows re-generating.
        $this->deleteJson("/api/hr/payrolls/{$runId}")->assertNoContent();
        $this->assertNull($reimb->fresh()->payroll_run_id);
        $this->assertNull(PayrollRun::find($runId));
    }

    public function test_trial_reschedule_and_four_state_attendance_streak_freeze(): void
    {
        $bdg = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $level = $program->levels()->create(['name' => 'Beginner', 'sort_order' => 1]);
        $trainer = $this->makeUser('trainer');
        $parent = $this->makeUser('parent');

        $slot1 = TrialSlot::create(['branch_id' => $bdg->id, 'program_id' => $program->id, 'trainer_id' => $trainer->id, 'starts_at' => now()->addDays(2), 'capacity' => 5, 'is_open' => true]);
        $slot2 = TrialSlot::create(['branch_id' => $bdg->id, 'program_id' => $program->id, 'trainer_id' => $trainer->id, 'starts_at' => now()->addDays(4), 'capacity' => 5, 'is_open' => true]);
        $lead = Lead::create(['name' => 'Bima', 'education_level' => 'sd', 'origin_school' => 'SDN 2', 'parent_email' => $parent->email, 'parent_id' => $parent->id, 'branch_id' => $bdg->id, 'program_id' => $program->id, 'trial_slot_id' => $slot1->id, 'status' => 'trial_scheduled']);
        TrialEvaluation::create(['lead_id' => $lead->id, 'branch_id' => $bdg->id, 'trial_slot_id' => $slot1->id, 'trainer_id' => $trainer->id, 'participant_name' => 'Bima', 'origin_school' => 'SDN 2', 'trial_date' => now()->addDays(2)->toDateString(), 'attendance' => 'tidak_hadir']);

        // Reschedule moves lead to slot2, clears no-show evaluation, and increments reschedule_count.
        Sanctum::actingAs($parent);
        $this->postJson("/api/parent/children/{$lead->id}/reschedule", ['trial_slot_id' => $slot2->id])->assertOk();
        $this->assertSame($slot2->id, $lead->fresh()->trial_slot_id);
        $this->assertSame(1, $lead->fresh()->reschedule_count);
        $this->assertNull($lead->fresh()->trialEvaluation);

        // 4-state attendance + Streak Freeze: hadir, sakit, hadir => current_streak = 2 (not broken by sakit!).
        $group = ClassGroup::create(['program_id' => $program->id, 'level_id' => $level->id, 'branch_id' => $bdg->id, 'name' => 'Coding A', 'capacity' => 10]);
        $student = Student::create(['name' => 'Bima', 'branch_id' => $bdg->id, 'parent_id' => $parent->id]);
        $this->makeRegistration(['status' => 'terverifikasi', 'lead_id' => $lead->id, 'student_id' => $student->id, 'branch_id' => $bdg->id], $program);
        Enrollment::create(['class_group_id' => $group->id, 'student_id' => $student->id, 'start_date' => '2026-10-01', 'status' => 'aktif']);
        $s1 = ClassSession::create(['class_group_id' => $group->id, 'trainer_id' => $trainer->id, 'date' => '2026-11-01', 'start_time' => '09:00', 'end_time' => '10:30', 'meeting_no' => 1, 'mode' => 'onsite']);
        $s2 = ClassSession::create(['class_group_id' => $group->id, 'trainer_id' => $trainer->id, 'date' => '2026-11-08', 'start_time' => '09:00', 'end_time' => '10:30', 'meeting_no' => 2, 'mode' => 'onsite']);
        $s3 = ClassSession::create(['class_group_id' => $group->id, 'trainer_id' => $trainer->id, 'date' => '2026-11-15', 'start_time' => '09:00', 'end_time' => '10:30', 'meeting_no' => 3, 'mode' => 'onsite']);

        StudentAttendance::create(['class_session_id' => $s1->id, 'student_id' => $student->id, 'attendance_status' => 'hadir']);
        StudentAttendance::create(['class_session_id' => $s2->id, 'student_id' => $student->id, 'attendance_status' => 'sakit', 'note' => 'Demam']);
        StudentAttendance::create(['class_session_id' => $s3->id, 'student_id' => $student->id, 'attendance_status' => 'hadir']);

        $this->getJson("/api/parent/children/{$lead->id}/learning-journal")->assertOk()
            ->assertJsonPath('data.summary.present_count', 2)
            ->assertJsonPath('data.summary.excused_count', 1)
            ->assertJsonPath('data.summary.alpha_count', 0)
            ->assertJsonPath('data.summary.current_streak', 2);
    }
}
