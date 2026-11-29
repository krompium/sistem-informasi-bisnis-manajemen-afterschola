<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeaveBalanceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_profile_id' => $this->employee_profile_id,
            'leave_type_id' => $this->leave_type_id,
            'year' => (int) $this->year,
            'allocated_days' => (float) $this->allocated_days,
            'used_days' => (float) $this->used_days,
            'remaining_days' => $this->remainingDays(),
            'leave_type' => $this->whenLoaded('leaveType', fn () => [
                'id' => $this->leaveType->id,
                'code' => $this->leaveType->code,
                'name' => $this->leaveType->name,
                'is_paid' => (bool) $this->leaveType->is_paid,
            ]),
        ];
    }
}
