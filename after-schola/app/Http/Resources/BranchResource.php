<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class BranchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'address' => $this->address,
            'photo_url' => $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null,
            'maps_url' => $this->maps_url,
            'operating_hours' => $this->operating_hours,
            'whatsapp_number' => $this->whatsapp_number,
            'is_active' => $this->is_active,
        ];
    }
}
