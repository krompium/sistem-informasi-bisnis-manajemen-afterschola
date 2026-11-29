<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KpiTemplate extends Model
{
    public const METRIC_SOURCES = ['manual', 'trainer_punctuality', 'student_attendance', 'report_timeliness', 'staff_attendance'];

    protected $fillable = [
        'department_id', 'job_position_id', 'code', 'name', 'description',
        'weight_percent', 'max_score', 'metric_source', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'weight_percent' => 'integer',
            'max_score' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function jobPosition(): BelongsTo
    {
        return $this->belongsTo(JobPosition::class);
    }
}
