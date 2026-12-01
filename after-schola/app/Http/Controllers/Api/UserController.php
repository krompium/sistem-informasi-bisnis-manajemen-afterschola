<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveUserRequest;
use App\Http\Resources\UserResource;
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
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Kelola user internal (permission: manage users), dibatasi scope cabang pelaku.
 * Otomatis membuat profil HR + ESS untuk user staf internal baru.
 */
class UserController extends Controller
{
    private const WITH = ['roles.permissions', 'permissions', 'branches', 'assignedSchools'];

    private const INTERNAL_HR_ROLES = ['management', 'hr', 'finance', 'trainer', 'developer'];

    public function index(Request $request)
    {
        $query = User::visibleTo($request->user())->with(self::WITH);

        if ($request->filled('role')) {
            $query->role($request->string('role')->value());
        }

        return UserResource::collection($query->orderBy('name')->get());
    }

    public function store(SaveUserRequest $request)
    {
        $data = $request->validated();

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'is_active' => $data['is_active'] ?? true,
            'branch_scope' => $data['branch_scope'],
            'subjects_taught' => $data['subjects_taught'] ?? [],
            'levels_taught' => $data['levels_taught'] ?? [],
            'external_ref' => $data['external_ref'] ?? null,
        ]);
        $user->assignRole($data['role']);
        $user->syncPermissions($data['permissions'] ?? []);
        $this->syncBranches($user, $request->user(), $data);

        if (! empty($data['school_ids']) && $data['role'] === 'trainer') {
            $user->assignedSchools()->sync($data['school_ids']);
        }

        // Auto-provision HR EmployeeProfile so new staff immediately works in /ess & /hr/payroll.
        $this->ensureHrProfile($user, $data['role']);

        AuditLogger::record($request, 'user.created', 'User', $user->id, "Membuat akun {$user->email} (role: {$data['role']})", $user->branches()->value('branches.id'));

        return (new UserResource($user->load(self::WITH)))->response()->setStatusCode(201);
    }

    public function show(User $user)
    {
        $this->authorize('view', $user);

        return new UserResource($user->load(self::WITH));
    }

    public function update(SaveUserRequest $request, User $user)
    {
        $data = $request->validated();

        if (array_key_exists('is_active', $data) && ! $data['is_active'] && $user->is($request->user())) {
            throw ValidationException::withMessages(['is_active' => ['Tidak bisa menonaktifkan akun sendiri.']]);
        }

        $user->fill(collect($data)->only(['name', 'email', 'is_active', 'branch_scope', 'subjects_taught', 'levels_taught', 'external_ref'])->all());
        if (! empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }
        $user->save();

        if (isset($data['role'])) {
            $user->syncRoles($data['role']);
        }
        if (array_key_exists('permissions', $data)) {
            $user->syncPermissions($data['permissions']);
        }
        if (array_key_exists('school_ids', $data)) {
            $user->assignedSchools()->sync($data['school_ids'] ?? []);
        }
        $this->syncBranches($user, $request->user(), $data);

        if ($user->wasChanged('is_active') && ! $user->is_active) {
            $user->tokens()->delete();
        }

        if ($user->is_active) {
            $this->ensureHrProfile($user, $data['role'] ?? ($user->getRoleNames()->first() ?? ''));
        }

        AuditLogger::record($request, 'user.updated', 'User', $user->id, "Memperbarui akun {$user->email} (aktif: ".($user->is_active ? 'ya' : 'tidak').')', $user->branches()->value('branches.id'));

        return new UserResource($user->load(self::WITH));
    }

    private function ensureHrProfile(User $user, string $role): void
    {
        if (! in_array($role, self::INTERNAL_HR_ROLES, true)) {
            return;
        }
        if (EmployeeProfile::where('user_id', $user->id)->exists()) {
            return;
        }

        $branchId = $user->branches()->value('branches.id')
            ?? Branch::where('is_active', true)->orderBy('id')->value('id');
        if (! $branchId) {
            return;
        }

        $shiftId = WorkShift::where('is_active', true)->orderBy('id')->value('id');
        $emp = EmployeeProfile::create([
            'user_id' => $user->id,
            'branch_id' => $branchId,
            'work_shift_id' => $shiftId,
            'employee_code' => CodeGenerator::employee((int) $branchId),
            'employment_type' => $role === 'trainer' ? 'pkwt' : 'pkwtt',
            'employment_status' => 'aktif',
            'join_date' => now(config('app.display_timezone', 'Asia/Jakarta'))->toDateString(),
            'ptkp_status' => 'TK/0',
        ]);

        SalaryStructure::firstOrCreate(['employee_profile_id' => $emp->id], [
            'base_salary' => 0,
            'bpjs_kesehatan_enrolled' => true,
            'bpjs_tk_enrolled' => true,
        ]);

        if ($annual = LeaveType::where('code', 'ANNUAL')->first()) {
            LeaveBalance::firstOrCreate(
                [
                    'employee_profile_id' => $emp->id,
                    'leave_type_id' => $annual->id,
                    'year' => (int) now(config('app.display_timezone', 'Asia/Jakarta'))->format('Y'),
                ],
                ['allocated_days' => $annual->default_annual_quota ?: 12, 'used_days' => 0]
            );
        }
    }

    private function syncBranches(User $user, User $actor, array $data): void
    {
        if (($data['branch_scope'] ?? $user->branch_scope) === 'all') {
            $requested = [];
        } elseif (array_key_exists('branch_ids', $data)) {
            $requested = $data['branch_ids'];
        } else {
            return;
        }

        $outside = $user->branches()->pluck('branches.id')->diff($actor->accessibleBranchIds());
        $user->branches()->sync($outside->merge($requested)->unique()->values()->all());
    }
}
