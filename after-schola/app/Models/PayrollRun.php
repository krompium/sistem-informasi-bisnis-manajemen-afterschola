<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends Model
{
    public const STATUSES = ['draft', 'finalized', 'paid'];

    public const RUN_TYPES = ['regular', 'december_reconciliation', 'thr'];

    protected $fillable = [
        'branch_id', 'period_month', 'run_type', 'period_start', 'period_end', 'status',
        'total_employees', 'total_gross', 'total_deductions', 'total_pph21',
        'total_bpjs_company', 'total_net', 'generated_by', 'finalized_by',
        'finalized_at', 'paid_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'total_employees' => 'integer',
            'total_gross' => 'float',
            'total_deductions' => 'float',
            'total_pph21' => 'float',
            'total_bpjs_company' => 'float',
            'total_net' => 'float',
            'finalized_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function finalizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class)->orderBy('employee_code');
    }

    public function reimbursements(): HasMany
    {
        return $this->hasMany(Reimbursement::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAllBranches()) {
            return $query;
        }

        return $query->whereIn('payroll_runs.branch_id', $user->accessibleBranchIds());
    }

    /** Recalculate header aggregates from child payroll items. */
    public function recalculateTotals(): void
    {
        $items = $this->items()->get();
        $this->update([
            'total_employees' => $items->count(),
            'total_gross' => round((float) $items->sum('gross_income'), 2),
            'total_deductions' => round((float) $items->sum('total_deductions'), 2),
            'total_pph21' => round((float) $items->sum('pph21_amount'), 2),
            'total_bpjs_company' => round((float) $items->sum(fn (PayrollItem $i) => $i->bpjsCompanyTotal()), 2),
            'total_net' => round((float) $items->sum('net_salary'), 2),
        ]);
    }
}
