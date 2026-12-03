<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Trial slot + participants + evaluation status for Trainers (includes birth_date, education_level & origin_class — M-33).
 */
class EvaluableSlotResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'starts_at' => $this->starts_at->toIso8601String(),
            'branch' => ['id' => $this->branch->id, 'name' => $this->branch->name],
            'program' => [
                'id' => $this->program->id,
                'name' => $this->program->name,
                'levels' => $this->program->levels->map(fn ($level) => ['id' => $level->id, 'name' => $level->name])->values(),
            ],
            'participants' => $this->leads->map(fn ($lead) => [
                'lead_id' => $lead->id,
                'name' => $lead->name,
                'birth_date' => $lead->birth_date?->toDateString(),
                'education_level' => $lead->education_level,
                'origin_class' => $lead->origin_class,
                'origin_school' => $lead->origin_school,
                'evaluation_id' => $lead->trialEvaluation?->id,
                'attendance' => $lead->trialEvaluation?->attendance,
            ])->values(),
        ];
    }
}
