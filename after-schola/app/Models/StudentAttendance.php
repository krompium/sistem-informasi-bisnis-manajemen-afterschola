<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentAttendance extends Model
{
    public const STATUSES = ['hadir', 'izin', 'sakit', 'alpha'];

    protected $fillable = ['class_session_id', 'student_id', 'is_present', 'attendance_status', 'note'];

    protected function casts(): array
    {
        return [
            'is_present' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (StudentAttendance $att) {
            if ($att->isDirty('attendance_status') && in_array($att->attendance_status, self::STATUSES, true)) {
                $att->is_present = $att->attendance_status === 'hadir';
                return;
            }

            if ($att->is_present) {
                $att->attendance_status = 'hadir';
                return;
            }

            if (! $att->attendance_status || $att->attendance_status === 'hadir') {
                // Automatically honour parent absence notices as sakit/izin instead of alpha.
                $notice = StudentAbsenceNotice::where('class_session_id', $att->class_session_id)
                    ->where('student_id', $att->student_id)
                    ->first();
                if ($notice) {
                    $att->attendance_status = $notice->reason_type === 'sakit' ? 'sakit' : 'izin';
                } else {
                    $att->attendance_status = 'alpha';
                }
            }
        });
    }

    public function classSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
