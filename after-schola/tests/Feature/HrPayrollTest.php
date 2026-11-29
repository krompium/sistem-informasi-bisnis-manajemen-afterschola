<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\EmployeeProfile;
use App\Models\OvertimeRequest;
use App\Models\Program;
use App\Models\StaffAttendance;
use App\Models\TrainerAssignment;
use App\Models\TrainerAttendance;
use App\Support\PayrollCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesBranchFixtures;
use Tests\TestCase;

/** HR Slice 3: PPh 21 TER PP 58/2023, BPJS 2026 caps, trainer honor, reimbursements, PDF payslip, Excel & isolation. */
class HrPayrollTest extends TestCase
{
    use MakesBranchFixtures, RefreshDatabase;

    private Branch $bdg;

    private Branch $jkt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->bdg = $this->makeBranch('Cabang Bandung', 'BDG');
        $this->jkt = $this->makeBranch('Cabang Jakarta', 'JKT');
    }

    public function test_payroll_calculator_matches_pp_58_2023_ter_bpjs_2026_caps_and_mitra_pasal_17(): void
    {
        // Case 1: Official PP 58/2023 example — K/0 (TER A), Rp10.000.000 gross, no BPJS => 2% = Rp200.000.
        $terA = PayrollCalculator::calculate([
            'employment_type' => 'pkwtt', 'ptkp_status' => 'K/0', 'base_salary' => 10_000_000,
            'bpjs_kesehatan_enrolled' => false, 'bpjs_tk_enrolled' => false,
        ]);
        $this->assertSame('TER A', $terA['ter_category']);
        $this->assertSame(2.0, $terA['ter_rate_percent']);
        $this->assertSame(200000.0, $terA['pph21_amount']);
        $this->assertSame(9800000.0, $terA['net_salary']);

        // Case 2: High earner Rp15.000.000 with BPJS 2026 caps (Kesehatan Rp12jt, JP Rp11.086.300).
        $high = PayrollCalculator::calculate([
            'employment_type' => 'pkwt', 'ptkp_status' => 'TK/0', 'base_salary' => 15_000_000,
            'reimbursement_total' => 250_000, 'bpjs_kesehatan_enrolled' => true, 'bpjs_tk_enrolled' => true,
        ]);
        $this->assertSame(120000.0, $high['bpjs_kesehatan_employee']); // 1% x 12jt
        $this->assertSame(480000.0, $high['bpjs_kesehatan_company']);  // 4% x 12jt
        $this->assertSame(300000.0, $high['bpjs_jht_employee']);       // 2% x 15jt
        $this->assertSame(110863.0, $high['bpjs_jp_employee']);        // 1% x 11.086.300
        $this->assertSame(221726.0, $high['bpjs_jp_company']);         // 2% x 11.086.300
        // Taxable gross excludes non-taxable reimbursement (15.000.000 + 480.000 + 36.000 + 45.000 = 15.561.000).
        $this->assertSame(15561000.0, $high['taxable_gross']);
        $this->assertSame(7.0, $high['ter_rate_percent']);

        // Case 3: Mitra Trainer (Bukan Pegawai) — Rp2.000.000 honor => DPP 50% (1jt) x 5% = Rp50.000.
        $mitra = PayrollCalculator::calculate([
            'employment_type' => 'mitra_trainer', 'ptkp_status' => 'TK/0', 'teaching_honor' => 2_000_000,
        ]);
        $this->assertSame('BUKAN PEGAWAI', $mitra['ter_category']);
        $this->assertSame(0.0, $mitra['bpjs_kesehatan_employee']);
        $this->assertSame(50000.0, $mitra['pph21_amount']);
        $this->assertSame(1950000.0, $mitra['net_salary']);
    }

    public function test_full_payroll_run_aggregates_attendance_overtime_trainer_sessions_reimbursements_and_exports(): void
    {
        Storage::fake('local');
        $hr = $this->makeStaff('hr', 'all');
        $trainer = $this->makeStaff('trainer', 'assigned', [$this->bdg->id]);

        $emp = EmployeeProfile::create([
            'user_id' => $trainer->id, 'branch_id' => $this->bdg->id,
            'employee_code' => 'EMP-BDG-10', 'employment_type' => 'pkwt', 'employment_status' => 'aktif',
            'join_date' => '2026-01-01', 'ptkp_status' => 'K/1', 'bank_name' => 'BCA', 'bank_account_number' => '11223344',
        ]);

        // Configure salary structure + teaching session rates.
        Sanctum::actingAs($hr);
        $this->putJson("/api/hr/employees/{$emp->id}/salary-structure", [
            'base_salary' => 6_000_000, 'fixed_allowance' => 1_000_000, 'transport_allowance' => 500_000,
            'session_rate_utama' => 150_000, 'session_rate_pengganti' => 200_000, 'overtime_hourly_rate' => 50_000,
            'bpjs_kesehatan_enrolled' => true, 'bpjs_tk_enrolled' => true,
        ])->assertOk();

        // Record staff attendance (1 present), approved overtime (120 mins = Rp100.000), and 2 teaching sessions (1 utama + 1 pengganti = Rp350.000).
        StaffAttendance::create([
            'employee_profile_id' => $emp->id, 'branch_id' => $this->bdg->id, 'date' => '2026-11-10',
            'work_mode' => 'onsite', 'clock_in_at' => now(), 'status' => 'hadir',
        ]);
        OvertimeRequest::create([
            'employee_profile_id' => $emp->id, 'date' => '2026-11-12', 'start_time' => '17:00', 'end_time' => '19:00',
            'duration_minutes' => 120, 'reason' => 'Setup lab', 'status' => 'approved',
        ]);

        $program = Program::create(['name' => 'Coding Kids', 'jenjang' => 'SD', 'tipe' => 'offline', 'price' => 500000, 'is_active' => true]);
        $level = $program->levels()->create(['name' => 'Dasar', 'sort_order' => 1]);
        $groupA = ClassGroup::create(['program_id' => $program->id, 'level_id' => $level->id, 'branch_id' => $this->bdg->id, 'name' => 'Coding A', 'capacity' => 8]);
        $groupB = ClassGroup::create(['program_id' => $program->id, 'level_id' => $level->id, 'branch_id' => $this->bdg->id, 'name' => 'Coding B', 'capacity' => 8]);
        TrainerAssignment::create(['class_group_id' => $groupA->id, 'trainer_id' => $trainer->id, 'role' => 'utama']);

        $s1 = ClassSession::create(['class_group_id' => $groupA->id, 'trainer_id' => $trainer->id, 'date' => '2026-11-05', 'start_time' => '15:00', 'end_time' => '16:30', 'meeting_no' => 1, 'mode' => 'onsite']);
        $s2 = ClassSession::create(['class_group_id' => $groupB->id, 'trainer_id' => $trainer->id, 'date' => '2026-11-06', 'start_time' => '15:00', 'end_time' => '16:30', 'meeting_no' => 1, 'mode' => 'onsite']);
        TrainerAttendance::create(['class_session_id' => $s1->id, 'trainer_id' => $trainer->id, 'status' => 'hadir', 'check_in_at' => now()]);
        TrainerAttendance::create(['class_session_id' => $s2->id, 'trainer_id' => $trainer->id, 'status' => 'terlambat', 'check_in_at' => now()]);

        // Trainer submits a reimbursement via ESS, HR approves it.
        Sanctum::actingAs($trainer);
        $reimbId = $this->post('/api/ess/reimbursements', [
            'category' => 'transport', 'expense_date' => '2026-11-15', 'amount' => 125_000,
            'description' => 'Transport roadshow sekolah', 'receipt' => UploadedFile::fake()->image('struk.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        Sanctum::actingAs($hr);
        $this->postJson("/api/hr/reimbursements/{$reimbId}/approve")->assertOk()->assertJsonPath('data.status', 'approved');

        // Generate payroll run for 2026-11 (Bandung).
        $runRes = $this->postJson('/api/hr/payrolls/generate', ['period_month' => '2026-11', 'branch_id' => $this->bdg->id])
            ->assertCreated()
            ->assertJsonPath('data.total_employees', 1)
            ->assertJsonPath('data.items.0.sessions_utama', 1)
            ->assertJsonPath('data.items.0.sessions_pengganti', 1)
            ->assertJsonPath('data.items.0.teaching_honor', 350000)
            ->assertJsonPath('data.items.0.overtime_pay', 100000)
            ->assertJsonPath('data.items.0.reimbursement_total', 125000);

        $runId = $runRes->json('data.id');
        $itemId = $runRes->json('data.items.0.id');

        // Adjust bonus on draft item -> totals recalculate.
        $this->putJson("/api/hr/payroll-items/{$itemId}", ['bonus_amount' => 500_000, 'other_deductions' => 50_000])
            ->assertOk()
            ->assertJsonPath('data.bonus_amount', 500000);

        // Draft payslip is hidden from ESS (404) until finalized.
        Sanctum::actingAs($trainer);
        $this->get("/api/ess/payslips/{$itemId}/pdf")->assertNotFound();

        // HR finalizes -> reimbursement becomes paid, adjustments locked, PDF & Excel work.
        Sanctum::actingAs($hr);
        $this->postJson("/api/hr/payrolls/{$runId}/finalize")->assertOk()->assertJsonPath('data.status', 'finalized');
        $this->assertDatabaseHas('reimbursements', ['id' => $reimbId, 'status' => 'paid']);
        $this->putJson("/api/hr/payroll-items/{$itemId}", ['bonus_amount' => 0])->assertUnprocessable();

        $this->get("/api/hr/payroll-items/{$itemId}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get("/api/hr/payrolls/{$runId}/export/excel")->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->postJson("/api/hr/payrolls/{$runId}/mark-paid")->assertOk()->assertJsonPath('data.status', 'paid');

        // Trainer downloads own finalized payslip PDF via ESS.
        Sanctum::actingAs($trainer);
        $this->get("/api/ess/payslips/{$itemId}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_branch_isolation_and_ess_payslip_isolation_return_404(): void
    {
        $hrBdg = $this->makeStaff('hr', 'assigned', [$this->bdg->id]);
        $hrJkt = $this->makeStaff('hr', 'assigned', [$this->jkt->id]);
        $trainerJkt = $this->makeStaff('trainer', 'assigned', [$this->jkt->id]);
        $trainerBdg = $this->makeStaff('trainer', 'assigned', [$this->bdg->id]);

        EmployeeProfile::create([
            'user_id' => $trainerJkt->id, 'branch_id' => $this->jkt->id, 'employee_code' => 'EMP-JKT-1',
            'employment_type' => 'pkwtt', 'employment_status' => 'aktif', 'join_date' => '2026-01-01', 'ptkp_status' => 'TK/0',
        ]);
        EmployeeProfile::create([
            'user_id' => $trainerBdg->id, 'branch_id' => $this->bdg->id, 'employee_code' => 'EMP-BDG-2',
            'employment_type' => 'pkwtt', 'employment_status' => 'aktif', 'join_date' => '2026-01-01', 'ptkp_status' => 'TK/0',
        ]);

        Sanctum::actingAs($hrJkt);
        $runRes = $this->postJson('/api/hr/payrolls/generate', ['period_month' => '2026-11', 'branch_id' => $this->jkt->id])->assertCreated();
        $runId = $runRes->json('data.id');
        $itemId = $runRes->json('data.items.0.id');
        $this->postJson("/api/hr/payrolls/{$runId}/finalize")->assertOk();

        // Bandung HR cannot view, finalize, or export Jakarta payroll (404).
        Sanctum::actingAs($hrBdg);
        $this->getJson('/api/hr/payrolls')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/hr/payrolls/{$runId}")->assertNotFound();
        $this->get("/api/hr/payrolls/{$runId}/export/excel")->assertNotFound();

        // Bandung trainer cannot download Jakarta trainer payslip via ESS (404).
        Sanctum::actingAs($trainerBdg);
        $this->get("/api/ess/payslips/{$itemId}/pdf")->assertNotFound();

        // Unauthorized role receives 403.
        Sanctum::actingAs($this->makeStaff('parent'));
        $this->getJson('/api/hr/payrolls')->assertForbidden();
    }
}
