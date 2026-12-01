<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ParentInvoiceResource;
use App\Http\Resources\PaymentGatewayTransactionResource;
use App\Http\Resources\PaymentResource;
use App\Models\Invoice;
use App\Models\PaymentGatewayTransaction;
use App\Models\PaymentSetting;
use App\Models\Voucher;
use App\Support\MidtransGateway;
use App\Support\PaymentRecorder;
use App\Support\ReceiptPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Portal Orang Tua (ORT-08, ORT-09 + Midtrans + Vouchers with pending-checkout protection).
 */
class ParentInvoiceController extends Controller
{
    public function index(Request $request)
    {
        $invoices = Invoice::ownedBy($request->user())->with('registration.program', 'payments')->latest('id')->get();
        $setting = PaymentSetting::current();

        return ParentInvoiceResource::collection($invoices)->additional(['meta' => [
            'payment_info' => ['instructions' => $setting->payment_instructions, 'bank_account' => $setting->bank_account],
            'gateway' => [
                'provider' => 'midtrans',
                'mode' => config('services.midtrans.mode', 'mock'),
                'client_key' => config('services.midtrans.client_key', ''),
                'is_production' => (bool) config('services.midtrans.is_production', false),
            ],
        ]]);
    }

    public function pay(Request $request, int $invoice, PaymentRecorder $recorder)
    {
        $invoice = $this->own($request, $invoice);
        $data = $request->validate([
            'proof' => ['required', 'image', 'mimes:jpeg,jpg,png', 'max:5120'],
            'paid_date' => ['nullable', 'date', 'before_or_equal:today'],
        ]);

        $payment = $recorder->record($invoice, 'transfer', $data['paid_date'] ?? now()->toDateString(), $request->file('proof'), $request->user());

        return (new PaymentResource($payment))->response()->setStatusCode(201);
    }

    public function checkout(Request $request, int $invoice, MidtransGateway $gateway)
    {
        $inv = $this->own($request, $invoice);
        $data = $request->validate([
            'channel' => ['required', Rule::in(PaymentGatewayTransaction::CHANNELS)],
        ]);

        $tx = $gateway->createCheckout($inv, $data['channel'], $request->user());

        return (new PaymentGatewayTransactionResource($tx))->response()->setStatusCode(201);
    }

    public function simulateCheckout(Request $request, int $invoice, PaymentGatewayTransaction $transaction, MidtransGateway $gateway)
    {
        if ($gateway->mode() !== 'mock') {
            abort(403, 'Simulasi pembayaran hanya tersedia pada mode mock.');
        }

        $inv = $this->own($request, $invoice);
        if ($transaction->invoice_id !== $inv->id) {
            abort(404);
        }
        if ($transaction->transaction_status !== 'pending') {
            throw ValidationException::withMessages(['transaction' => ['Transaksi simulasi ini sudah tidak aktif ('.$transaction->transaction_status.'). Buat checkout baru.']]);
        }

        $data = $request->validate([
            'outcome' => ['sometimes', Rule::in(['settlement', 'expire', 'deny'])],
        ]);
        $outcome = $data['outcome'] ?? 'settlement';
        $statusCode = $outcome === 'settlement' ? '200' : '202';
        $grossStr = number_format((float) $transaction->gross_amount, 2, '.', '');

        $updated = $gateway->handleWebhook([
            'order_id' => $transaction->order_id,
            'status_code' => $statusCode,
            'gross_amount' => $grossStr,
            'signature_key' => $gateway->signature($transaction->order_id, $statusCode, $grossStr),
            'transaction_status' => $outcome,
            'fraud_status' => 'accept',
            'payment_type' => $transaction->payment_type ?: 'qris',
            'transaction_id' => 'MOCK-TX-'.$transaction->id,
        ]);

        return new PaymentGatewayTransactionResource($updated);
    }

    /** Apply a promotional or sibling voucher to an unpaid parent invoice before checkout (B-02 safe). */
    public function applyVoucher(Request $request, int $invoice)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:40']]);
        $code = Str::upper(trim($data['code']));
        $parent = $request->user();

