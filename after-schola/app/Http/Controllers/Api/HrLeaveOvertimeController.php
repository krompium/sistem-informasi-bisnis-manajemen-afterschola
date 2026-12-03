<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LeaveBalanceResource;
use App\Http\Resources\LeaveRequestResource;
use App\Http\Resources\LeaveTypeResource;
use App\Http\Resources\OvertimeRequestResource;
use App\Models\ClassSession;
use App\Models\EmployeeProfile;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\CodeGenerator;
use App\Support\ParentNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** HR Slice 2: leave types, quota allocation, and branch-scoped leave & overtime approvals. */
class HrLeaveOvertimeController extends Controller
{
    public function leaveTypes()
    {
        return LeaveTypeResource::collection(LeaveType::orderBy('name')->get());
    }

    public function storeLeaveType(Request $request)
    {
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:20', Rule::unique('leave_types', 'code')],
            'name' => ['required', 'string', 'max:120'],
            'default_annual_quota' => ['required', 'integer', 'min:0', 'max:365'],
            'is_paid' => ['sometimes', 'boolean'],
            'requires_attachment' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $data['code'] = ! blank($data['code'] ?? null)
            ? Str::upper(trim((string) $data['code']))
            : CodeGenerator::leaveType($data['name']);

        return (new LeaveTypeResource(LeaveType::create($data)))->response()->setStatusCode(201);
    }

    public function updateLeaveType(Request $request, LeaveType $leaveType)
    {
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:20', Rule::unique('leave_types', 'code')->ignore($leaveType->id)],
            'name' => ['required', 'string', 'max:120'],
            'default_annual_quota' => ['required', 'integer', 'min:0', 'max:365'],
            'is_paid' => ['sometimes', 'boolean'],
            'requires_attachment' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (blank($data['code'] ?? null) || ! $request->user()->hasRole('management')) {
            $data['code'] = $leaveType->code;
        } else {
            $data['code'] = Str::upper(trim((string) $data['code']));
        }
        $leaveType->update($data);

        return new LeaveTypeResource($leaveType->fresh());
    }

    public function allocateBalance(Request $request)
    {
        $data = $request->validate([
            'employee_profile_id' => ['required', 'integer', Rule::exists('employee_profiles', 'id')],
            'leave_type_id' => ['required', 'integer', Rule::exists('leave_types', 'id')],
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'allocated_days' => ['required', 'numeric', 'min:0', 'max:365'],
        ]);

        $employee = EmployeeProfile::findOrFail($data['employee_profile_id']);
        if (! $request->user()->handlesBranch($employee->branch_id)) {
            abort(404);
        }

        $balance = LeaveBalance::updateOrCreate(
            [
                'employee_profile_id' => $employee->id,
                'leave_type_id' => $data['leave_type_id'],
                'year' => $data['year'],
            ],
            ['allocated_days' => $data['allocated_days']]
        );

        return new LeaveBalanceResource($balance->load('leaveType'));
    }

    public function leaves(Request $request)
    {
        $query = LeaveRequest::visibleTo($request->user())
            ->with(['employeeProfile.user:id,name', 'employeeProfile.branch:id,name', 'employeeProfile.department:id,name', 'leaveType', 'reviewer:id,name'])
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 ELSE 1 END")
            ->latest('id');

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('branch_id')) {
            $branchId = $request->integer('branch_id');
            $query->whereHas('employeeProfile', fn ($q) => $q->where('branch_id', $branchId));
        }

        $paginator = $query->paginate(min($request->integer('per_page', 25), 100));
        $this->attachConflictSessions($paginator->getCollection());

