<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeaveRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_profile_id' => $this->employee_profile_id,
            'leave_type_id' => $this->leave_type_id,
            'leave_type' => $this->whenLoaded('leaveType', fn () => [
                'id' => $this->leaveType->id,
                'code' => $this->leaveType->code,
                'name' => $this->leaveType->name,
                'is_paid' => (bool) $this->leaveType->is_paid,
            ]),
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'days_count' => (float) $this->days_count,
            'reason' => $this->reason,
            'has_attachment' => (bool) $this->attachment_path,
            'status' => $this->status,
            'has_session_conflict' => (bool) $this->has_session_conflict,
            'conflict_sessions_count' => (int) $this->conflict_sessions_count,
            'conflict_sessions' => $this->when(isset($this->conflict_sessions), fn () => $this->conflict_sessions),
            'reviewed_by' => $this->whenLoaded('reviewer', fn () => $this->reviewer?->name),
            'reviewed_at' => $this->reviewed_at?->toISOString(),
            'review_note' => $this->review_note,
            'employee' => $this->whenLoaded('employeeProfile', fn () => [
                'id' => $this->employeeProfile->id,
                'employee_code' => $this->employeeProfile->employee_code,
                'name' => $this->employeeProfile->relationLoaded('user') ? $this->employeeProfile->user?->name : null,
                'branch' => $this->employeeProfile->relationLoaded('branch') ? $this->employeeProfile->branch?->name : null,
                'department' => $this->employeeProfile->relationLoaded('department') ? $this->employeeProfile->department?->name : null,
            ]),
        ];
    }
}
