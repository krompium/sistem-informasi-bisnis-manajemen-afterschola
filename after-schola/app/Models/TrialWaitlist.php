<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrialWaitlist extends Model
{
    public const STATUSES = ['waiting', 'contacted', 'converted', 'cancelled'];

    protected $fillable = [
        'program_id', 'branch_id', 'trial_slot_id', 'child_name', 'education_level', 'origin_school',
        'parent_name', 'parent_email', 'parent_phone', 'preferred_schedule', 'status', 'notified_at', 'notes',
    ];

    protected function casts(): array
    {
        return ['notified_at' => 'datetime'];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function trialSlot(): BelongsTo
    {
        return $this->belongsTo(TrialSlot::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAllBranches()) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->whereNull('trial_waitlists.branch_id')->orWhereIn('trial_waitlists.branch_id', $user->accessibleBranchIds()));
    }
}
