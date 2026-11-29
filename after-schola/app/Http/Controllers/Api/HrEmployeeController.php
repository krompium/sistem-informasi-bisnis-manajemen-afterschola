<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveEmployeeProfileRequest;
use App\Http\Resources\EmployeeProfileResource;
use App\Models\EmployeeProfile;
use App\Support\AuditLogger;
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
        $employee = EmployeeProfile::create($request->validated());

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
        $employee->update($request->validated());

        // Automatic HR offboarding: resign/terminated revokes login access & Sanctum tokens immediately.
        if (in_array($employee->employment_status, ['resign', 'terminated'], true) && $employee->user && $employee->user->is_active) {
            $employee->user->update(['is_active' => false]);
            $employee->user->tokens()->delete();
            AuditLogger::record($request, 'hr.offboarded', 'EmployeeProfile', $employee->id, "Offboarding otomatis {$employee->employee_code} (status: {$employee->employment_status}): akun login dinonaktifkan.", $employee->branch_id);
        }

        return new EmployeeProfileResource($employee->fresh()->load(self::DETAIL_WITH));
    }
}
