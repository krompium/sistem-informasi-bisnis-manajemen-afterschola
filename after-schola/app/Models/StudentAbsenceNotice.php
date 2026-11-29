<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentAbsenceNotice extends Model
{
    public const REASON_TYPES = ['sakit', 'izin', 'acara_keluarga', 'lainnya'];

    protected $fillable = [
        'class_session_id', 'student_id', 'parent_id', 'reason_type', 'reason',
        'status', 'acknowledged_by', 'acknowledged_at',
    ];

    protected function casts(): array
    {
        return ['acknowledged_at' => 'datetime'];
    }

    public function classSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_id');
    }
}
