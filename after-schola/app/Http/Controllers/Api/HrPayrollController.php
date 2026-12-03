<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PayrollItemResource;
use App\Http\Resources\PayrollRunResource;
use App\Http\Resources\SalaryStructureResource;
use App\Models\Branch;
use App\Models\EmployeeProfile;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\Reimbursement;
use App\Models\SalaryStructure;
use App\Models\StaffAttendance;
use App\Models\TrainerAssignment;
use App\Models\TrainerAttendance;
use App\Support\AuditLogger;
use App\Support\BrandStudio;
use App\Support\OperationalPolicy;
use App\Support\PayrollCalculator;
use App\Support\TrainerHonorCalculator;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/** HR Payroll Engine (Patch 11 + 16 + 19 + 22: OperationalPolicy, TrainerHonorCalculator & Dynamic Payslip PDF). */
class HrPayrollController extends Controller
{
    public function salaryStructures(Request $request)
    {
        $employees = EmployeeProfile::visibleTo($request->user())
            ->whereIn('employment_status', ['aktif', 'probation', 'cuti_panjang'])
            ->with(['user:id,name', 'branch:id,name', 'department:id,name', 'activeContract', 'salaryStructure'])
            ->orderBy('employee_code')
            ->get();

        $rows = $employees->map(function (EmployeeProfile $emp) {
            $s = $emp->salaryStructure;
            $isMitra = $emp->employment_type === 'mitra_trainer';

            return [
                'employee_profile_id' => $emp->id,
                'employee_code' => $emp->employee_code,
                'employee_name' => $emp->user?->name,
                'branch' => $emp->branch?->name,
                'department' => $emp->department?->name,
                'employment_type' => $emp->employment_type,
                'ptkp_status' => $emp->ptkp_status,
                'has_structure' => (bool) $s,
                'base_salary' => $s ? (float) $s->base_salary : (float) ($emp->activeContract?->base_salary ?? 0),
                'fixed_allowance' => $s ? (float) $s->fixed_allowance : 0.0,
                'transport_allowance' => $s ? (float) $s->transport_allowance : 0.0,
                'meal_allowance' => $s ? (float) $s->meal_allowance : 0.0,
                'session_rate_utama' => $s ? (float) $s->session_rate_utama : 0.0,
                'session_rate_asisten' => $s ? (float) $s->session_rate_asisten : 0.0,
                'session_rate_pengganti' => $s ? (float) $s->session_rate_pengganti : 0.0,
                'overtime_hourly_rate' => $s?->overtime_hourly_rate,
                'bpjs_kesehatan_enrolled' => $s ? (bool) $s->bpjs_kesehatan_enrolled : ! $isMitra,
                'bpjs_tk_enrolled' => $s ? (bool) $s->bpjs_tk_enrolled : ! $isMitra,
                'jkk_rate_percent' => $s ? (float) $s->jkk_rate_percent : 0.24,
                'effective_date' => $s?->effective_date?->toDateString(),
            ];
        });

        return response()->json(['data' => $rows]);
    }

