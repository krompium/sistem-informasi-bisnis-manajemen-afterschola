<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentGatewayTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_id' => $this->invoice_id,
            'payment_bundle_id' => $this->payment_bundle_id,
            'payment_id' => $this->payment_id,
            'provider' => $this->provider,
            'mode' => $this->mode,
            'is_mock' => $this->mode === 'mock',
            'order_id' => $this->order_id,
            'snap_token' => $this->snap_token,
            'redirect_url' => $this->redirect_url,
            'payment_type' => $this->payment_type,
            'channel_code' => $this->channel_code,
            'payment_code' => $this->payment_code,
            'gross_amount' => (float) $this->gross_amount,
            'transaction_status' => $this->transaction_status,
            'expires_at' => $this->expires_at?->toISOString(),
            'settled_at' => $this->settled_at?->toISOString(),
            'invoice_number' => $this->whenLoaded('invoice', fn () => $this->invoice?->number),
        ];
    }
}
