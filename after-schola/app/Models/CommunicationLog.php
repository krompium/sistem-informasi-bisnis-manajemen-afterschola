<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommunicationLog extends Model
{
    protected $fillable = [
        'branch_id', 'user_id', 'channel', 'provider', 'event', 'recipient',
        'template_name', 'subject', 'body_preview', 'status', 'external_message_id',
        'error_message', 'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAllBranches()) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->whereNull('communication_logs.branch_id')->orWhereIn('communication_logs.branch_id', $user->accessibleBranchIds()));
    }
}
