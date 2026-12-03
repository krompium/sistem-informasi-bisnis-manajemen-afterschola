<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Public trial slot card: includes program, branch, trainer name (M-35), start timestamp & remaining seats. */
class PublicTrialSlotResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'program' => ['id' => $this->program->id, 'name' => $this->program->name, 'jenjang' => $this->program->jenjang],
            'branch' => ['id' => $this->branch->id, 'name' => $this->branch->name],
            'trainer' => $this->trainer ? ['id' => $this->trainer->id, 'name' => $this->trainer->name] : null,
            'starts_at' => $this->starts_at->toIso8601String(),
            'remaining' => max(0, $this->capacity - $this->leads_count),
        ];
    }
}
