<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class ProgramResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'jenjang' => $this->jenjang,
            'cluster' => $this->cluster,
            'age_range' => $this->age_range,
            'tipe' => $this->tipe,
            'description' => $this->description,
            'cover_image_url' => $this->cover_image_path ? Storage::disk('public')->url($this->cover_image_path) : null,
            'syllabus_pdf_url' => $this->syllabus_pdf_path ? Storage::disk('public')->url($this->syllabus_pdf_path) : null,
            'promo_video_url' => $this->promo_video_url,
            'price' => $this->price,
            'sessions_quota' => (int) ($this->sessions_quota ?? 8),
            'duration_minutes' => (int) ($this->duration_minutes ?? 90),
            'tools_used' => $this->tools_used,
            'capstone_project' => $this->capstone_project,
            'is_active' => $this->is_active,
            'levels' => ProgramLevelResource::collection($this->whenLoaded('levels')),
            'rubric_criteria' => RubricCriterionResource::collection($this->whenLoaded('rubricCriteria')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
