<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobApplication extends Model
{
    public const STAGES = ['applied', 'screening', 'micro_teaching', 'interview', 'offer', 'hired', 'rejected'];

    protected $fillable = [
        'job_posting_id', 'branch_id', 'applicant_name', 'email', 'phone', 'education',
        'experience_years', 'portfolio_url', 'cover_letter', 'resume_path', 'stage',
        'rating', 'interview_at', 'notes', 'reviewed_by', 'hired_user_id', 'hired_employee_profile_id', 'hired_at',
    ];

    protected function casts(): array
    {
        return [
            'experience_years' => 'integer',
            'rating' => 'integer',
            'interview_at' => 'datetime',
            'hired_at' => 'datetime',
        ];
    }

    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function hiredUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hired_user_id');
    }

    public function hiredEmployeeProfile(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class, 'hired_employee_profile_id');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAllBranches()) {
            return $query;
        }

        return $query->whereIn('job_applications.branch_id', $user->accessibleBranchIds());
    }
}
