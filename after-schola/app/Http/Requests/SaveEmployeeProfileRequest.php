<?php

namespace App\Http\Requests;

use App\Models\Branch;
use App\Models\EmployeeProfile;
use App\Models\JobPosition;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SaveEmployeeProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        if (! $actor || ! $actor->can('manage employees')) {
            return false;
        }

        if ($employee = $this->route('employee')) {
            Gate::authorize('update', $employee);
        }

        // Enforce branch isolation before validation so foreign-branch IDs return 404 (BR-19).
        $branchId = $this->input('branch_id');
        if (is_numeric($branchId) && Branch::whereKey((int) $branchId)->exists() && ! $actor->handlesBranch((int) $branchId)) {
            abort(404);
        }

        if (! $this->route('employee') && is_numeric($this->input('user_id'))) {
            $target = User::find((int) $this->input('user_id'));
            if ($target && ! User::visibleTo($actor)->whereKey($target->id)->exists()) {
                abort(404);
            }
        }

        return true;
    }

    public function rules(): array
    {
        $employee = $this->route('employee');
        $userId = $employee?->user_id ?? (int) $this->input('user_id');
        $departmentId = $this->input('department_id');

        $rules = [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'work_shift_id' => ['nullable', 'integer', Rule::exists('work_shifts', 'id')],
            'job_position_id' => ['nullable', 'integer', Rule::exists('job_positions', 'id'), function (string $attr, mixed $val, \Closure $fail) use ($departmentId) {
                if ($val && $departmentId) {
                    $pos = JobPosition::find($val);
                    if ($pos && (int) $pos->department_id !== (int) $departmentId) {
                        $fail('Jabatan tidak sesuai dengan departemen yang dipilih.');
                    }
                }
            }],
            'manager_id' => ['nullable', 'integer', Rule::exists('users', 'id'), function (string $attr, mixed $val, \Closure $fail) use ($userId) {
                if ($val && (int) $val === (int) $userId) {
                    $fail('Atasan langsung tidak boleh diri sendiri.');
                }
            }],
            'employee_code' => ['required', 'string', 'max:30', Rule::unique('employee_profiles', 'employee_code')->ignore($employee?->id)],
            'employment_type' => ['required', Rule::in(EmployeeProfile::TYPES)],
            'employment_status' => ['required', Rule::in(EmployeeProfile::STATUSES)],
            'join_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:join_date'],
            'nik' => ['nullable', 'string', 'max:32'],
            'npwp' => ['nullable', 'string', 'max:32'],
            'ptkp_status' => ['required', Rule::in(EmployeeProfile::PTKP_STATUSES)],
            'bank_name' => ['nullable', 'string', 'max:60'],
            'bank_account_number' => ['nullable', 'string', 'max:50'],
            'bank_account_holder' => ['nullable', 'string', 'max:120'],
            'emergency_contact_name' => ['nullable', 'string', 'max:120'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:1000'],
        ];

        if (! $employee) {
            $rules['user_id'] = [
                'required', 'integer', Rule::unique('employee_profiles', 'user_id'),
                function (string $attr, mixed $val, \Closure $fail) {
                    if (! User::visibleTo($this->user())->where('is_active', true)->whereKey($val)->exists()) {
                        $fail('Akun user internal aktif tidak ditemukan.');
                    }
                },
            ];
        }

        return $rules;
    }
}
