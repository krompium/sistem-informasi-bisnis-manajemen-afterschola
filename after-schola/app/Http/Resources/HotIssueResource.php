<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HotIssueResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tz = config('app.display_timezone', 'Asia/Jakarta');

        return [
            'id' => $this->id,
            'title' => $this->title,
            'message' => $this->message,
            'severity' => $this->severity,
            'is_active' => $this->is_active,
            'expires_at' => $this->expires_at?->copy()->setTimezone($tz)->toDateString(),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator?->name),
            'created_at' => $this->created_at,
        ];
    }
}
