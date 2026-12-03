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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Kelola user internal (permission: manage users), dibatasi scope cabang pelaku.
 * Menegakkan anti self-lockout, reset google_id saat email diubah, kirim ulang aktivasi, & auto-provision HR/ESS.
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
        $phone = $request->validate(['phone' => ['nullable', 'string', 'max:30']])['phone'] ?? null;

        $user = User::create([
            'name' => $data['name'],
            'email' => Str::lower(trim($data['email'])),
            'phone' => $phone ? trim((string) $phone) : null,
            'password' => Hash::make($data['password']),
            'has_password' => true,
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
        $extra = $request->validate(['phone' => ['nullable', 'string', 'max:30']]);

        // Prevent self-lockout and stripping the last active user manager (MF-61).
        if (array_key_exists('is_active', $data) && ! $data['is_active'] && $user->is($request->user())) {
            throw ValidationException::withMessages(['is_active' => ['Tidak bisa menonaktifkan akun sendiri.']]);
        }

        if ($user->is($request->user())) {
            if (isset($data['role']) && $data['role'] !== 'management' && $user->hasRole('management')) {
                throw ValidationException::withMessages(['role' => ['Tidak bisa mencabut peran Management dari akun sendiri.']]);
            }
            if (array_key_exists('permissions', $data) && $user->can('manage users') && ! in_array('manage users', $data['permissions'] ?? [], true)) {
                throw ValidationException::withMessages(['permissions' => ['Tidak bisa mencabut izin Kelola User (manage users) dari akun sendiri.']]);
            }
        }

        $willLoseManageUsers = $user->is_active && $user->can('manage users') && (
            (array_key_exists('is_active', $data) && ! $data['is_active'])
            || (isset($data['role']) && $data['role'] !== 'management')
            || (array_key_exists('permissions', $data) && ! in_array('manage users', $data['permissions'] ?? [], true))
        );
        if ($willLoseManageUsers) {
            $otherManagers = User::where('is_active', true)
                ->whereKeyNot($user->id)
                ->permission('manage users')
                ->count();
            if ($otherManagers === 0) {
                throw ValidationException::withMessages(['permissions' => ['Harus tetap ada minimal 1 akun aktif dengan izin Kelola User (manage users).']]);
            }
        }

        $oldEmail = Str::lower((string) $user->email);
        $emailChanged = false;
        if (isset($data['email'])) {
            $data['email'] = Str::lower(trim((string) $data['email']));
            $emailChanged = $data['email'] !== $oldEmail;
        }

        $user->fill(collect($data)->only(['name', 'email', 'is_active', 'branch_scope', 'subjects_taught', 'levels_taught', 'external_ref'])->all());
        if ($request->has('phone')) {
            $user->phone = $extra['phone'] ? trim((string) $extra['phone']) : null;
        }
        if (! empty($data['password'])) {
            $user->password = Hash::make($data['password']);
            $user->has_password = true;
        }

        // Security guard (MF-01): changing staff email detaches previous Google OAuth binding & revokes old sessions.
        if ($emailChanged) {
            $user->google_id = null;
            $user->avatar_url = null;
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

        if ($emailChanged || ($user->wasChanged('is_active') && ! $user->is_active)) {
            $user->tokens()->delete();
        }

        if ($user->is_active) {
            $this->ensureHrProfile($user, $data['role'] ?? ($user->getRoleNames()->first() ?? ''));
        }

        AuditLogger::record($request, 'user.updated', 'User', $user->id, "Memperbarui akun {$user->email} (aktif: ".($user->is_active ? 'ya' : 'tidak').')', $user->branches()->value('branches.id'));

        return new UserResource($user->load(self::WITH));
    }

    /** Resend password setup / activation email to a managed staff account (A-06). */
    public function sendActivation(Request $request, User $user): JsonResponse
    {
        $this->authorize('view', $user);

        if (! $user->is_active) {
            throw ValidationException::withMessages(['user' => ['Aktifkan akun terlebih dahulu sebelum mengirim tautan aktivasi.']]);
        }

        Password::sendResetLink(['email' => $user->email]);
        AuditLogger::record($request, 'user.activation_resent', 'User', $user->id, "Mengirim ulang tautan atur kata sandi ke {$user->email}", $user->branches()->value('branches.id'));

        return response()->json([
            'message' => "Tautan atur kata sandi telah dikirim ulang ke {$user->email}.",
        ]);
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
