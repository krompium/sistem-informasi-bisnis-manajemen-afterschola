<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommunicationLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'branch' => $this->whenLoaded('branch', fn () => $this->branch ? ['id' => $this->branch->id, 'name' => $this->branch->name] : null),
            'channel' => $this->channel,
            'provider' => $this->provider,
            'event' => $this->event,
            'recipient' => $this->recipient,
            'template_name' => $this->template_name,
            'subject' => $this->subject,
            'body_preview' => $this->body_preview,
            'status' => $this->status,
            'external_message_id' => $this->external_message_id,
            'error_message' => $this->error_message,
            'sent_at' => $this->sent_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
