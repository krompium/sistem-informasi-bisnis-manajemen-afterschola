<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Lead extends Model
{
    public const MAX_RESCHEDULES = 2;

    public const STATUS_LABELS = [
        'leads' => 'Belum dijadwalkan',
        'trial_scheduled' => 'Trial terjadwal',
        'not_continued' => 'Tidak lanjut',
    ];

    protected $fillable = [
        'name', 'birth_date', 'gender', 'education_level', 'origin_class', 'origin_school', 'parent_email',
        'program_id', 'branch_id', 'parent_id', 'trial_slot_id',
        'reschedule_count', 'rescheduled_at', 'status', 'note', 'consented_at',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'consented_at' => 'datetime',
            'reschedule_count' => 'integer',
            'rescheduled_at' => 'datetime',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->hasAllBranches() ? $query : $query->whereIn('leads.branch_id', $user->accessibleBranchIds());
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['branch_id'] ?? null, fn (Builder $q, $id) => $q->where('leads.branch_id', $id))
            ->when($filters['program_id'] ?? null, fn (Builder $q, $id) => $q->where('leads.program_id', $id))
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where('leads.status', $status));
    }

    public function trialSlot(): BelongsTo
    {
        return $this->belongsTo(TrialSlot::class);
    }

    public function trialEvaluation(): HasOne
    {
        return $this->hasOne(TrialEvaluation::class);
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class)->latest('id');
    }

    public function latestRegistration(): HasOne
    {
        return $this->hasOne(Registration::class)->latestOfMany();
    }
}
