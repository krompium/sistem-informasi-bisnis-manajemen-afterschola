<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LeaveBalanceResource;
use App\Http\Resources\LeaveRequestResource;
use App\Http\Resources\LeaveTypeResource;
use App\Http\Resources\OvertimeRequestResource;
use App\Http\Resources\PayrollItemResource;
use App\Http\Resources\PerformanceReviewResource;
use App\Http\Resources\ReimbursementResource;
use App\Http\Resources\StaffAttendanceResource;
use App\Http\Resources\WorkShiftResource;
use App\Models\ClassSession;
use App\Models\EmployeeProfile;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\PayrollItem;
use App\Models\PerformanceReview;
use App\Models\Reimbursement;
use App\Models\SalaryStructure;
use App\Models\StaffAttendance;
use App\Models\TrainerAssignment;
use App\Models\TrainerAttendance;
use App\Support\BrandStudio;
use App\Support\GeoFence;
use App\Support\TrainerHonorCalculator;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Employee Self-Service (ESS): attendance, leave, overtime, reimbursements, KPI reviews, honor summary & dynamic payslip PDF. */
class EssPortalController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $employee = EmployeeProfile::where('user_id', $request->user()->id)
            ->with(['branch', 'department:id,name', 'jobPosition:id,title', 'workShift'])
            ->first();

        if (! $employee) {
            return response()->json([
                'data' => [
                    'has_profile' => false,
                    'message' => 'Profil kepegawaian Anda belum didaftarkan oleh HR.',
                ],
            ]);
        }

        $tz = config('app.display_timezone');
        $today = now($tz)->toDateString();
        $year = (int) now($tz)->format('Y');

        $todayAttendance = StaffAttendance::where('employee_profile_id', $employee->id)
            ->whereDate('date', $today)
            ->with(['branch:id,name', 'workShift:id,name,start_time,end_time'])
            ->first();

        $recentAttendances = StaffAttendance::where('employee_profile_id', $employee->id)
            ->with(['branch:id,name', 'workShift:id,name,start_time,end_time'])
            ->orderByDesc('date')
            ->limit(15)
            ->get();

        $leaveTypes = LeaveType::where('is_active', true)->orderBy('name')->get();
        if ($leaveTypes->isEmpty()) {
            LeaveType::firstOrCreate(['code' => 'ANNUAL'], ['name' => 'Cuti Tahunan', 'default_annual_quota' => 12, 'is_paid' => true, 'requires_attachment' => false, 'is_active' => true]);
            LeaveType::firstOrCreate(['code' => 'SICK'], ['name' => 'Izin Sakit', 'default_annual_quota' => 0, 'is_paid' => true, 'requires_attachment' => true, 'is_active' => true]);
            LeaveType::firstOrCreate(['code' => 'UNPAID'], ['name' => 'Cuti Tanpa Bayar', 'default_annual_quota' => 0, 'is_paid' => false, 'requires_attachment' => false, 'is_active' => true]);
            LeaveType::firstOrCreate(['code' => 'MATERNITY'], ['name' => 'Cuti Melahirkan / Keluarga Inti', 'default_annual_quota' => 90, 'is_paid' => true, 'requires_attachment' => true, 'is_active' => true]);
            $leaveTypes = LeaveType::where('is_active', true)->orderBy('name')->get();
        }
        $existingBalances = LeaveBalance::where('employee_profile_id', $employee->id)
            ->where('year', $year)
            ->with('leaveType')
            ->get()
            ->keyBy('leave_type_id');

        $balances = $leaveTypes->filter(fn (LeaveType $t) => $t->default_annual_quota > 0 || $existingBalances->has($t->id))
            ->map(function (LeaveType $t) use ($existingBalances, $employee, $year) {
                if ($existingBalances->has($t->id)) {
                    return (new LeaveBalanceResource($existingBalances->get($t->id)))->resolve();
                }

                return [
                    'id' => null,
                    'employee_profile_id' => $employee->id,
                    'leave_type_id' => $t->id,
                    'year' => $year,
                    'allocated_days' => (float) $t->default_annual_quota,
                    'used_days' => 0.0,
                    'remaining_days' => (float) $t->default_annual_quota,
                    'leave_type' => ['id' => $t->id, 'code' => $t->code, 'name' => $t->name, 'is_paid' => (bool) $t->is_paid],
                ];
            })->values();

        $leaves = LeaveRequest::where('employee_profile_id', $employee->id)
            ->with(['leaveType', 'reviewer:id,name'])
            ->latest('id')
            ->limit(20)
            ->get();

        $overtimes = OvertimeRequest::where('employee_profile_id', $employee->id)
            ->with('reviewer:id,name')
            ->latest('id')
            ->limit(20)
            ->get();

        $reimbursements = Reimbursement::where('employee_profile_id', $employee->id)
            ->with('reviewer:id,name')
            ->latest('id')
            ->limit(20)
            ->get();

        $payslips = PayrollItem::where('employee_profile_id', $employee->id)
            ->whereHas('payrollRun', fn ($q) => $q->whereIn('status', ['finalized', 'paid']))
            ->with(['payrollRun:id,period_month,status', 'branch:id,name'])
            ->latest('id')
            ->limit(12)
            ->get();

        $reviews = PerformanceReview::where('employee_profile_id', $employee->id)
            ->where('status', 'finalized')
            ->with(['reviewer:id,name', 'scores'])
            ->latest('finalized_at')
            ->limit(8)
            ->get();

        $monthStart = now($tz)->startOfMonth()->toDateString();
        $monthEnd = now($tz)->endOfMonth()->toDateString();
        $tAtt = TrainerAttendance::where('trainer_id', $employee->user_id)
            ->whereIn('status', ['hadir', 'terlambat'])
            ->whereHas('classSession', fn ($q) => $q->whereDate('date', '>=', $monthStart)->whereDate('date', '<=', $monthEnd))
            ->with('classSession:id,class_group_id,date,mode')
            ->get();
        $tAssign = TrainerAssignment::where('trainer_id', $employee->user_id)->get()->keyBy('class_group_id');
        $struct = SalaryStructure::where('employee_profile_id', $employee->id)->first();
        $honorCalc = TrainerHonorCalculator::calculate($employee->user_id, $struct, $tAtt, $tAssign);
        $sUtama = $honorCalc['sessions_utama'];
        $sAsisten = $honorCalc['sessions_asisten'];
        $sPengganti = $honorCalc['sessions_pengganti'];
        $estimatedHonor = round($honorCalc['teaching_honor'], 0);
        $teachingSummary = [
            'month' => now($tz)->format('Y-m'),
            'sessions_utama' => $sUtama,
            'sessions_asisten' => $sAsisten,
            'sessions_pengganti' => $sPengganti,
            'total_sessions' => $sUtama + $sAsisten + $sPengganti,
            'estimated_honor' => $estimatedHonor,
        ];

        return response()->json([
            'data' => [
                'has_profile' => true,
                'employee' => [
                    'id' => $employee->id,
                    'employee_code' => $employee->employee_code,
                    'employment_type' => $employee->employment_type,
                    'employment_status' => $employee->employment_status,
                    'department' => $employee->department?->name,
                    'position' => $employee->jobPosition?->title,
                    'branch' => [
                        'id' => $employee->branch->id,
                        'name' => $employee->branch->name,
                        'latitude' => $employee->branch->latitude,
                        'longitude' => $employee->branch->longitude,
                        'geofence_radius_meters' => $employee->branch->geofence_radius_meters,
                    ],
                    'shift' => $employee->workShift ? (new WorkShiftResource($employee->workShift))->resolve() : null,
                ],
                'today' => $today,
                'today_attendance' => $todayAttendance ? (new StaffAttendanceResource($todayAttendance))->resolve() : null,
                'recent_attendances' => StaffAttendanceResource::collection($recentAttendances)->resolve(),
                'leave_types' => LeaveTypeResource::collection($leaveTypes)->resolve(),
                'leave_balances' => $balances,
                'leave_requests' => LeaveRequestResource::collection($leaves)->resolve(),
                'overtime_requests' => OvertimeRequestResource::collection($overtimes)->resolve(),
                'reimbursements' => ReimbursementResource::collection($reimbursements)->resolve(),
                'payslips' => PayrollItemResource::collection($payslips)->resolve(),
                'performance_reviews' => PerformanceReviewResource::collection($reviews)->resolve(),
                'teaching_summary' => $teachingSummary,
            ],
        ]);
    }

    public function clockIn(Request $request)
    {
        $employee = $this->ownEmployee($request);
        $tz = config('app.display_timezone');
        $now = now($tz);
        $today = $now->toDateString();

        if (StaffAttendance::where('employee_profile_id', $employee->id)->whereDate('date', $today)->exists()) {
            throw ValidationException::withMessages(['clock_in' => ['Anda sudah melakukan clock-in hari ini.']]);
        }

        $data = $request->validate([
            'work_mode' => ['required', Rule::in(StaffAttendance::WORK_MODES)],
            'photo' => ['required', 'file', 'mimes:jpeg,jpg,png', 'max:5120'],
            'latitude' => ['required_if:work_mode,onsite', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['required_if:work_mode,onsite', 'nullable', 'numeric', 'between:-180,180'],
            'note' => ['required_if:work_mode,wfh,dinas_luar', 'nullable', 'string', 'max:500'],
        ], [
            'note.required_if' => 'Keterangan wajib diisi untuk absensi WFH atau Dinas Luar.',
        ]);

        $branch = $employee->branch;
        $distance = null;
        $outside = false;

        if ($branch && $branch->latitude !== null && $branch->longitude !== null && isset($data['latitude'], $data['longitude'])) {
            $distance = GeoFence::distanceMeters(
                (float) $branch->latitude,
                (float) $branch->longitude,
                (float) $data['latitude'],
                (float) $data['longitude']
            );
            $radius = (int) ($branch->geofence_radius_meters ?: 150);
            $outside = $distance > $radius;

            if ($outside && $data['work_mode'] === 'onsite') {
                throw ValidationException::withMessages([
                    'location' => ["Lokasi Anda di luar radius cabang ({$distance} m > batas {$radius} m)."],
                ]);
            }
        }

        $status = 'hadir';
        $lateMinutes = 0;
        if ($shift = $employee->workShift) {
            $shiftStart = Carbon::parse($today.' '.substr((string) $shift->start_time, 0, 5), $tz);
            $deadline = $shiftStart->copy()->addMinutes((int) $shift->late_tolerance_minutes);
            if ($now->gt($deadline)) {
                $status = 'terlambat';
                $lateMinutes = (int) $shiftStart->diffInMinutes($now);
            }
        }

        $photo = $request->file('photo');
        $photoPath = $photo->storeAs('staff-attendances', Str::uuid().'.'.$photo->extension(), 'public');

        $attendance = StaffAttendance::create([
            'employee_profile_id' => $employee->id,
            'branch_id' => $employee->branch_id,
            'work_shift_id' => $employee->work_shift_id,
            'date' => $today,
            'work_mode' => $data['work_mode'],
            'clock_in_at' => now(),
            'status' => $status,
            'late_minutes' => $lateMinutes,
            'clock_in_photo_path' => $photoPath,
            'clock_in_lat' => $data['latitude'] ?? null,
            'clock_in_lng' => $data['longitude'] ?? null,
            'clock_in_distance_meters' => $distance,
            'is_outside_geofence' => $outside,
            'note' => $data['note'] ?? null,
        ]);

        return (new StaffAttendanceResource($attendance->load(['branch:id,name', 'workShift:id,name,start_time,end_time'])))
            ->response()->setStatusCode(201);
    }

    public function clockOut(Request $request)
    {
        $employee = $this->ownEmployee($request);
        $today = now(config('app.display_timezone'))->toDateString();

        $attendance = StaffAttendance::where('employee_profile_id', $employee->id)->whereDate('date', $today)->first();
        if (! $attendance) {
            throw ValidationException::withMessages(['clock_out' => ['Anda belum melakukan clock-in hari ini.']]);
        }
        if ($attendance->clock_out_at) {
            throw ValidationException::withMessages(['clock_out' => ['Anda sudah melakukan clock-out hari ini.']]);
        }

        $data = $request->validate([
            'photo' => ['nullable', 'file', 'mimes:jpeg,jpg,png', 'max:5120'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $photoPath = $attendance->clock_out_photo_path;
        if ($photo = $request->file('photo')) {
            $photoPath = $photo->storeAs('staff-attendances', Str::uuid().'.'.$photo->extension(), 'public');
        }

        $attendance->update([
            'clock_out_at' => now(),
            'clock_out_photo_path' => $photoPath,
            'clock_out_lat' => $data['latitude'] ?? null,
            'clock_out_lng' => $data['longitude'] ?? null,
        ]);

        return new StaffAttendanceResource($attendance->fresh()->load(['branch:id,name', 'workShift:id,name,start_time,end_time']));
    }

    public function storeLeave(Request $request)
    {
        $employee = $this->ownEmployee($request);

        $data = $request->validate([
            'leave_type_id' => ['required', 'integer', Rule::exists('leave_types', 'id')->where('is_active', true)],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpeg,jpg,png', 'max:5120'],
        ]);

        $type = LeaveType::findOrFail($data['leave_type_id']);
        if ($type->requires_attachment && ! $request->hasFile('attachment')) {
            throw ValidationException::withMessages(['attachment' => ['Lampiran (mis. surat dokter) wajib diunggah untuk jenis izin ini.']]);
        }

        $overlap = LeaveRequest::where('employee_profile_id', $employee->id)
            ->whereIn('status', ['pending', 'approved'])
            ->whereDate('start_date', '<=', $data['end_date'])
            ->whereDate('end_date', '>=', $data['start_date'])
            ->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['start_date' => ['Tanggal cuti bertabrakan dengan pengajuan cuti Anda yang lain.']]);
        }

        $start = Carbon::parse($data['start_date']);
        $end = Carbon::parse($data['end_date']);
        // MF-54: Count working days only (exclude Sundays & branch/national holidays).
        $daysCount = (float) $this->calculateWorkingDays($start, $end, $employee->branch_id);
        if ($daysCount <= 0) {
            throw ValidationException::withMessages([
                'start_date' => ['Rentang tanggal yang dipilih seluruhnya jatuh pada hari Minggu atau hari libur (0 hari kerja).'],
            ]);
        }

        if ($type->default_annual_quota > 0) {
            $year = (int) $start->format('Y');
            $balance = LeaveBalance::firstOrCreate(
                [
                    'employee_profile_id' => $employee->id,
                    'leave_type_id' => $type->id,
                    'year' => $year,
                ],
                ['allocated_days' => $type->default_annual_quota, 'used_days' => 0]
            );
            $remaining = $balance->remainingDays();
            if ($remaining < $daysCount) {
                throw ValidationException::withMessages(['end_date' => ["Sisa kuota {$type->name} Anda ({$remaining} hari) tidak mencukupi untuk {$daysCount} hari."]]);
            }
        }

        $conflicts = ClassSession::where('trainer_id', $employee->user_id)
            ->whereDate('date', '>=', $data['start_date'])
            ->whereDate('date', '<=', $data['end_date'])
            ->with('classGroup:id,name')
            ->orderBy('date')
            ->orderBy('start_time')
            ->get(['id', 'class_group_id', 'date', 'start_time', 'end_time', 'meeting_no']);

        $attachmentPath = null;
        if ($file = $request->file('attachment')) {
            $attachmentPath = $file->storeAs('hr-leave-attachments', Str::uuid().'.'.$file->extension(), 'local');
        }

        $leave = LeaveRequest::create([
            'employee_profile_id' => $employee->id,
            'leave_type_id' => $type->id,
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'days_count' => $daysCount,
            'reason' => $data['reason'],
            'attachment_path' => $attachmentPath,
            'status' => 'pending',
            'has_session_conflict' => $conflicts->isNotEmpty(),
            'conflict_sessions_count' => $conflicts->count(),
        ]);

        $leave->load('leaveType');
        $leave->setAttribute('conflict_sessions', $conflicts->map(fn (ClassSession $s) => [
            'id' => $s->id,
            'date' => $s->date->toDateString(),
            'start_time' => substr((string) $s->start_time, 0, 5),
            'end_time' => substr((string) $s->end_time, 0, 5),
            'meeting_no' => $s->meeting_no,
            'class_group' => $s->classGroup?->name,
        ])->values()->all());

        return (new LeaveRequestResource($leave))->response()->setStatusCode(201);
    }

    public function cancelLeave(Request $request, LeaveRequest $leave)
    {
        $employee = $this->ownEmployee($request);
        if ($leave->employee_profile_id !== $employee->id) {
            abort(404);
        }

        $today = now(config('app.display_timezone', 'Asia/Jakarta'))->toDateString();
        if ($leave->status === 'pending') {
            $leave->update(['status' => 'cancelled']);

            return new LeaveRequestResource($leave->fresh()->load('leaveType'));
        }

        // MF-57: Allow cancelling an approved leave strictly before start_date & refund LeaveBalance atomically.
        if ($leave->status === 'approved' && $leave->start_date->toDateString() > $today) {
            \Illuminate\Support\Facades\DB::transaction(function () use ($leave) {
                $locked = LeaveRequest::lockForUpdate()->with('leaveType')->findOrFail($leave->id);
                if ($locked->status !== 'approved') {
                    return;
                }
                if ($locked->leaveType && $locked->leaveType->default_annual_quota > 0) {
                    $bal = LeaveBalance::lockForUpdate()
                        ->where('employee_profile_id', $locked->employee_profile_id)
                        ->where('leave_type_id', $locked->leave_type_id)
                        ->where('year', (int) $locked->start_date->format('Y'))
                        ->first();
                    if ($bal) {
                        $bal->update(['used_days' => max(0.0, round((float) $bal->used_days - (float) $locked->days_count, 1))]);
                    }
                }
                $locked->update(['status' => 'cancelled']);
            });

            return new LeaveRequestResource($leave->fresh()->load('leaveType'));
        }

        throw ValidationException::withMessages(['status' => ['Hanya pengajuan menunggu atau cuti disetujui yang belum dimulai yang dapat dibatalkan.']]);
    }

    public function storeOvertime(Request $request)
    {
        $employee = $this->ownEmployee($request);

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $start = Carbon::parse($data['date'].' '.$data['start_time']);
        $end = Carbon::parse($data['date'].' '.$data['end_time']);
        $minutes = (int) $start->diffInMinutes($end);
        if ($minutes < 30) {
            throw ValidationException::withMessages(['end_time' => ['Durasi lembur minimal 30 menit.']]);
        }

        $clash = OvertimeRequest::where('employee_profile_id', $employee->id)
            ->whereDate('date', $data['date'])
            ->whereIn('status', ['pending', 'approved'])
            ->get(['start_time', 'end_time'])
            ->contains(fn (OvertimeRequest $o) => substr((string) $o->start_time, 0, 5) < $data['end_time'] && substr((string) $o->end_time, 0, 5) > $data['start_time']);
        if ($clash) {
            throw ValidationException::withMessages(['start_time' => ['Jam lembur bertabrakan dengan pengajuan lembur lain pada tanggal yang sama.']]);
        }

        $overtime = OvertimeRequest::create([
            'employee_profile_id' => $employee->id,
            'date' => $data['date'],
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'duration_minutes' => $minutes,
            'reason' => $data['reason'],
            'status' => 'pending',
        ]);

        return (new OvertimeRequestResource($overtime))->response()->setStatusCode(201);
    }

    public function cancelOvertime(Request $request, OvertimeRequest $overtime)
    {
        $employee = $this->ownEmployee($request);
        if ($overtime->employee_profile_id !== $employee->id) {
            abort(404);
        }
        if ($overtime->status !== 'pending') {
            throw ValidationException::withMessages(['status' => ['Hanya pengajuan lembur berstatus menunggu yang dapat dibatalkan.']]);
        }

        $overtime->update(['status' => 'cancelled']);

        return new OvertimeRequestResource($overtime->fresh());
    }

    public function storeReimbursement(Request $request)
    {
        $employee = $this->ownEmployee($request);

        $data = $request->validate([
            'category' => ['required', Rule::in(Reimbursement::CATEGORIES)],
            'expense_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'numeric', 'min:1000', 'max:100000000'],
            'description' => ['required', 'string', 'max:1000'],
            'receipt' => ['required', 'file', 'mimes:pdf,jpeg,jpg,png', 'max:5120'],
        ]);

        $file = $request->file('receipt');
        $path = $file->storeAs('hr-reimbursements', Str::uuid().'.'.$file->extension(), 'local');

        $reimb = Reimbursement::create([
            'employee_profile_id' => $employee->id,
            'category' => $data['category'],
            'expense_date' => $data['expense_date'],
            'amount' => $data['amount'],
            'description' => $data['description'],
            'receipt_path' => $path,
            'status' => 'pending',
        ]);

        return (new ReimbursementResource($reimb))->response()->setStatusCode(201);
    }

    public function cancelReimbursement(Request $request, Reimbursement $reimbursement)
    {
        $employee = $this->ownEmployee($request);
        if ($reimbursement->employee_profile_id !== $employee->id) {
            abort(404);
        }
        if ($reimbursement->status !== 'pending') {
            throw ValidationException::withMessages(['status' => ['Hanya klaim berstatus menunggu yang dapat dibatalkan.']]);
        }

        $reimbursement->update(['status' => 'cancelled']);

        return new ReimbursementResource($reimbursement->fresh());
    }

    public function downloadPayslipPdf(Request $request, PayrollItem $item)
    {
        $employee = $this->ownEmployee($request);
        $run = $item->payrollRun;
        if ($item->employee_profile_id !== $employee->id || ! in_array($run->status, ['finalized', 'paid'], true)) {
            abort(404);
        }

        $item->load(['branch:id,name', 'payrollRun']);
        $pdf = Pdf::loadView('exports.payslip', ['item' => $item, 'run' => $run] + BrandStudio::pdfContext('payslip'));

        return $pdf->download('slip-gaji-'.$item->employee_code.'-'.$run->period_month.'.pdf');
    }

    /** Count working days inclusive, excluding Sundays and branch/national holidays (MF-54). */
    private function calculateWorkingDays(Carbon $start, Carbon $end, ?int $branchId): int
    {
        $holidayDates = \App\Models\Holiday::query()
            ->whereDate('date', '>=', $start->toDateString())
            ->whereDate('date', '<=', $end->toDateString())
            ->where(function ($q) use ($branchId) {
                $q->whereNull('branch_id');
                if ($branchId !== null) {
                    $q->orWhere('branch_id', $branchId);
                }
            })
            ->pluck('date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->unique()
            ->all();

        $days = 0;
        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            $ymd = $cursor->toDateString();
            if (! $cursor->isSunday() && ! in_array($ymd, $holidayDates, true)) {
                $days++;
            }
            $cursor->addDay();
        }

        return $days;
    }

    private function ownEmployee(Request $request): EmployeeProfile
    {
        $employee = EmployeeProfile::where('user_id', $request->user()->id)->with(['branch', 'workShift'])->first();
        if (! $employee) {
            throw ValidationException::withMessages(['employee' => ['Profil kepegawaian Anda belum didaftarkan oleh HR.']]);
        }

        return $employee;
    }
}
