<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmploymentContract extends Model
{
    public const TYPES = ['pkwt', 'pkwtt', 'mitra_trainer', 'addendum'];

    public const STATUSES = ['draft', 'active', 'expired', 'terminated'];

    protected $fillable = [
        'employee_profile_id', 'contract_number', 'contract_type',
        'start_date', 'end_date', 'base_salary', 'status', 'document_path', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'base_salary' => 'decimal:2',
        ];
    }

    public function employeeProfile(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAllBranches()) {
            return $query;
        }

        return $query->whereHas('employeeProfile', fn (Builder $q) => $q->whereIn('branch_id', $user->accessibleBranchIds()));
    }

    /** Active contracts expiring between today and today + N days (display timezone). */
    public function scopeExpiringWithin(Builder $query, int $days = 30): Builder
    {
        $today = now(config('app.display_timezone'))->toDateString();
        $limit = now(config('app.display_timezone'))->addDays($days)->toDateString();

        return $query->where('status', 'active')
            ->whereNotNull('end_date')
            ->whereDate('end_date', '>=', $today)
            ->whereDate('end_date', '<=', $limit);
    }
}
