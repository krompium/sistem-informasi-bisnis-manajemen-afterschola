<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ModuleSubmission extends Model
{
    public const STATUSES = ['submitted', 'reviewed', 'needs_revision'];

    protected $fillable = [
        'learning_module_id', 'enrollment_id', 'student_id', 'submission_url',
        'attachment_path', 'student_note', 'status', 'score', 'trainer_feedback',
        'reviewed_by', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(LearningModule::class, 'learning_module_id');
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function attachmentUrl(): ?string
    {
        return $this->attachment_path ? Storage::disk('public')->url($this->attachment_path) : null;
    }

    public function scopeVisibleToStaff(Builder $query, User $user): Builder
    {
        if ($user->hasRole('management')) {
            return $user->hasAllBranches()
                ? $query
                : $query->whereHas('enrollment.classGroup', fn (Builder $g) => $g->whereIn('branch_id', $user->accessibleBranchIds()));
        }

        return $query->whereHas('enrollment.classGroup', fn (Builder $g) => $g->visibleTo($user));
    }
}
