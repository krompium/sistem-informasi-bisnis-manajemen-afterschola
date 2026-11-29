<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PayrollRunResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'branch' => $this->whenLoaded('branch', fn () => $this->branch ? ['id' => $this->branch->id, 'code' => $this->branch->code, 'name' => $this->branch->name] : null),
            'period_month' => $this->period_month,
            'run_type' => $this->run_type ?? 'regular',
            'period_start' => $this->period_start?->toDateString(),
            'period_end' => $this->period_end?->toDateString(),
            'status' => $this->status,
            'total_employees' => (int) $this->total_employees,
            'total_gross' => (float) $this->total_gross,
            'total_deductions' => (float) $this->total_deductions,
            'total_pph21' => (float) $this->total_pph21,
            'total_bpjs_company' => (float) $this->total_bpjs_company,
            'total_net' => (float) $this->total_net,
            'generated_by' => $this->whenLoaded('generator', fn () => $this->generator?->name),
            'finalized_by' => $this->whenLoaded('finalizer', fn () => $this->finalizer?->name),
            'finalized_at' => $this->finalized_at?->toISOString(),
            'paid_at' => $this->paid_at?->toISOString(),
            'notes' => $this->notes,
            'items' => PayrollItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
