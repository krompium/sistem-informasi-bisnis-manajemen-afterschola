<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalaryStructure extends Model
{
    protected $fillable = [
        'employee_profile_id', 'base_salary', 'fixed_allowance', 'transport_allowance', 'meal_allowance',
        'session_rate_utama', 'session_rate_asisten', 'session_rate_pengganti', 'overtime_hourly_rate',
        'bpjs_kesehatan_enrolled', 'bpjs_tk_enrolled', 'jkk_rate_percent', 'effective_date',
    ];

    protected function casts(): array
    {
        return [
            'base_salary' => 'float',
            'fixed_allowance' => 'float',
            'transport_allowance' => 'float',
            'meal_allowance' => 'float',
            'session_rate_utama' => 'float',
            'session_rate_asisten' => 'float',
            'session_rate_pengganti' => 'float',
            'overtime_hourly_rate' => 'float',
            'bpjs_kesehatan_enrolled' => 'boolean',
            'bpjs_tk_enrolled' => 'boolean',
            'jkk_rate_percent' => 'float',
            'effective_date' => 'date',
        ];
    }

    public function employeeProfile(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAllBranches()) {
            return $query;
        }

        return $query->whereHas('employeeProfile', fn (Builder $q) => $q->whereIn('branch_id', $user->accessibleBranchIds()));
    }
}