        $updated = DB::transaction(function () use ($invoice, $code, $parent) {
            $lockedInv = Invoice::ownedBy($parent)->lockForUpdate()->with('registration')->findOrFail($invoice);
            if ($lockedInv->status !== 'unpaid' || $lockedInv->payments()->whereIn('status', ['pending', 'confirmed'])->exists()) {
                throw ValidationException::withMessages(['code' => ['Kode promo hanya dapat dipasang pada tagihan yang belum dibayar.']]);
            }

            $this->guardOrCancelPendingGatewayTx($lockedInv);

            $voucher = Voucher::whereRaw('UPPER(code) = ?', [$code])->lockForUpdate()->first();
            if (! $voucher) {
                throw ValidationException::withMessages(['code' => ['Kode promo tidak ditemukan.']]);
            }

            if ($lockedInv->voucher_id && $lockedInv->voucher_id !== $voucher->id) {
                $prev = Voucher::lockForUpdate()->find($lockedInv->voucher_id);
                if ($prev && $prev->used_count > 0) {
                    $prev->decrement('used_count');
                }
            }

            $subtotal = (float) ($lockedInv->subtotal ?? $lockedInv->amount);
            $voucher->assertApplicableTo($lockedInv, $parent, $subtotal);
            $discount = $voucher->calculateDiscount($subtotal);
            $finalAmount = max(0.0, round($subtotal - $discount, 2));

            if ($lockedInv->voucher_id !== $voucher->id) {
                $voucher->increment('used_count');
            }

            $lockedInv->update([
                'subtotal' => $subtotal,
                'discount_amount' => $discount,
                'amount' => $finalAmount,
                'voucher_id' => $voucher->id,
                'voucher_code' => $voucher->code,
            ]);

            return $lockedInv->fresh()->load('registration.program', 'payments');
        });

        return new ParentInvoiceResource($updated);
    }

    public function removeVoucher(Request $request, int $invoice)
    {
        $parent = $request->user();
        $updated = DB::transaction(function () use ($invoice, $parent) {
            $lockedInv = Invoice::ownedBy($parent)->lockForUpdate()->findOrFail($invoice);
            if ($lockedInv->status !== 'unpaid' || $lockedInv->payments()->whereIn('status', ['pending', 'confirmed'])->exists()) {
                throw ValidationException::withMessages(['invoice' => ['Voucher tidak dapat dilepas karena pembayaran sudah diproses.']]);
            }

            $this->guardOrCancelPendingGatewayTx($lockedInv);

            if ($lockedInv->voucher_id) {
                $prev = Voucher::lockForUpdate()->find($lockedInv->voucher_id);
                if ($prev && $prev->used_count > 0) {
                    $prev->decrement('used_count');
                }
            }
            $subtotal = (float) ($lockedInv->subtotal ?? $lockedInv->amount);
            $lockedInv->update([
                'amount' => $subtotal,
                'discount_amount' => 0,
                'voucher_id' => null,
                'voucher_code' => null,
            ]);

            return $lockedInv->fresh()->load('registration.program', 'payments');
        });

        return new ParentInvoiceResource($updated);
    }

    /** Direct status sync with Midtrans API (/v2/{order_id}/status) so localhost live checkout settles without webhook/domain. */
    public function syncCheckout(Request $request, int $invoice, PaymentGatewayTransaction $transaction, MidtransGateway $gateway)
    {
        $inv = $this->own($request, $invoice);
        if ($transaction->invoice_id !== $inv->id) {
            abort(404);
        }

        $updated = $gateway->syncTransactionStatus($transaction);

        return (new PaymentGatewayTransactionResource($updated))->additional([
            'invoice_status' => $inv->fresh()->status,
        ]);
    }

    public function receipt(Request $request, int $invoice, ReceiptPdf $receipt)
    {
        return $receipt->download($this->own($request, $invoice));
    }

    /** Prevent voucher/invoice nominal drift while a live Midtrans checkout is active; cancel stale mock ones. */
    private function guardOrCancelPendingGatewayTx(Invoice $invoice): void
    {
        $activePending = $invoice->gatewayTransactions()
            ->where('transaction_status', 'pending')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->lockForUpdate()
            ->get();

        foreach ($activePending as $tx) {
            if ($tx->mode !== 'mock') {
                throw ValidationException::withMessages([
                    'code' => ['Tagihan ini sedang memiliki kode bayar Midtrans aktif ('.$tx->order_id.'). Selesaikan atau tunggu kedaluwarsa sebelum mengubah promo.'],
                ]);
            }
            $tx->update(['transaction_status' => 'cancelled']);
        }
    }

    private function own(Request $request, int $id): Invoice
    {
        return Invoice::ownedBy($request->user())->findOrFail($id);
    }
}