    public function upsertSalaryStructure(Request $request, EmployeeProfile $employee)
    {
        if (! $request->user()->handlesBranch($employee->branch_id)) {
            abort(404);
        }

        $data = $request->validate([
            'base_salary' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'fixed_allowance' => ['sometimes', 'numeric', 'min:0', 'max:9999999999'],
            'transport_allowance' => ['sometimes', 'numeric', 'min:0', 'max:9999999999'],
            'meal_allowance' => ['sometimes', 'numeric', 'min:0', 'max:9999999999'],
            'session_rate_utama' => ['sometimes', 'numeric', 'min:0', 'max:99999999'],
            'session_rate_asisten' => ['sometimes', 'numeric', 'min:0', 'max:99999999'],
            'session_rate_pengganti' => ['sometimes', 'numeric', 'min:0', 'max:99999999'],
            'overtime_hourly_rate' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'bpjs_kesehatan_enrolled' => ['sometimes', 'boolean'],
            'bpjs_tk_enrolled' => ['sometimes', 'boolean'],
            'jkk_rate_percent' => ['sometimes', 'numeric', 'min:0', 'max:5'],
            'effective_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $structure = SalaryStructure::updateOrCreate(
            ['employee_profile_id' => $employee->id],
            [
                'base_salary' => $data['base_salary'],
                'fixed_allowance' => $data['fixed_allowance'] ?? 0,
                'transport_allowance' => $data['transport_allowance'] ?? 0,
                'meal_allowance' => $data['meal_allowance'] ?? 0,
                'session_rate_utama' => $data['session_rate_utama'] ?? 0,
                'session_rate_asisten' => $data['session_rate_asisten'] ?? 0,
                'session_rate_pengganti' => $data['session_rate_pengganti'] ?? 0,
                'overtime_hourly_rate' => $data['overtime_hourly_rate'] ?? null,
                'bpjs_kesehatan_enrolled' => $data['bpjs_kesehatan_enrolled'] ?? ($employee->employment_type !== 'mitra_trainer'),
                'bpjs_tk_enrolled' => $data['bpjs_tk_enrolled'] ?? ($employee->employment_type !== 'mitra_trainer'),
                'jkk_rate_percent' => $data['jkk_rate_percent'] ?? 0.24,
                'effective_date' => $data['effective_date'] ?? now(config('app.display_timezone'))->toDateString(),
            ]
        );

        AuditLogger::record($request, 'salary_structure.updated', 'EmployeeProfile', $employee->id, "Memperbarui struktur gaji {$employee->employee_code} (pokok Rp ".number_format((float) $structure->base_salary, 0, ',', '.').')', $employee->branch_id);

        return (new SalaryStructureResource($structure->load(['employeeProfile.user:id,name', 'employeeProfile.branch:id,name', 'employeeProfile.department:id,name'])))->response()->setStatusCode(200);
    }

    public function index(Request $request)
    {
        $query = PayrollRun::visibleTo($request->user())
            ->with(['branch:id,code,name', 'generator:id,name', 'finalizer:id,name'])
            ->orderByDesc('period_month')
            ->latest('id');

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->integer('branch_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        return PayrollRunResource::collection($query->paginate(min($request->integer('per_page', 20), 100)));
    }

    public function show(Request $request, PayrollRun $payrollRun)
    {
        $this->ensureRunAccess($request->user(), $payrollRun);

        return new PayrollRunResource($payrollRun->load(['branch:id,code,name', 'generator:id,name', 'finalizer:id,name', 'items.branch:id,name']));
    }

    public function destroy(Request $request, PayrollRun $payrollRun)
    {
        $this->ensureRunAccess($request->user(), $payrollRun);
        if ($payrollRun->status !== 'draft') {
            throw ValidationException::withMessages(['status' => ['Hanya payroll berstatus draft yang dapat dihapus.']]);
        }

        $id = $payrollRun->id;
        $period = $payrollRun->period_month;
        $type = $payrollRun->run_type;
        $branchId = $payrollRun->branch_id;

        DB::transaction(function () use ($payrollRun) {
            Reimbursement::where('payroll_run_id', $payrollRun->id)->update(['payroll_run_id' => null]);
            $payrollRun->delete();
        });

        AuditLogger::record($request, 'payroll.draft_deleted', 'PayrollRun', $id, "Menghapus draft payroll {$period} ({$type})", $branchId);

        return response()->noContent();
    }

    public function generate(Request $request)
    {
        $actor = $request->user();
        $rawBranch = $request->input('branch_id');
        if (is_numeric($rawBranch) && Branch::whereKey((int) $rawBranch)->exists() && ! $actor->handlesBranch((int) $rawBranch)) {
            abort(404);
        }

        $data = $request->validate([
            'period_month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'run_type' => ['sometimes', Rule::in(PayrollRun::RUN_TYPES)],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'period_month.regex' => 'Format periode harus YYYY-MM (mis. 2026-11).',
        ]);

        $runType = $data['run_type'] ?? 'regular';
        $branchId = $data['branch_id'] ?? null;
        if ($branchId === null && ! $actor->hasAllBranches()) {
            $branches = $actor->accessibleBranchIds();
            if (count($branches) === 1) {
                $branchId = $branches[0];
            } else {
                throw ValidationException::withMessages(['branch_id' => ['Pilih cabang untuk membuat periode payroll.']]);
            }
        }

        $exists = PayrollRun::where('period_month', $data['period_month'])
            ->where('run_type', $runType)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId), fn ($q) => $q->whereNull('branch_id'))
            ->exists();
        if ($exists) {
            throw ValidationException::withMessages(['period_month' => ['Payroll untuk periode, tipe, dan cakupan cabang ini sudah dibuat.']]);
        }

        $periodStart = Carbon::createFromFormat('Y-m', $data['period_month'])->startOfMonth()->toDateString();
        $periodEnd = Carbon::createFromFormat('Y-m', $data['period_month'])->endOfMonth()->toDateString();
        $yearPrefix = substr($data['period_month'], 0, 4).'-';

        $employees = EmployeeProfile::visibleTo($actor)
            ->whereDate('join_date', '<=', $periodEnd)
            ->where(function ($q) use ($periodStart, $periodEnd) {
                $q->whereIn('employment_status', ['aktif', 'probation', 'cuti_panjang'])
                    ->orWhere(fn ($sub) => $sub->whereNotNull('end_date')->whereDate('end_date', '>=', $periodStart)->whereDate('end_date', '<=', $periodEnd));
            })
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->with(['user:id,name', 'branch:id,name', 'activeContract', 'salaryStructure'])
            ->orderBy('employee_code')
            ->get();

        if ($employees->isEmpty()) {
            throw ValidationException::withMessages(['employees' => ['Tidak ada karyawan aktif pada cakupan cabang ini.']]);
        }

        // MF-55: Prevent Double Payroll across Global (branch_id=null) and Branch-scoped runs for same period & run_type.
        $alreadyPaidEmpIds = PayrollItem::whereIn('employee_profile_id', $employees->pluck('id')->all())
            ->whereHas('payrollRun', fn ($q) => $q->where('period_month', $data['period_month'])->where('run_type', $runType))
            ->pluck('employee_profile_id')
            ->unique()
            ->all();

        if ($alreadyPaidEmpIds !== []) {
            $employees = $employees->reject(fn (EmployeeProfile $e) => in_array($e->id, $alreadyPaidEmpIds, true))->values();
            if ($employees->isEmpty()) {
                throw ValidationException::withMessages([
                    'period_month' => ["Seluruh karyawan pada cakupan ini sudah masuk ke payroll run lain untuk periode {$data['period_month']} ({$runType})."],
                ]);
            }
        }

        $run = DB::transaction(function () use ($actor, $branchId, $data, $runType, $periodStart, $periodEnd, $yearPrefix, $employees) {
            $run = PayrollRun::create([
                'branch_id' => $branchId,
                'period_month' => $data['period_month'],
                'run_type' => $runType,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'status' => 'draft',
                'generated_by' => $actor->id,
                'notes' => $data['notes'] ?? null,
            ]);

            $empIds = $employees->pluck('id')->all();
            $userIds = $employees->pluck('user_id')->all();
            $isThr = $runType === 'thr';

            $staffAttByEmp = $isThr ? collect() : StaffAttendance::whereIn('employee_profile_id', $empIds)
                ->whereDate('date', '>=', $periodStart)->whereDate('date', '<=', $periodEnd)->get()->groupBy('employee_profile_id');
            $overtimeByEmp = $isThr ? collect() : OvertimeRequest::whereIn('employee_profile_id', $empIds)
                ->where('status', 'approved')->whereDate('date', '>=', $periodStart)->whereDate('date', '<=', $periodEnd)->get()->groupBy('employee_profile_id');
            $unpaidLeavesByEmp = $isThr ? collect() : LeaveRequest::whereIn('employee_profile_id', $empIds)
                ->where('status', 'approved')
                ->whereHas('leaveType', fn ($lt) => $lt->where('is_paid', false))
                ->whereDate('start_date', '<=', $periodEnd)->whereDate('end_date', '>=', $periodStart)
                ->get()->groupBy('employee_profile_id');
            $reimbByEmp = $isThr ? collect() : Reimbursement::whereIn('employee_profile_id', $empIds)
                ->where('status', 'approved')->whereNull('payroll_run_id')->whereDate('expense_date', '<=', $periodEnd)->get()->groupBy('employee_profile_id');
            $trainerAttByUser = $isThr ? collect() : TrainerAttendance::whereIn('trainer_id', $userIds)
                ->whereIn('status', ['hadir', 'terlambat'])
                ->whereHas('classSession', fn ($q) => $q->whereDate('date', '>=', $periodStart)->whereDate('date', '<=', $periodEnd))
                ->with('classSession:id,class_group_id,date,mode')->get()->groupBy('trainer_id');
            $assignments = $isThr ? collect() : TrainerAssignment::whereIn('trainer_id', $userIds)->get()
                ->keyBy(fn (TrainerAssignment $a) => $a->trainer_id.':'.$a->class_group_id);

            $ytdByEmp = $isThr ? collect() : PayrollItem::whereIn('employee_profile_id', $empIds)
                ->whereHas('payrollRun', fn ($q) => $q->whereIn('status', ['finalized', 'paid'])->where('period_month', 'like', $yearPrefix.'%')->where('period_month', '<=', $data['period_month'])->whereKeyNot($run->id))
                ->with('payrollRun:id,period_month,run_type')->get()->groupBy('employee_profile_id');

            foreach ($employees as $emp) {
                $struct = $emp->salaryStructure;
                $fullBase = $struct ? (float) $struct->base_salary : (float) ($emp->activeContract?->base_salary ?? 0);
                $fullFixed = $struct ? (float) $struct->fixed_allowance : 0.0;
                $variableAllow = $struct ? round((float) $struct->transport_allowance + (float) $struct->meal_allowance, 2) : 0.0;

                if ($isThr) {
                    $thrAmount = PayrollCalculator::calculateThrProrata($fullBase, $fullFixed, $emp->join_date->toDateString(), $periodEnd);
                    $calc = PayrollCalculator::calculate([
                        'employment_type' => $emp->employment_type,
                        'ptkp_status' => $emp->ptkp_status,
                        'base_salary' => 0,
                        'fixed_allowance' => 0,
                        'variable_allowance' => 0,
                        'teaching_honor' => 0,
                        'overtime_pay' => 0,
                        'bonus_amount' => $thrAmount,
                        'reimbursement_total' => 0,
                        'other_deductions' => 0,
                        'bpjs_kesehatan_enrolled' => false,
                        'bpjs_tk_enrolled' => false,
                    ]);
                    PayrollItem::create([
                        'payroll_run_id' => $run->id,
                        'employee_profile_id' => $emp->id,
                        'branch_id' => $emp->branch_id,
                        'employee_code' => $emp->employee_code,
                        'employee_name' => $emp->user?->name ?? $emp->employee_code,
                        'employment_type' => $emp->employment_type,
                        'ptkp_status' => $emp->ptkp_status,
                        'base_salary' => 0,
                        'fixed_allowance' => 0,
                        'variable_allowance' => 0,
                        'teaching_honor' => 0,
                        'overtime_pay' => 0,
                        'bonus_amount' => $thrAmount,
                        'reimbursement_total' => 0,
                        'other_deductions' => 0,
                        'bank_name' => $emp->bank_name,
                        'bank_account_number' => $emp->bank_account_number,
                        'bank_account_holder' => $emp->bank_account_holder,
                        'notes' => 'THR Pro-rata (Permenaker 6/2016)',
                        ...$calc,
                    ]);
                    continue;
                }

                $prorate = PayrollCalculator::prorateFactor($emp->join_date->toDateString(), $emp->end_date?->toDateString(), $periodStart, $periodEnd);
                $baseSalary = $prorate['is_prorated'] ? round($fullBase * $prorate['ratio'], 0) : $fullBase;
                $fixedAllow = $prorate['is_prorated'] ? round($fullFixed * $prorate['ratio'], 0) : $fullFixed;
                $noteParts = [];
                if ($prorate['is_prorated']) {
                    $noteParts[] = "Gaji prorata ({$prorate['active_days']}/{$prorate['total_days']} hari)";
                }

                $attRows = $staffAttByEmp->get($emp->id, collect());
                $presentDays = $attRows->whereIn('status', ['hadir', 'terlambat'])->count();
                $lateDays = $attRows->where('status', 'terlambat')->count();
                $alphaDays = $attRows->where('status', 'alpha')->count();

                $unpaidDays = 0.0;
                foreach ($unpaidLeavesByEmp->get($emp->id, collect()) as $ul) {
                    $s = $ul->start_date->copy()->max(Carbon::parse($periodStart));
                    $e = $ul->end_date->copy()->min(Carbon::parse($periodEnd));
                    if ($e->gte($s)) {
                        $unpaidDays += (float) ($s->diffInDays($e) + 1);
                    }
                }
                $deductDays = $unpaidDays + $alphaDays;
                $otherDeductions = 0.0;
                if ($deductDays > 0 && $emp->employment_type !== 'mitra_trainer' && ($fullBase + $fullFixed) > 0) {
                    $dailyWage = ($fullBase + $fullFixed) / (float) OperationalPolicy::unpaidLeaveWorkdaysDivisor();
                    $otherDeductions = min($baseSalary + $fixedAllow, round($dailyWage * $deductDays, 0));
                    $noteParts[] = "Potongan ketidakhadiran/unpaid leave ({$deductDays} hari)";
                }

                $otMinutes = (int) $overtimeByEmp->get($emp->id, collect())->sum('duration_minutes');
                $hourlyRate = ($struct && $struct->overtime_hourly_rate !== null)
                    ? (float) $struct->overtime_hourly_rate
                    : round((($fullBase + $fullFixed) / (float) OperationalPolicy::overtimeDivisorHours()) * OperationalPolicy::overtimeMultiplier(), 0);
                $otPay = $otMinutes > 0 ? round(($otMinutes / 60.0) * $hourlyRate, 0) : 0.0;

                $honorData = TrainerHonorCalculator::calculate($emp->user_id, $struct, $trainerAttByUser->get($emp->user_id, collect()), $assignments);
                $sUtama = $honorData['sessions_utama'];
                $sAsisten = $honorData['sessions_asisten'];
                $sPengganti = $honorData['sessions_pengganti'];
                $teachingHonor = $honorData['teaching_honor'];

                $reimbRows = $reimbByEmp->get($emp->id, collect());
                $reimbTotal = round((float) $reimbRows->sum('amount'), 2);
                if ($reimbRows->isNotEmpty()) {
                    Reimbursement::whereIn('id', $reimbRows->pluck('id')->all())->update(['payroll_run_id' => $run->id]);
                }

                $calc = PayrollCalculator::calculate([
                    'employment_type' => $emp->employment_type,
                    'ptkp_status' => $emp->ptkp_status,
                    'base_salary' => $baseSalary,
                    'fixed_allowance' => $fixedAllow,
                    'variable_allowance' => $variableAllow,
                    'teaching_honor' => $teachingHonor,
                    'overtime_pay' => $otPay,
                    'bonus_amount' => 0,
                    'reimbursement_total' => $reimbTotal,
                    'other_deductions' => $otherDeductions,
                    'bpjs_kesehatan_enrolled' => $struct ? (bool) $struct->bpjs_kesehatan_enrolled : ($emp->employment_type !== 'mitra_trainer'),
                    'bpjs_tk_enrolled' => $struct ? (bool) $struct->bpjs_tk_enrolled : ($emp->employment_type !== 'mitra_trainer'),
                    'jkk_rate_percent' => $struct ? (float) $struct->jkk_rate_percent : 0.24,
                ]);

                $isMidYearFinal = $emp->end_date !== null
                    && $emp->end_date->toDateString() >= $periodStart
                    && $emp->end_date->toDateString() <= $periodEnd;

                if (($runType === 'december_reconciliation' || $isMidYearFinal) && $emp->employment_type !== 'mitra_trainer') {
                    $prevItems = $ytdByEmp->get($emp->id, collect());
                    $annualTaxable = (float) $prevItems->sum('taxable_gross') + (float) $calc['taxable_gross'];
                    $annualJhtJp = (float) $prevItems->sum('bpjs_jht_employee') + (float) $prevItems->sum('bpjs_jp_employee') + (float) $calc['bpjs_jht_employee'] + (float) $calc['bpjs_jp_employee'];
                    $ytdTaxPaid = (float) $prevItems->sum('pph21_amount');
                    $prevMonths = $prevItems
                        ->filter(fn (PayrollItem $pi) => ($pi->payrollRun?->run_type ?? 'regular') !== 'thr')
                        ->map(fn (PayrollItem $pi) => $pi->payrollRun?->period_month)
                        ->filter()
                        ->push($data['period_month'])
                        ->unique()
                        ->count();
                    $monthsWorked = min(12, max(1, $prevMonths));
                    $reconciled = PayrollCalculator::calculateDecemberReconciliation($annualTaxable, $annualJhtJp, $ytdTaxPaid, $emp->ptkp_status, $monthsWorked);
                    $calc['ter_category'] = $runType === 'december_reconciliation' ? 'PMK168-DEC' : 'PMK168-FINAL';
                    $calc['pph21_amount'] = $reconciled['december_pph21'];
                    $calc['ter_rate_percent'] = $calc['taxable_gross'] > 0 ? round(($calc['pph21_amount'] / $calc['taxable_gross']) * 100, 2) : 0.0;
                    $calc['total_deductions'] = round($calc['bpjs_kesehatan_employee'] + $calc['bpjs_jht_employee'] + $calc['bpjs_jp_employee'] + $calc['pph21_amount'] + $otherDeductions, 2);
                    $calc['net_salary'] = max(0.0, round($calc['gross_income'] - $calc['total_deductions'], 2));
                    $noteParts[] = ($runType === 'december_reconciliation' ? 'Rekonsiliasi PPh 21 Desember' : 'Rekonsiliasi PPh 21 Masa Berhenti').' (PMK 168/2023 • '.$monthsWorked.' bln • PKP Rp '.number_format($reconciled['pkp'], 0, ',', '.').')';
                }

                PayrollItem::create([
                    'payroll_run_id' => $run->id,
                    'employee_profile_id' => $emp->id,
                    'branch_id' => $emp->branch_id,
                    'employee_code' => $emp->employee_code,
                    'employee_name' => $emp->user?->name ?? $emp->employee_code,
                    'employment_type' => $emp->employment_type,
                    'ptkp_status' => $emp->ptkp_status,
                    'work_days_present' => $presentDays,
                    'late_days' => $lateDays,
                    'sessions_utama' => $sUtama,
                    'sessions_asisten' => $sAsisten,
                    'sessions_pengganti' => $sPengganti,
                    'overtime_minutes' => $otMinutes,
                    'base_salary' => $baseSalary,
                    'fixed_allowance' => $fixedAllow,
                    'variable_allowance' => $variableAllow,
                    'teaching_honor' => $teachingHonor,
                    'overtime_pay' => $otPay,
                    'bonus_amount' => 0,
                    'reimbursement_total' => $reimbTotal,
                    'other_deductions' => $otherDeductions,
                    'bank_name' => $emp->bank_name,
                    'bank_account_number' => $emp->bank_account_number,
                    'bank_account_holder' => $emp->bank_account_holder,
                    'notes' => $noteParts !== [] ? implode(' | ', $noteParts) : null,
                    ...$calc,
                ]);
            }

            $run->recalculateTotals();

            return $run;
        });

        AuditLogger::record($request, 'payroll.generated', 'PayrollRun', $run->id, "Membuat draft payroll {$run->period_month} ({$run->run_type}, {$run->total_employees} karyawan)", $run->branch_id);

        return (new PayrollRunResource($run->fresh()->load(['branch:id,code,name', 'generator:id,name', 'items.branch:id,name'])))
            ->response()->setStatusCode(201);
    }

