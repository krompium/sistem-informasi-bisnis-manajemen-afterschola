<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Eager load: registration.program, payments, and refunds when listing or showing invoices.
 */
class InvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $registration = $this->registration;

        return [
            'id' => $this->id,
            'number' => $this->number,
            'subtotal' => (float) ($this->subtotal ?? $this->amount),
            'discount_amount' => (float) ($this->discount_amount ?? 0),
            'voucher_code' => $this->voucher_code,
            'amount' => (float) $this->amount,
            'refunded_amount' => (float) ($this->refunded_amount ?? 0),
            'refunded_at' => $this->refunded_at?->toIso8601String(),
            'due_date' => $this->due_date?->toDateString(),
            'status' => $this->status,
            'issued_at' => $this->issued_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'void_reason' => $this->void_reason,
            'is_overdue' => $this->isOverdue(),
            'days_overdue' => $this->daysOverdue(),
            'registration_id' => $this->registration_id,
            'student_name' => $registration?->student_name,
            'parent_name' => $registration?->parent_name,
            'parent_phone' => $registration?->parent_phone,
            'program_name' => $registration?->program?->name,
            'payments' => PaymentResource::collection($this->whenLoaded('payments')),
            'refunds' => $this->whenLoaded('refunds', fn () => $this->refunds->map(fn ($rf) => [
                'id' => $rf->id,
                'amount' => (float) $rf->amount,
                'method' => $rf->method,
                'reference_no' => $rf->reference_no,
                'reason' => $rf->reason,
                'refunded_at' => $rf->refunded_at?->toIso8601String(),
            ])->values()),
        ];
    }
}
