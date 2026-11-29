<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JobPostingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title,
            'branch_id' => $this->branch_id,
            'department_id' => $this->department_id,
            'job_position_id' => $this->job_position_id,
            'branch' => $this->whenLoaded('branch', fn () => ['id' => $this->branch->id, 'code' => $this->branch->code, 'name' => $this->branch->name, 'address' => $this->branch->address]),
            'department' => $this->whenLoaded('department', fn () => $this->department ? ['id' => $this->department->id, 'name' => $this->department->name] : null),
            'job_position' => $this->whenLoaded('jobPosition', fn () => $this->jobPosition ? ['id' => $this->jobPosition->id, 'title' => $this->jobPosition->title, 'level' => $this->jobPosition->level] : null),
            'employment_type' => $this->employment_type,
            'work_mode' => $this->work_mode,
            'salary_min' => $this->salary_min !== null ? (float) $this->salary_min : null,
            'salary_max' => $this->salary_max !== null ? (float) $this->salary_max : null,
            'quota' => (int) $this->quota,
            'description' => $this->description,
            'requirements' => $this->requirements,
            'benefits' => $this->benefits,
            'status' => $this->status,
            'published_at' => $this->published_at?->toISOString(),
            'closes_at' => $this->closes_at?->toDateString(),
            'applications_count' => $this->whenCounted('applications'),
        ];
    }
}