    public function updateItem(Request $request, PayrollItem $item)
    {
        $run = $item->payrollRun;
        $this->ensureRunAccess($request->user(), $run);
        if ($run->status !== 'draft') {
            throw ValidationException::withMessages(['status' => ['Hanya payroll berstatus draft yang dapat disesuaikan.']]);
        }

        $data = $request->validate([
            'bonus_amount' => ['sometimes', 'numeric', 'min:0', 'max:9999999999'],
            'other_deductions' => ['sometimes', 'numeric', 'min:0', 'max:9999999999'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $bonus = array_key_exists('bonus_amount', $data) ? (float) $data['bonus_amount'] : (float) $item->bonus_amount;
        $otherDed = array_key_exists('other_deductions', $data) ? (float) $data['other_deductions'] : (float) $item->other_deductions;
        $struct = $item->employeeProfile?->salaryStructure;

        $calc = PayrollCalculator::calculate([
            'employment_type' => $item->employment_type,
            'ptkp_status' => $item->ptkp_status,
            'base_salary' => $item->base_salary,
            'fixed_allowance' => $item->fixed_allowance,
            'variable_allowance' => $item->variable_allowance,
            'teaching_honor' => $item->teaching_honor,
            'overtime_pay' => $item->overtime_pay,
            'bonus_amount' => $bonus,
            'reimbursement_total' => $item->reimbursement_total,
            'other_deductions' => $otherDed,
            'bpjs_kesehatan_enrolled' => $run->run_type !== 'thr' && ($struct ? (bool) $struct->bpjs_kesehatan_enrolled : ($item->bpjs_kesehatan_employee > 0 || $item->bpjs_kesehatan_company > 0)),
            'bpjs_tk_enrolled' => $run->run_type !== 'thr' && ($struct ? (bool) $struct->bpjs_tk_enrolled : ($item->bpjs_jht_employee > 0 || $item->bpjs_jht_company > 0)),
            'jkk_rate_percent' => $struct ? (float) $struct->jkk_rate_percent : 0.24,
        ]);

        DB::transaction(function () use ($item, $run, $bonus, $otherDed, $data, $calc) {
            $item->update([
                'bonus_amount' => $bonus,
                'other_deductions' => $otherDed,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $item->notes,
                ...$calc,
            ]);
            $run->recalculateTotals();
        });

        return new PayrollItemResource($item->fresh()->load(['branch:id,name', 'payrollRun:id,period_month,status']));
    }

    public function finalize(Request $request, PayrollRun $payrollRun)
    {
        $this->ensureRunAccess($request->user(), $payrollRun);
        if ($payrollRun->status !== 'draft') {
            throw ValidationException::withMessages(['status' => ['Hanya payroll draft yang dapat difinalisasi.']]);
        }

        DB::transaction(function () use ($payrollRun, $request) {
            $payrollRun->recalculateTotals();
            $payrollRun->update(['status' => 'finalized', 'finalized_by' => $request->user()->id, 'finalized_at' => now()]);
            Reimbursement::where('payroll_run_id', $payrollRun->id)->where('status', 'approved')->update(['status' => 'paid']);
        });

        AuditLogger::record($request, 'payroll.finalized', 'PayrollRun', $payrollRun->id, "Memfinalisasi payroll {$payrollRun->period_month} ({$payrollRun->run_type}) total THP Rp ".number_format((float) $payrollRun->total_net, 0, ',', '.'), $payrollRun->branch_id);

        return new PayrollRunResource($payrollRun->fresh()->load(['branch:id,code,name', 'generator:id,name', 'finalizer:id,name', 'items.branch:id,name']));
    }

    public function markPaid(Request $request, PayrollRun $payrollRun)
    {
        $this->ensureRunAccess($request->user(), $payrollRun);
        if ($payrollRun->status !== 'finalized') {
            throw ValidationException::withMessages(['status' => ['Finalisasi payroll terlebih dahulu sebelum menandai dibayar.']]);
        }

        $payrollRun->update(['status' => 'paid', 'paid_at' => now()]);
        AuditLogger::record($request, 'payroll.paid', 'PayrollRun', $payrollRun->id, "Menandai payroll {$payrollRun->period_month} sudah dibayar", $payrollRun->branch_id);

        return new PayrollRunResource($payrollRun->fresh()->load(['branch:id,code,name', 'generator:id,name', 'finalizer:id,name']));
    }

    public function payslipPdf(Request $request, PayrollItem $item)
    {
        $this->ensureRunAccess($request->user(), $item->payrollRun);
        $item->load(['branch:id,name', 'payrollRun']);
        $pdf = Pdf::loadView('exports.payslip', ['item' => $item, 'run' => $item->payrollRun] + BrandStudio::pdfContext('payslip'));

        return $pdf->download('slip-gaji-'.$item->employee_code.'-'.$item->payrollRun->period_month.'.pdf');
    }

    public function exportExcel(Request $request, PayrollRun $payrollRun)
    {
        $this->ensureRunAccess($request->user(), $payrollRun);
        $items = $payrollRun->items()->with('branch:id,name')->get();

        $tmpPath = tempnam(sys_get_temp_dir(), 'payroll_').'.xlsx';
        $writer = new Writer();
        $writer->openToFile($tmpPath);
        $writer->addRow(Row::fromValues([
            'NIP', 'Nama', 'Cabang', 'Tipe', 'PTKP', 'Kategori Pajak', 'Tarif (%)',
            'Gaji Pokok', 'Tunj. Tetap', 'Tunj. Tidak Tetap', 'Honor Sesi', 'Lembur', 'Bonus/THR', 'Reimbursement',
            'Bruto', 'BPJS Kes (Kary)', 'BPJS JHT (Kary)', 'BPJS JP (Kary)', 'PPh 21', 'Pot. Lain', 'Total Potongan',
            'Take Home Pay', 'BPJS Perusahaan', 'Bank', 'No. Rekening', 'Pemilik Rekening',
        ]));

        foreach ($items as $i) {
            $writer->addRow(Row::fromValues([
                $i->employee_code, $i->employee_name, $i->branch?->name ?? '-', $i->employment_type, $i->ptkp_status,
                $i->ter_category, $i->ter_rate_percent, $i->base_salary, $i->fixed_allowance, $i->variable_allowance,
                $i->teaching_honor, $i->overtime_pay, $i->bonus_amount, $i->reimbursement_total, $i->gross_income,
                $i->bpjs_kesehatan_employee, $i->bpjs_jht_employee, $i->bpjs_jp_employee, $i->pph21_amount,
                $i->other_deductions, $i->total_deductions, $i->net_salary, $i->bpjsCompanyTotal(),
                $i->bank_name ?? '', $i->bank_account_number ?? '', $i->bank_account_holder ?? '',
            ]));
        }
        $writer->close();

        $filename = 'payroll-'.$payrollRun->period_month.'-'.($payrollRun->branch?->code ?? 'ALL').'.xlsx';

        return response()->download($tmpPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function exportBankCsv(Request $request, PayrollRun $payrollRun)
    {
        $this->ensureRunAccess($request->user(), $payrollRun);
        $items = $payrollRun->items()->get();

        $lines = ['NIP,Nama Karyawan,Bank,Nomor Rekening,Nama Pemilik Rekening,Nominal Transfer,Keterangan'];
        foreach ($items as $i) {
            if ($i->net_salary <= 0) {
                continue;
            }
            $remark = ($payrollRun->run_type === 'thr' ? 'THR ' : 'Gaji ').$payrollRun->period_month.' '.$i->employee_code;
            $cols = [
                $i->employee_code,
                $i->employee_name,
                $i->bank_name ?: '-',
                $i->bank_account_number ?: '-',
                $i->bank_account_holder ?: $i->employee_name,
                number_format((float) $i->net_salary, 0, '.', ''),
                $remark,
            ];
            $lines[] = implode(',', array_map(fn ($v) => '"'.str_replace('"', '""', (string) $v).'"', $cols));
        }

        // MF-58: Detect missing bank details before transfer export; strict=1 blocks with 422 listing names.
        $missingBank = $items
            ->filter(fn (PayrollItem $i) => (float) $i->net_salary > 0 && (blank($i->bank_name) || blank($i->bank_account_number)))
            ->pluck('employee_name')
            ->values()
            ->all();

        if ($request->boolean('strict') && $missingBank !== []) {
            throw ValidationException::withMessages([
                'bank_account' => ['Lengkapi data rekening bank terlebih dahulu untuk: '.implode(', ', $missingBank).'.'],
            ]);
        }

        $csv = "\xEF\xBB\xBF".implode("\r\n", $lines)."\r\n";
        $filename = 'transfer-bank-'.$payrollRun->period_month.'-'.($payrollRun->branch?->code ?? 'ALL').'.csv';

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Missing-Bank-Count' => (string) count($missingBank),
        ]);
    }

    private function ensureRunAccess($actor, PayrollRun $run): void
    {
        if ($actor->hasAllBranches()) {
            return;
        }
        if ($run->branch_id === null || ! $actor->handlesBranch($run->branch_id)) {
            abort(404);
        }
    }
}
