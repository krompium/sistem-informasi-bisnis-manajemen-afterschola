<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Audit trail record for sensitive financial, payroll, RBAC, and session-unlock actions (SYS-06). */
class ActivityLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'branch_id', 'actor_id', 'action', 'subject_type', 'subject_id',
        'summary', 'ip_address', 'user_agent', 'created_at',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAllBranches()) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->whereNull('activity_logs.branch_id')->orWhereIn('activity_logs.branch_id', $user->accessibleBranchIds()));
    }
}
