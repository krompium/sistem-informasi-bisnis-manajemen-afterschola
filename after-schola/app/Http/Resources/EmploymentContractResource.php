<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmploymentContractResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $today = now(config('app.display_timezone'))->startOfDay();
        $daysRemaining = $this->end_date ? (int) $today->diffInDays($this->end_date->copy()->startOfDay(), false) : null;

        return [
            'id' => $this->id,
            'employee_profile_id' => $this->employee_profile_id,
            'contract_number' => $this->contract_number,
            'contract_type' => $this->contract_type,
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'days_remaining' => $daysRemaining,
            'base_salary' => (float) $this->base_salary,
            'status' => $this->status,
            'has_document' => (bool) $this->document_path,
            'notes' => $this->notes,
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator?->name),
            'employee' => $this->whenLoaded('employeeProfile', fn () => [
                'id' => $this->employeeProfile->id,
                'employee_code' => $this->employeeProfile->employee_code,
                'name' => $this->employeeProfile->relationLoaded('user') ? $this->employeeProfile->user?->name : null,
                'branch' => $this->employeeProfile->relationLoaded('branch') ? $this->employeeProfile->branch?->name : null,
                'department' => $this->employeeProfile->relationLoaded('department') ? $this->employeeProfile->department?->name : null,
                'position' => $this->employeeProfile->relationLoaded('jobPosition') ? $this->employeeProfile->jobPosition?->title : null,
            ]),
        ];
    }
}
