<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Keanggotaan siswa di sebuah kelas reguler (PRD "enrollment"). Beda dari EnrollmentDecision (keputusan trial). */
class Enrollment extends Model
{
    protected $fillable = ['class_group_id', 'student_id', 'start_date', 'end_date', 'status', 'sessions_quota', 'sessions_used', 'quota_alerted_at', 'level_override_reason'];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'sessions_quota' => 'integer',
            'sessions_used' => 'integer',
            'quota_alerted_at' => 'datetime',
        ];
    }

    public function classGroup(): BelongsTo
    {
        return $this->belongsTo(ClassGroup::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** Enrollment yang mencakup tanggal tertentu (BR-14): sudah mulai, dan belum berakhir atau masih aktif tanpa tanggal akhir. */
    public function scopeActiveOn(Builder $query, \DateTimeInterface|string $date): Builder
    {
        $date = $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : $date;

        return $query->whereDate('start_date', '<=', $date)
            ->where(fn (Builder $q) => $q->whereDate('end_date', '>=', $date)
                ->orWhere(fn (Builder $open) => $open->whereNull('end_date')->where('status', 'aktif')));
    }

    /** Versi PHP dari scopeActiveOn (untuk rekap yang dihitung di memori). Keduanya harus sama; dijaga test roster dan rekap. */
    public function coversDate(\DateTimeInterface|string $date): bool
    {
        $date = $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : $date;

        return $this->start_date->toDateString() <= $date
            && ($this->end_date ? $this->end_date->toDateString() >= $date : $this->status === 'aktif');
    }

    /** Enrollment di kelas yang boleh dilihat user (cabang untuk staf, penugasan untuk trainer). */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->whereHas('classGroup', fn (Builder $group) => $group->visibleTo($user));
    }
}
