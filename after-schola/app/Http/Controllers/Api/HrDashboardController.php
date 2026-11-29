<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EmploymentContractResource;
use App\Models\Branch;
use App\Models\Department;
use App\Models\EmployeeProfile;
use App\Models\EmploymentContract;
use App\Models\JobPosition;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** HR Slice 1 dashboard KPIs and dropdown options (scoped by branch). */
class HrDashboardController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        $actor = $request->user();
        $branchFilter = $request->integer('branch_id') ?: null;

        $base = EmployeeProfile::visibleTo($actor)
            ->when($branchFilter, fn ($q) => $q->where('branch_id', $branchFilter));

        $total = (clone $base)->count();
        $aktif = (clone $base)->where('employment_status', 'aktif')->count();
        $probation = (clone $base)->where('employment_status', 'probation')->count();
        $cutiPanjang = (clone $base)->where('employment_status', 'cuti_panjang')->count();
        $nonaktif = (clone $base)->whereIn('employment_status', ['resign', 'terminated'])->count();

        $activeBase = (clone $base)->whereIn('employment_status', ['aktif', 'probation', 'cuti_panjang']);
        $byType = [];
        foreach (EmployeeProfile::TYPES as $type) {
            $byType[$type] = (clone $activeBase)->where('employment_type', $type)->count();
        }

        $byDepartment = (clone $activeBase)
            ->leftJoin('departments', 'departments.id', '=', 'employee_profiles.department_id')
            ->selectRaw("COALESCE(departments.name, 'Belum ditetapkan') as department_name, COUNT(*) as total")
            ->groupBy('department_name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => ['department' => $row->department_name, 'count' => (int) $row->total])
            ->values();

        $expiringQuery = EmploymentContract::visibleTo($actor)
            ->expiringWithin(30)
            ->when($branchFilter, fn ($q) => $q->whereHas('employeeProfile', fn ($ep) => $ep->where('branch_id', $branchFilter)));

        $expiringCount = (clone $expiringQuery)->count();
        $expiring = (clone $expiringQuery)
            ->with(['employeeProfile.user:id,name', 'employeeProfile.branch:id,name', 'employeeProfile.department:id,name', 'employeeProfile.jobPosition:id,title'])
            ->orderBy('end_date')
            ->limit(10)
            ->get();

        $recentHires = (clone $activeBase)
            ->with(['user:id,name,email', 'branch:id,name', 'department:id,name', 'jobPosition:id,title'])
            ->orderByDesc('join_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (EmployeeProfile $ep) => [
                'id' => $ep->id,
                'employee_code' => $ep->employee_code,
                'name' => $ep->user?->name,
                'branch' => $ep->branch?->name,
                'department' => $ep->department?->name,
                'position' => $ep->jobPosition?->title,
                'employment_type' => $ep->employment_type,
                'join_date' => $ep->join_date?->toDateString(),
            ]);

        return response()->json([
            'data' => [
                'headcount' => [
                    'total' => $total,
                    'aktif' => $aktif,
                    'probation' => $probation,
                    'cuti_panjang' => $cutiPanjang,
                    'nonaktif' => $nonaktif,
                ],
                'by_employment_type' => $byType,
                'by_department' => $byDepartment,
                'expiring_contracts_count' => $expiringCount,
                'expiring_contracts' => EmploymentContractResource::collection($expiring)->resolve(),
                'recent_hires' => $recentHires,
                'branches' => Branch::visibleTo($actor)->orderBy('name')->get(['id', 'code', 'name']),
            ],
        ]);
    }

    public function options(Request $request): JsonResponse
    {
        $actor = $request->user();

        return response()->json([
            'data' => [
                'branches' => Branch::visibleTo($actor)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
                'departments' => Department::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
                'positions' => JobPosition::where('is_active', true)->orderBy('title')->get(['id', 'department_id', 'code', 'title', 'level']),
                'available_users' => User::visibleTo($actor)->where('is_active', true)->whereDoesntHave('employeeProfile')->with('branches:id,name')->orderBy('name')->get(['id', 'name', 'email', 'branch_scope']),
                'managers' => User::visibleTo($actor)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email']),
                'employment_types' => EmployeeProfile::TYPES,
                'employment_statuses' => EmployeeProfile::STATUSES,
                'ptkp_statuses' => EmployeeProfile::PTKP_STATUSES,
            ],
        ]);
    }
}
