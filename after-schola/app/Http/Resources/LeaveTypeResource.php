<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeaveTypeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'default_annual_quota' => (int) $this->default_annual_quota,
            'is_paid' => (bool) $this->is_paid,
            'requires_attachment' => (bool) $this->requires_attachment,
            'is_active' => (bool) $this->is_active,
        ];
    }
}
