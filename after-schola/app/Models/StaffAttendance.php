<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffAttendance extends Model
{
    public const WORK_MODES = ['onsite', 'wfh', 'dinas_luar'];

    public const STATUSES = ['hadir', 'terlambat', 'izin', 'sakit', 'cuti', 'alpha'];

    protected $fillable = [
        'employee_profile_id', 'branch_id', 'work_shift_id', 'date', 'work_mode',
        'clock_in_at', 'clock_out_at', 'status', 'late_minutes',
        'clock_in_photo_path', 'clock_out_photo_path',
        'clock_in_lat', 'clock_in_lng', 'clock_in_distance_meters',
        'clock_out_lat', 'clock_out_lng', 'is_outside_geofence', 'note',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'clock_in_at' => 'datetime',
            'clock_out_at' => 'datetime',
            'late_minutes' => 'integer',
            'clock_in_lat' => 'float',
            'clock_in_lng' => 'float',
            'clock_in_distance_meters' => 'integer',
            'clock_out_lat' => 'float',
            'clock_out_lng' => 'float',
            'is_outside_geofence' => 'boolean',
        ];
    }

    public function employeeProfile(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function workShift(): BelongsTo
    {
        return $this->belongsTo(WorkShift::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAllBranches()) {
            return $query;
        }

        return $query->whereIn('staff_attendances.branch_id', $user->accessibleBranchIds());
    }
}
