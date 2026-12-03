<?php

namespace App\Http\Resources;

use App\Models\Registration;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Official registration form in Parent Portal — exposes complete student safety & device readiness fields (M-11).
 *
 * @mixin Registration
 */
class ParentRegistrationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'status' => $this->exists ? $this->status : 'belum_diisi',
            'editable' => ! $this->exists || in_array($this->status, ['draft', 'perlu_revisi'], true),
            'revision_note' => $this->revision_note,
            'form' => [
                'student_name' => $this->student_name,
                'nickname' => $this->nickname,
                'birth_date' => $this->birth_date?->toDateString(),
                'gender' => $this->gender,
                'origin_school' => $this->origin_school,
                'origin_class' => $this->origin_class,
                'program_id' => $this->program_id,
                'parent_name' => $this->parent_name,
                'parent_phone' => $this->parent_phone,
                'parent_email' => $this->parent_email,
                'parent_address' => $this->parent_address,
                'emergency_contact_name' => $this->emergency_contact_name,
                'emergency_contact_phone' => $this->emergency_contact_phone,
                'medical_notes' => $this->medical_notes,
                'device_readiness' => $this->device_readiness,
                'portfolio_consent' => (bool) $this->portfolio_consent,
            ],
        ];
    }
}
