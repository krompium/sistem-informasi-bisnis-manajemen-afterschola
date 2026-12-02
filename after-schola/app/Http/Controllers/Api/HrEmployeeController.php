<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveEmployeeProfileRequest;
use App\Http\Resources\EmployeeProfileResource;
use App\Models\Branch;
use App\Models\EmployeeProfile;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\SalaryStructure;
use App\Models\User;
use App\Models\WorkShift;
use App\Support\AuditLogger;
use App\Support\CodeGenerator;
use Illuminate\Http\Request;

class HrEmployeeController extends Controller
{
    private const LIST_WITH = [
        'user:id,name,email,phone,is_active',
        'branch:id,code,name',
        'department:id,code,name',
        'jobPosition:id,code,title,level',
        'workShift:id,code,name,start_time,end_time',
        'manager:id,name',
        'activeContract',
    ];

    private const DETAIL_WITH = [
        'user:id,name,email,phone,is_active',
        'branch:id,code,name',
        'department:id,code,name',
        'jobPosition:id,code,title,level',
        'workShift:id,code,name,start_time,end_time',
        'manager:id,name',
        'activeContract',
        'contracts.creator:id,name',
        'documents.uploader:id,name',
    ];

    /** 1-Click sync: create EmployeeProfile + SalaryStructure + LeaveBalance for active internal users lacking one. */
    public function syncUsers(Request $request)
    {
        $actor = $request->user();
        $defaultBranch = Branch::visibleTo($actor)->where('is_active', true)->orderBy('id')->first();
        if (! $defaultBranch) {
            return response()->json(['data' => ['created_count' => 0]]);
        }

        $defaultShiftId = WorkShift::where('is_active', true)->orderBy('id')->value('id');
        $annualLeave = LeaveType::where('code', 'ANNUAL')->first();
        $year = (int) now(config('app.display_timezone', 'Asia/Jakarta'))->format('Y');

        $users = User::role(['management', 'hr', 'finance', 'trainer', 'developer'])
            ->where('is_active', true)
            ->whereDoesntHave('employeeProfile')
            ->with('branches:id')
            ->get();

        $created = 0;
        foreach ($users as $u) {
            $branchId = $u->branches->first()?->id ?? $defaultBranch->id;
            if (! $actor->hasAllBranches() && ! $actor->handlesBranch($branchId)) {
                continue;
            }
            $empType = $u->hasRole('trainer') ? 'pkwt' : 'pkwtt';
            $code = CodeGenerator::employee($branchId);

            $emp = EmployeeProfile::create([
                'user_id' => $u->id,
                'branch_id' => $branchId,
                'work_shift_id' => $defaultShiftId,
                'employee_code' => $code,
                'employment_type' => $empType,
                'employment_status' => 'aktif',
                'join_date' => now(config('app.display_timezone', 'Asia/Jakarta'))->toDateString(),
                'ptkp_status' => 'TK/0',
            ]);

            SalaryStructure::firstOrCreate(['employee_profile_id' => $emp->id], [
                'base_salary' => 0,
                'bpjs_kesehatan_enrolled' => true,
                'bpjs_tk_enrolled' => true,
            ]);

            if ($annualLeave) {
                LeaveBalance::firstOrCreate(
                    ['employee_profile_id' => $emp->id, 'leave_type_id' => $annualLeave->id, 'year' => $year],
                    ['allocated_days' => $annualLeave->default_annual_quota ?: 12, 'used_days' => 0]
                );
            }
            $created++;
        }

        return response()->json(['data' => ['created_count' => $created]]);
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', EmployeeProfile::class);

        $query = EmployeeProfile::visibleTo($request->user())
            ->with(self::LIST_WITH)
            ->orderBy('employee_code');

        foreach (['branch_id', 'department_id', 'job_position_id'] as $intFilter) {
            if ($request->filled($intFilter)) {
                $query->where($intFilter, $request->integer($intFilter));
            }
        }
        foreach (['employment_type', 'employment_status'] as $strFilter) {
            if ($request->filled($strFilter)) {
                $query->where($strFilter, $request->query($strFilter));
            }
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('employee_code', 'like', $like)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like));
            });
        }

        return EmployeeProfileResource::collection($query->paginate(min($request->integer('per_page', 25), 100)));
    }

    public function store(SaveEmployeeProfileRequest $request)
    {
        $data = $request->validated();
        if (blank($data['employee_code'] ?? null)) {
            $data['employee_code'] = CodeGenerator::employee((int) $data['branch_id']);
        } else {
            $data['employee_code'] = strtoupper(trim((string) $data['employee_code']));
        }

        $employee = EmployeeProfile::create($data);

        return (new EmployeeProfileResource($employee->load(self::DETAIL_WITH)))
            ->response()->setStatusCode(201);
    }

    public function show(EmployeeProfile $employee)
    {
        $this->authorize('view', $employee);

        return new EmployeeProfileResource($employee->load(self::DETAIL_WITH));
    }

    public function update(SaveEmployeeProfileRequest $request, EmployeeProfile $employee)
    {
        $data = $request->validated();
        if (blank($data['employee_code'] ?? null) || ! $request->user()->hasRole('management')) {
            $data['employee_code'] = $employee->employee_code;
        } else {
            $data['employee_code'] = strtoupper(trim((string) $data['employee_code']));
        }

        $employee->update($data);

        // Automatic HR offboarding: resign/terminated revokes login access & Sanctum tokens immediately.
        if (in_array($employee->employment_status, ['resign', 'terminated'], true) && $employee->user && $employee->user->is_active) {
            $employee->user->update(['is_active' => false]);
            $employee->user->tokens()->delete();
            AuditLogger::record($request, 'hr.offboarded', 'EmployeeProfile', $employee->id, "Offboarding otomatis {$employee->employee_code} (status: {$employee->employment_status}): akun login dinonaktifkan.", $employee->branch_id);
        }

        return new EmployeeProfileResource($employee->fresh()->load(self::DETAIL_WITH));
    }
}