        return LeaveRequestResource::collection($paginator);
    }

    public function approveLeave(Request $request, LeaveRequest $leave)
    {
        $this->ensureBranchAccess($request->user(), $leave->employeeProfile->branch_id);

        $data = $request->validate([
            'review_note' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = DB::transaction(function () use ($leave, $request, $data) {
            $locked = LeaveRequest::lockForUpdate()->with('leaveType')->findOrFail($leave->id);
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['status' => ['Pengajuan cuti ini sudah diproses.']]);
            }

            if ($locked->leaveType && $locked->leaveType->default_annual_quota > 0) {
                $year = (int) $locked->start_date->format('Y');
                $balance = LeaveBalance::lockForUpdate()->firstOrCreate(
                    [
                        'employee_profile_id' => $locked->employee_profile_id,
                        'leave_type_id' => $locked->leave_type_id,
                        'year' => $year,
                    ],
                    ['allocated_days' => $locked->leaveType->default_annual_quota, 'used_days' => 0]
                );
                if ($balance->remainingDays() < (float) $locked->days_count) {
                    throw ValidationException::withMessages(['days_count' => ['Sisa kuota cuti karyawan tidak mencukupi.']]);
                }
                $balance->update(['used_days' => round((float) $balance->used_days + (float) $locked->days_count, 1)]);
            }

            $locked->update([
                'status' => 'approved',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => $data['review_note'] ?? null,
            ]);

            return $locked;
        });

        $updated->load(['employeeProfile.user:id,name', 'employeeProfile.branch:id,name', 'employeeProfile.department:id,name', 'leaveType', 'reviewer:id,name']);
        $this->attachConflictSessions(collect([$updated]));

        // F-02: Notify branch coordinators automatically when a conflicting trainer leave is approved.
        if ($updated->has_session_conflict && $updated->employeeProfile) {
            $branchId = (int) $updated->employeeProfile->branch_id;
            $trainerName = $updated->employeeProfile->user?->name ?? 'Trainer';
            $count = max(1, (int) $updated->conflict_sessions_count);
            $notifier = app(ParentNotifier::class);
            $coordinators = User::role('management')
                ->where('is_active', true)
                ->permission('manage schedule')
                ->get()
                ->filter(fn (User $u) => $u->handlesBranch($branchId));

            foreach ($coordinators as $coord) {
                $notifier->notify(
                    $coord,
                    'trainer_leave_conflict',
                    'Cuti Trainer bentrok jadwal mengajar',
                    "{$trainerName} disetujui cuti ({$updated->start_date->toDateString()} s.d. {$updated->end_date->toDateString()}) dengan {$count} sesi mengajar terdampak. Segera tugaskan Trainer Pengganti.",
                    ['leave_request_id' => $updated->id, 'branch_id' => $branchId]
                );
            }
        }

        return new LeaveRequestResource($updated);
    }

    /** Cancel an approved leave before start_date and refund employee LeaveBalance atomically (MF-57). */
    public function cancelLeave(Request $request, LeaveRequest $leave)
    {
        $this->ensureBranchAccess($request->user(), $leave->employeeProfile->branch_id);

        if ($leave->status !== 'approved') {
            throw ValidationException::withMessages(['status' => ['Hanya cuti berstatus disetujui yang dapat dibatalkan melalui aksi ini.']]);
        }

        DB::transaction(function () use ($leave) {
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

        AuditLogger::record($request, 'hr.leave_cancelled', 'LeaveRequest', $leave->id, "Membatalkan cuti disetujui #{$leave->id} & mengembalikan saldo ({$leave->days_count} hari)", $leave->employeeProfile->branch_id);

        return new LeaveRequestResource($leave->fresh()->load(['employeeProfile.user:id,name', 'employeeProfile.branch:id,name', 'employeeProfile.department:id,name', 'leaveType', 'reviewer:id,name']));
    }

    public function rejectLeave(Request $request, LeaveRequest $leave)
    {
        $this->ensureBranchAccess($request->user(), $leave->employeeProfile->branch_id);

        $data = $request->validate([
            'review_note' => ['required', 'string', 'max:500'],
        ]);

        if ($leave->status !== 'pending') {
            throw ValidationException::withMessages(['status' => ['Pengajuan cuti ini sudah diproses.']]);
        }

        $leave->update([
            'status' => 'rejected',
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_note' => $data['review_note'],
        ]);

        return new LeaveRequestResource($leave->fresh()->load(['employeeProfile.user:id,name', 'employeeProfile.branch:id,name', 'employeeProfile.department:id,name', 'leaveType', 'reviewer:id,name']));
    }

    public function downloadLeaveAttachment(Request $request, LeaveRequest $leave)
    {
        $this->ensureBranchAccess($request->user(), $leave->employeeProfile->branch_id);

        if (! $leave->attachment_path || ! Storage::disk('local')->exists($leave->attachment_path)) {
            abort(404);
        }

        $ext = pathinfo($leave->attachment_path, PATHINFO_EXTENSION) ?: 'pdf';
        return Storage::disk('local')->download($leave->attachment_path, 'lampiran-cuti-'.$leave->id.'.'.$ext);
    }

    public function overtimes(Request $request)
    {
        $query = OvertimeRequest::visibleTo($request->user())
            ->with(['employeeProfile.user:id,name', 'employeeProfile.branch:id,name', 'reviewer:id,name'])
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 ELSE 1 END")
            ->latest('id');

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        return OvertimeRequestResource::collection($query->paginate(min($request->integer('per_page', 25), 100)));
    }

    public function approveOvertime(Request $request, OvertimeRequest $overtime)
    {
        $this->ensureBranchAccess($request->user(), $overtime->employeeProfile->branch_id);

        $data = $request->validate([
            'review_note' => ['nullable', 'string', 'max:500'],
        ]);

        if ($overtime->status !== 'pending') {
            throw ValidationException::withMessages(['status' => ['Pengajuan lembur ini sudah diproses.']]);
        }

        $overtime->update([
            'status' => 'approved',
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_note' => $data['review_note'] ?? null,
        ]);

        return new OvertimeRequestResource($overtime->fresh()->load(['employeeProfile.user:id,name', 'employeeProfile.branch:id,name', 'reviewer:id,name']));
    }

    public function rejectOvertime(Request $request, OvertimeRequest $overtime)
    {
        $this->ensureBranchAccess($request->user(), $overtime->employeeProfile->branch_id);

        $data = $request->validate([
            'review_note' => ['required', 'string', 'max:500'],
        ]);

        if ($overtime->status !== 'pending') {
            throw ValidationException::withMessages(['status' => ['Pengajuan lembur ini sudah diproses.']]);
        }

        $overtime->update([
            'status' => 'rejected',
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_note' => $data['review_note'],
        ]);

        return new OvertimeRequestResource($overtime->fresh()->load(['employeeProfile.user:id,name', 'employeeProfile.branch:id,name', 'reviewer:id,name']));
    }

    private function ensureBranchAccess($actor, int $branchId): void
    {
        if (! $actor->handlesBranch($branchId)) {
            abort(404);
        }
    }

    /** Batch-attach conflicting teaching sessions for leaves flagged with trainer schedule conflicts. */
    private function attachConflictSessions($leaves): void
    {
        $flagged = $leaves->filter(fn (LeaveRequest $l) => $l->has_session_conflict && $l->employeeProfile);
        if ($flagged->isEmpty()) {
            return;
        }

        $userIds = $flagged->pluck('employeeProfile.user_id')->unique()->values();
        $minStart = $flagged->min(fn (LeaveRequest $l) => $l->start_date->toDateString());
        $maxEnd = $flagged->max(fn (LeaveRequest $l) => $l->end_date->toDateString());

        $sessions = ClassSession::whereIn('trainer_id', $userIds)
            ->whereDate('date', '>=', $minStart)
            ->whereDate('date', '<=', $maxEnd)
            ->with('classGroup:id,name')
            ->orderBy('date')
            ->orderBy('start_time')
            ->get(['id', 'class_group_id', 'trainer_id', 'date', 'start_time', 'end_time', 'meeting_no']);

        foreach ($flagged as $leave) {
            $start = $leave->start_date->toDateString();
            $end = $leave->end_date->toDateString();
            $leave->setAttribute('conflict_sessions', $sessions
                ->filter(fn (ClassSession $s) => $s->trainer_id === $leave->employeeProfile->user_id
                    && $s->date->toDateString() >= $start
                    && $s->date->toDateString() <= $end)
                ->map(fn (ClassSession $s) => [
                    'id' => $s->id,
                    'date' => $s->date->toDateString(),
                    'start_time' => substr((string) $s->start_time, 0, 5),
                    'end_time' => substr((string) $s->end_time, 0, 5),
                    'meeting_no' => $s->meeting_no,
                    'class_group' => $s->classGroup?->name,
                ])
                ->values()
                ->all());
        }
    }
}
