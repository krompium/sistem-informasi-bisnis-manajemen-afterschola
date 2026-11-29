<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'work_shift_id' => $this->work_shift_id,
            'employee_code' => $this->employee_code,
            'employment_type' => $this->employment_type,
            'employment_status' => $this->employment_status,
            'join_date' => $this->join_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'nik' => $this->nik,
            'npwp' => $this->npwp,
            'ptkp_status' => $this->ptkp_status,
            'bank_name' => $this->bank_name,
            'bank_account_number' => $this->bank_account_number,
            'bank_account_holder' => $this->bank_account_holder,
            'emergency_contact_name' => $this->emergency_contact_name,
            'emergency_contact_phone' => $this->emergency_contact_phone,
            'address' => $this->address,
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'phone' => $this->user->phone,
                'is_active' => (bool) $this->user->is_active,
            ]),
            'branch' => $this->whenLoaded('branch', fn () => [
                'id' => $this->branch->id,
                'code' => $this->branch->code,
                'name' => $this->branch->name,
            ]),
            'department' => $this->whenLoaded('department', fn () => $this->department ? [
                'id' => $this->department->id,
                'code' => $this->department->code,
                'name' => $this->department->name,
            ] : null),
            'job_position' => $this->whenLoaded('jobPosition', fn () => $this->jobPosition ? [
                'id' => $this->jobPosition->id,
                'code' => $this->jobPosition->code,
                'title' => $this->jobPosition->title,
                'level' => $this->jobPosition->level,
            ] : null),
            'work_shift' => $this->whenLoaded('workShift', fn () => $this->workShift ? [
                'id' => $this->workShift->id,
                'code' => $this->workShift->code,
                'name' => $this->workShift->name,
                'start_time' => substr((string) $this->workShift->start_time, 0, 5),
                'end_time' => substr((string) $this->workShift->end_time, 0, 5),
            ] : null),
            'manager' => $this->whenLoaded('manager', fn () => $this->manager ? [
                'id' => $this->manager->id,
                'name' => $this->manager->name,
            ] : null),
            'active_contract' => new EmploymentContractResource($this->whenLoaded('activeContract')),
            'contracts' => EmploymentContractResource::collection($this->whenLoaded('contracts')),
            'documents' => EmployeeDocumentResource::collection($this->whenLoaded('documents')),
        ];
    }
}
