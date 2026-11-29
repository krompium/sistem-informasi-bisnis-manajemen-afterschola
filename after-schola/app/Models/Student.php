<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    protected $fillable = ['school_id', 'classroom_id', 'parent_id', 'branch_id', 'name', 'student_code', 'pin_hash', 'pin_enabled', 'origin_class', 'level', 'created_by'];

    protected $hidden = ['pin_hash'];

    protected function casts(): array
    {
        return ['pin_enabled' => 'boolean'];
    }

    public function ensureStudentCode(): string
    {
        if (! $this->student_code) {
            $code = 'AS-STD-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
            $this->update(['student_code' => $code]);
        }

        return $this->student_code;
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(StudentAttendance::class);
    }
}