<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchoolPartnershipInquiry extends Model
{
    public const TYPES = ['ekstrakurikuler', 'intrakurikuler', 'lisensi_lms', 'workshop'];

    public const STATUSES = ['new', 'contacted', 'proposal_sent', 'won', 'lost'];

    protected $fillable = [
        'branch_id', 'school_name', 'city', 'education_level', 'contact_name', 'contact_role',
        'contact_email', 'contact_phone', 'partnership_type', 'estimated_students', 'notes',
        'status', 'internal_note', 'handled_by', 'handled_at',
    ];

    protected function casts(): array
    {
        return [
            'estimated_students' => 'integer',
            'handled_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAllBranches()) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->whereNull('school_partnership_inquiries.branch_id')->orWhereIn('school_partnership_inquiries.branch_id', $user->accessibleBranchIds()));
    }
}
