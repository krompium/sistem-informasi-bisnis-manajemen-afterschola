<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reimbursement extends Model
{
    public const CATEGORIES = ['transport', 'internet', 'alat_mengajar', 'operasional', 'lainnya'];

    public const STATUSES = ['pending', 'approved', 'rejected', 'paid', 'cancelled'];

    protected $fillable = [
        'employee_profile_id', 'category', 'expense_date', 'amount', 'description',
        'receipt_path', 'status', 'reviewed_by', 'reviewed_at', 'review_note', 'payroll_run_id',
    ];

    protected function casts(): array
    {
        return [
            'expense_date' => 'date',
            'amount' => 'float',
            'reviewed_at' => 'datetime',
        ];
    }

    public function employeeProfile(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAllBranches()) {
            return $query;
        }

        return $query->whereHas('employeeProfile', fn (Builder $q) => $q->whereIn('branch_id', $user->accessibleBranchIds()));
    }
}
