<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class StaffAttendanceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tz = config('app.display_timezone');

        return [
            'id' => $this->id,
            'employee_profile_id' => $this->employee_profile_id,
            'date' => $this->date?->toDateString(),
            'work_mode' => $this->work_mode,
            'clock_in_at' => $this->clock_in_at?->copy()->setTimezone($tz)->format('H:i'),
            'clock_out_at' => $this->clock_out_at?->copy()->setTimezone($tz)->format('H:i'),
            'status' => $this->status,
            'late_minutes' => (int) $this->late_minutes,
            'clock_in_photo_url' => $this->clock_in_photo_path ? Storage::disk('public')->url($this->clock_in_photo_path) : null,
            'clock_out_photo_url' => $this->clock_out_photo_path ? Storage::disk('public')->url($this->clock_out_photo_path) : null,
            'clock_in_lat' => $this->clock_in_lat,
            'clock_in_lng' => $this->clock_in_lng,
            'clock_in_distance_meters' => $this->clock_in_distance_meters,
            'is_outside_geofence' => (bool) $this->is_outside_geofence,
            'note' => $this->note,
            'branch' => $this->whenLoaded('branch', fn () => ['id' => $this->branch->id, 'name' => $this->branch->name]),
            'shift' => $this->whenLoaded('workShift', fn () => $this->workShift ? [
                'id' => $this->workShift->id,
                'name' => $this->workShift->name,
                'start_time' => substr((string) $this->workShift->start_time, 0, 5),
                'end_time' => substr((string) $this->workShift->end_time, 0, 5),
            ] : null),
            'employee' => $this->whenLoaded('employeeProfile', fn () => [
                'id' => $this->employeeProfile->id,
                'employee_code' => $this->employeeProfile->employee_code,
                'name' => $this->employeeProfile->relationLoaded('user') ? $this->employeeProfile->user?->name : null,
                'department' => $this->employeeProfile->relationLoaded('department') ? $this->employeeProfile->department?->name : null,
            ]),
        ];
    }
}
