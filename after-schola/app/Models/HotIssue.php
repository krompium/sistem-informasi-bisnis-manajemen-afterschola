<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HotIssue extends Model
{
    protected $fillable = ['title', 'message', 'severity', 'is_active', 'branch_id', 'created_by'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function dismissals(): HasMany
    {
        return $this->hasMany(HotIssueDismissal::class);
    }

    /**
     * Hot issue aktif yang BELUM ditutup oleh user tertentu — dasar popup setelah login.
     */
    public function scopeActiveAndUndismissedFor($query, int $userId)
    {
        return $query->where('is_active', true)
            ->whereDoesntHave('dismissals', function ($q) use ($userId) {
                $q->where('user_id', $userId);
            });
    }

    /** Hot issues visible to a user: global (null branch_id) plus branches relevant to the user. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAllBranches()) {
            return $query;
        }

        $branchIds = $user->accessibleBranchIds();

        if ($user->hasRole('parent')) {
            $parentBranches = Lead::where('parent_id', $user->id)->whereNotNull('branch_id')->pluck('branch_id')
                ->merge(Student::where('parent_id', $user->id)->whereNotNull('branch_id')->pluck('branch_id'))
                ->unique()
                ->all();
            $branchIds = array_values(array_unique(array_merge($branchIds, $parentBranches)));
        }

        return $query->where(function (Builder $q) use ($branchIds) {
            $q->whereNull('branch_id');
            if ($branchIds !== []) {
                $q->orWhereIn('branch_id', $branchIds);
            }
        });
    }

    /** Hot issues manageable by a staff user: all for HQ, only own branches for branch-scoped managers. */
    public function scopeManageableBy(Builder $query, User $user): Builder
    {
        if ($user->hasAllBranches()) {
            return $query;
        }

        return $query->whereIn('branch_id', $user->accessibleBranchIds());
    }
}
