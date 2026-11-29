<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalaryStructureResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_profile_id' => $this->employee_profile_id,
            'base_salary' => (float) $this->base_salary,
            'fixed_allowance' => (float) $this->fixed_allowance,
            'transport_allowance' => (float) $this->transport_allowance,
            'meal_allowance' => (float) $this->meal_allowance,
            'session_rate_utama' => (float) $this->session_rate_utama,
            'session_rate_asisten' => (float) $this->session_rate_asisten,
            'session_rate_pengganti' => (float) $this->session_rate_pengganti,
            'overtime_hourly_rate' => $this->overtime_hourly_rate !== null ? (float) $this->overtime_hourly_rate : null,
            'bpjs_kesehatan_enrolled' => (bool) $this->bpjs_kesehatan_enrolled,
            'bpjs_tk_enrolled' => (bool) $this->bpjs_tk_enrolled,
            'jkk_rate_percent' => (float) $this->jkk_rate_percent,
            'effective_date' => $this->effective_date?->toDateString(),
            'employee' => $this->whenLoaded('employeeProfile', fn () => [
                'id' => $this->employeeProfile->id,
                'employee_code' => $this->employeeProfile->employee_code,
                'employment_type' => $this->employeeProfile->employment_type,
                'ptkp_status' => $this->employeeProfile->ptkp_status,
                'name' => $this->employeeProfile->relationLoaded('user') ? $this->employeeProfile->user?->name : null,
                'branch' => $this->employeeProfile->relationLoaded('branch') ? $this->employeeProfile->branch?->name : null,
                'department' => $this->employeeProfile->relationLoaded('department') ? $this->employeeProfile->department?->name : null,
            ]),
        ];
    }
}
