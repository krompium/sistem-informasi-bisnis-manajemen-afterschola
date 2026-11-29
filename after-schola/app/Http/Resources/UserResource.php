<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
			'phone' => $this->phone,
            'external_ref' => $this->external_ref,
            'is_active' => $this->is_active,
            'branch_scope' => $this->branch_scope,
            'branches' => BranchResource::collection($this->whenLoaded('branches')),
            'roles' => $this->getRoleNames(),
            'permissions' => $this->getAllPermissions()->pluck('name'),
            // Permission fungsi yang diberikan langsung ke user ini (bukan dari role).
            'direct_permissions' => $this->getDirectPermissions()->pluck('name')->values(),
            'assigned_schools' => SchoolResource::collection($this->whenLoaded('assignedSchools')),
        ];
    }
}
