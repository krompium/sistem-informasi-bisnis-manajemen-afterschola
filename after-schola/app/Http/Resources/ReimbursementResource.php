<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReimbursementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_profile_id' => $this->employee_profile_id,
            'category' => $this->category,
            'expense_date' => $this->expense_date?->toDateString(),
            'amount' => (float) $this->amount,
            'description' => $this->description,
            'has_receipt' => (bool) $this->receipt_path,
            'status' => $this->status,
            'payroll_run_id' => $this->payroll_run_id,
            'reviewed_by' => $this->whenLoaded('reviewer', fn () => $this->reviewer?->name),
            'reviewed_at' => $this->reviewed_at?->toISOString(),
            'review_note' => $this->review_note,
            'employee' => $this->whenLoaded('employeeProfile', fn () => [
                'id' => $this->employeeProfile->id,
                'employee_code' => $this->employeeProfile->employee_code,
                'name' => $this->employeeProfile->relationLoaded('user') ? $this->employeeProfile->user?->name : null,
                'branch' => $this->employeeProfile->relationLoaded('branch') ? $this->employeeProfile->branch?->name : null,
            ]),
        ];
    }
}
