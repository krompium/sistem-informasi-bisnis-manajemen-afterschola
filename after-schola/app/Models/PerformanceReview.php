<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PerformanceReview extends Model
{
    public const STATUSES = ['draft', 'finalized'];

    protected $fillable = [
        'employee_profile_id', 'branch_id', 'reviewer_id', 'period_label', 'period_start', 'period_end',
        'status', 'final_score', 'rating',
        'metric_trainer_sessions', 'metric_trainer_punctuality_pct', 'metric_student_attendance_pct',
        'metric_reports_published', 'metric_staff_attendance_days', 'metric_staff_punctuality_pct',
        'strengths', 'improvements', 'goals', 'finalized_at',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'final_score' => 'float',
            'metric_trainer_sessions' => 'integer',
            'metric_trainer_punctuality_pct' => 'float',
            'metric_student_attendance_pct' => 'float',
            'metric_reports_published' => 'integer',
            'metric_staff_attendance_days' => 'integer',
            'metric_staff_punctuality_pct' => 'float',
            'finalized_at' => 'datetime',
        ];
    }

    public static function ratingFor(float $score): string
    {
        if ($score >= 90) return 'outstanding';
        if ($score >= 80) return 'exceeds';
        if ($score >= 65) return 'meets';
        if ($score >= 50) return 'needs_improvement';

        return 'unsatisfactory';
    }

    public function employeeProfile(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function scores(): HasMany
    {
        return $this->hasMany(PerformanceReviewScore::class)->orderBy('id');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAllBranches()) {
            return $query;
        }

        return $query->whereIn('performance_reviews.branch_id', $user->accessibleBranchIds());
    }
}
