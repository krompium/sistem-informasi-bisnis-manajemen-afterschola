<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MakeupClassCredit extends Model
{
    public const STATUSES = ['available', 'scheduled', 'used', 'expired'];

    protected $fillable = [
        'student_id', 'branch_id', 'source_session_id', 'absence_notice_id',
        'makeup_session_id', 'status', 'expires_at', 'notes', 'scheduled_by',
    ];

    protected function casts(): array
    {
        return ['expires_at' => 'date'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function sourceSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'source_session_id');
    }

    public function makeupSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'makeup_session_id');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAllBranches()) {
            return $query;
        }

        return $query->whereIn('makeup_class_credits.branch_id', $user->accessibleBranchIds());
    }
}
