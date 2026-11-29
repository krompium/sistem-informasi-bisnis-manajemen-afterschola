<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobPosting extends Model
{
    public const WORK_MODES = ['onsite', 'hybrid', 'remote'];

    public const STATUSES = ['draft', 'published', 'closed'];

    protected $fillable = [
        'branch_id', 'department_id', 'job_position_id', 'slug', 'title',
        'employment_type', 'work_mode', 'salary_min', 'salary_max', 'quota',
        'description', 'requirements', 'benefits', 'status', 'published_at', 'closes_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'salary_min' => 'float',
            'salary_max' => 'float',
            'quota' => 'integer',
            'published_at' => 'datetime',
            'closes_at' => 'date',
        ];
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class)->latest('id');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAllBranches()) {
            return $query;
        }

        return $query->whereIn('job_postings.branch_id', $user->accessibleBranchIds());
    }

    /** Publicly open vacancies (published and not past closing date). */
    public function scopePubliclyOpen(Builder $query): Builder
    {
        $today = now(config('app.display_timezone'))->toDateString();

        return $query->where('status', 'published')
            ->where(fn (Builder $q) => $q->whereNull('closes_at')->orWhereDate('closes_at', '>=', $today));
    }
}
