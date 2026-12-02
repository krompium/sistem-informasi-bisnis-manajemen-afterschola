<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\StaffAttendanceResource;
use App\Http\Resources\WorkShiftResource;
use App\Models\Branch;
use App\Models\EmployeeProfile;
use App\Models\StaffAttendance;
use App\Models\WorkShift;
use App\Support\CodeGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** HR Slice 2: work shifts, branch geofence configuration, and daily staff attendance monitoring. */
class HrShiftAttendanceController extends Controller
{
    public function shifts(Request $request)
    {
        $shifts = WorkShift::visibleTo($request->user())
            ->with('branch:id,name')
            ->orderBy('name')
            ->get();

        return WorkShiftResource::collection($shifts);
    }

    public function storeShift(Request $request)
    {
        $actor = $request->user();
        $branchId = $request->input('branch_id');
        if (is_numeric($branchId) && ! $actor->handlesBranch((int) $branchId)) {
            abort(404);
        }

        $data = $request->validate([
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
            'code' => ['nullable', 'string', 'max:20', Rule::unique('work_shifts', 'code')],
            'name' => ['required', 'string', 'max:120'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'late_tolerance_minutes' => ['sometimes', 'integer', 'min:0', 'max:180'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $data['code'] = ! blank($data['code'] ?? null)
            ? Str::upper(trim((string) $data['code']))
            : CodeGenerator::workShift($data['name']);
        $shift = WorkShift::create($data);

        return (new WorkShiftResource($shift->load('branch:id,name')))->response()->setStatusCode(201);
    }

    public function updateShift(Request $request, WorkShift $shift)
    {
        $actor = $request->user();
        if ($shift->branch_id !== null && ! $actor->handlesBranch($shift->branch_id)) {
            abort(404);
        }
        if ($request->filled('branch_id') && ! $actor->handlesBranch($request->integer('branch_id'))) {
            abort(404);
        }

        $data = $request->validate([
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
            'code' => ['nullable', 'string', 'max:20', Rule::unique('work_shifts', 'code')->ignore($shift->id)],
            'name' => ['required', 'string', 'max:120'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'late_tolerance_minutes' => ['sometimes', 'integer', 'min:0', 'max:180'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (blank($data['code'] ?? null) || ! $request->user()->hasRole('management')) {
            $data['code'] = $shift->code;
        } else {
            $data['code'] = Str::upper(trim((string) $data['code']));
        }
        $shift->update($data);

        return new WorkShiftResource($shift->fresh()->load('branch:id,name'));
    }

    public function branches(Request $request): JsonResponse
    {
        $branches = Branch::visibleTo($request->user())
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'address', 'latitude', 'longitude', 'geofence_radius_meters', 'is_active']);

        return response()->json(['data' => $branches]);
    }

    public function updateBranchGeofence(Request $request, Branch $branch): JsonResponse
    {
        if (! $request->user()->handlesBranch($branch->id)) {
            abort(404);
        }

        $data = $request->validate([
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'geofence_radius_meters' => ['required', 'integer', 'min:30', 'max:5000'],
        ]);

        $branch->update($data);

        return response()->json(['data' => $branch->fresh()->only(['id', 'code', 'name', 'latitude', 'longitude', 'geofence_radius_meters'])]);
    }

    public function assignEmployeeShift(Request $request, EmployeeProfile $employee): JsonResponse
    {
        if (! $request->user()->handlesBranch($employee->branch_id)) {
            abort(404);
        }

        $data = $request->validate([
            'work_shift_id' => ['nullable', 'integer', Rule::exists('work_shifts', 'id')],
        ]);

        if (! empty($data['work_shift_id'])) {
            $shift = WorkShift::findOrFail($data['work_shift_id']);
            if ($shift->branch_id !== null && $shift->branch_id !== $employee->branch_id) {
                throw ValidationException::withMessages(['work_shift_id' => ['Shift berasal dari cabang berbeda.']]);
            }
        }

        $employee->update(['work_shift_id' => $data['work_shift_id'] ?? null]);

        return response()->json(['data' => ['employee_profile_id' => $employee->id, 'work_shift_id' => $employee->work_shift_id]]);
    }

    public function attendances(Request $request)
    {
        $tz = config('app.display_timezone');
        $from = $request->query('from', now($tz)->startOfMonth()->toDateString());
        $to = $request->query('to', now($tz)->toDateString());

        $query = StaffAttendance::visibleTo($request->user())
            ->with(['employeeProfile.user:id,name', 'employeeProfile.department:id,name', 'branch:id,name', 'workShift:id,name,start_time,end_time'])
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->orderByDesc('date')
            ->orderByDesc('id');

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->integer('branch_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->boolean('outside_only')) {
            $query->where('is_outside_geofence', true);
        }

        $summaryBase = clone $query;
        $summary = [
            'total' => (clone $summaryBase)->count(),
            'hadir' => (clone $summaryBase)->where('status', 'hadir')->count(),
            'terlambat' => (clone $summaryBase)->where('status', 'terlambat')->count(),
            'outside_geofence' => (clone $summaryBase)->where('is_outside_geofence', true)->count(),
        ];

        return StaffAttendanceResource::collection($query->paginate(min($request->integer('per_page', 30), 100)))
            ->additional(['summary' => $summary]);
    }
}
