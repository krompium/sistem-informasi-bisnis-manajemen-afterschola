<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class EmployeeProfile extends Model
{
    public const TYPES = ['pkwt', 'pkwtt', 'mitra_trainer'];

    public const STATUSES = ['aktif', 'probation', 'cuti_panjang', 'resign', 'terminated'];

    public const PTKP_STATUSES = ['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3'];

    protected $fillable = [
        'user_id', 'branch_id', 'department_id', 'job_position_id', 'work_shift_id', 'manager_id',
        'employee_code', 'employment_type', 'employment_status', 'join_date', 'end_date',
        'nik', 'npwp', 'ptkp_status', 'bank_name', 'bank_account_number', 'bank_account_holder',
        'emergency_contact_name', 'emergency_contact_phone', 'address',
    ];

    protected function casts(): array
    {
        return [
            'join_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function jobPosition(): BelongsTo
    {
        return $this->belongsTo(JobPosition::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(EmploymentContract::class)->orderByDesc('start_date')->orderByDesc('id');
    }

    public function activeContract(): HasOne
    {
        return $this->hasOne(EmploymentContract::class)->where('status', 'active')->orderByDesc('start_date')->orderByDesc('id');
    }

    public function workShift(): BelongsTo
    {
        return $this->belongsTo(WorkShift::class);
    }

    public function staffAttendances(): HasMany
    {
        return $this->hasMany(StaffAttendance::class)->orderByDesc('date');
    }

    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class)->latest('id');
    }

    public function overtimeRequests(): HasMany
    {
        return $this->hasMany(OvertimeRequest::class)->latest('id');
    }

    public function salaryStructure(): HasOne
    {
        return $this->hasOne(SalaryStructure::class);
    }

    public function reimbursements(): HasMany
    {
        return $this->hasMany(Reimbursement::class)->latest('id');
    }

    public function payrollItems(): HasMany
    {
        return $this->hasMany(PayrollItem::class)->latest('id');
    }

    public function performanceReviews(): HasMany
    {
        return $this->hasMany(PerformanceReview::class)->latest('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class)->latest('id');
    }

    /** Branch isolation scope: HQ sees all, branch-scoped staff only see own branches. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAllBranches()) {
            return $query;
        }

        return $query->whereIn('employee_profiles.branch_id', $user->accessibleBranchIds());
    }
}
