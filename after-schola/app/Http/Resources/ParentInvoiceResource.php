<?php

namespace App\Http\Resources;

use App\Models\Invoice;
use App\Models\PaymentGatewayTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Parent Portal Invoice Resource with mutual-exclusion flags across BOTH single and bundled Midtrans transactions.
 *
 * @mixin Invoice
 */
class ParentInvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $paidAmount = (float) $this->payments->where('status', 'confirmed')->sum('amount');
        $remainingAmount = max(0.0, round((float) $this->amount - $paidAmount, 2));
        $pendingManual = $this->payments->firstWhere('status', 'pending');

        $activeGatewayTx = null;
        if ($this->relationLoaded('gatewayTransactions')) {
            $activeGatewayTx = $this->gatewayTransactions->first(function ($tx) {
                return $tx->transaction_status === 'pending'
                    && ($tx->expires_at === null || $tx->expires_at->isFuture());
            });
        } else {
            $activeGatewayTx = $this->gatewayTransactions()
                ->where('transaction_status', 'pending')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->latest('id')
                ->first();
        }

        // Bug #1 fix: Also detect an active pending Midtrans transaction attached via payment_bundle_id.
        if (! $activeGatewayTx && $this->payment_bundle_id) {
            $activeGatewayTx = PaymentGatewayTransaction::where('payment_bundle_id', $this->payment_bundle_id)
                ->where('transaction_status', 'pending')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->latest('id')
                ->first();
        }

        $hasPendingManual = $pendingManual !== null;
        $hasPendingGateway = $activeGatewayTx !== null;
        $isUnpaid = $this->status === 'unpaid';

        return [
            ...(new InvoiceResource($this->resource))->toArray($request),
            'payment_bundle_id' => $this->payment_bundle_id,
            'paid_amount' => $paidAmount,
            'remaining_amount' => $remainingAmount,
            'has_pending_manual' => $hasPendingManual,
            'pending_manual_payment_id' => $pendingManual?->id,
            'has_pending_gateway' => $hasPendingGateway,
            'active_gateway_tx' => $activeGatewayTx ? (new PaymentGatewayTransactionResource($activeGatewayTx))->resolve() : null,
            'can_pay' => $isUnpaid && ! $hasPendingManual,
            'can_pay_midtrans' => $isUnpaid && ! $hasPendingManual,
            'can_pay_manual' => $isUnpaid && ! $hasPendingManual && ! $hasPendingGateway,
            'can_edit_voucher' => $isUnpaid && ! $hasPendingManual && ! $hasPendingGateway && $paidAmount <= 0,
            'receipt_available' => in_array($this->status, ['paid', 'refunded'], true),
        ];
    }
}
