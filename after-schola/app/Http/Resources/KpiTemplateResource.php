<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class KpiTemplateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'department_id' => $this->department_id,
            'job_position_id' => $this->job_position_id,
            'department' => $this->whenLoaded('department', fn () => $this->department ? ['id' => $this->department->id, 'name' => $this->department->name] : null),
            'job_position' => $this->whenLoaded('jobPosition', fn () => $this->jobPosition ? ['id' => $this->jobPosition->id, 'title' => $this->jobPosition->title] : null),
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'weight_percent' => (int) $this->weight_percent,
            'max_score' => (int) $this->max_score,
            'metric_source' => $this->metric_source,
            'is_active' => (bool) $this->is_active,
        ];
    }
}
