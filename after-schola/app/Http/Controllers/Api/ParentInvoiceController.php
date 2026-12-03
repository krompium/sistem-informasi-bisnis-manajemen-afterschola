<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ParentInvoiceResource;
use App\Http\Resources\PaymentGatewayTransactionResource;
use App\Http\Resources\PaymentResource;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentGatewayTransaction;
use App\Models\PaymentSetting;
use App\Models\Voucher;
use App\Support\MidtransGateway;
use App\Support\PaymentRecorder;
use App\Support\ReceiptPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Portal Orang Tua: Unified Hybrid Checkout (single + multi-child bundle mutual exclusion,
 * order-independent bundle cancel/sync/simulate, cancel/replace pending manual proof, & vouchers).
 */
class ParentInvoiceController extends Controller
{
    public function index(Request $request)
    {
        $invoices = Invoice::ownedBy($request->user())
            ->with(['registration.program', 'payments', 'gatewayTransactions'])
            ->latest('id')
            ->get();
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
        $inv = $this->own($request, $invoice);

        // Mutual exclusion across single AND bundled Midtrans pending transactions.
        $activeMidtrans = $this->activePendingGatewayQuery($inv)->first();

        if ($activeMidtrans) {
            throw ValidationException::withMessages([
                'proof' => ["Tagihan ini sedang memiliki kode bayar Midtrans aktif ({$activeMidtrans->order_id}). Klik 'Batalkan Kode Bayar' terlebih dahulu jika ingin pindah ke Transfer Manual."],
            ]);
        }

        $data = $request->validate([
            'proof' => ['required', 'image', 'mimes:jpeg,jpg,png', 'max:5120'],
            'paid_date' => ['nullable', 'date', 'before_or_equal:today'],
        ]);

        $payment = $recorder->record($inv, 'transfer', $data['paid_date'] ?? now()->toDateString(), $request->file('proof'), $request->user());

        return (new PaymentResource($payment))->response()->setStatusCode(201);
    }

    public function cancelManualPayment(Request $request, int $invoice, Payment $payment)
    {
        $inv = $this->own($request, $invoice);
        if ($payment->invoice_id !== $inv->id) {
            abort(404);
        }
        if ($payment->status !== 'pending') {
            throw ValidationException::withMessages(['payment' => ['Hanya bukti transfer berstatus menunggu konfirmasi yang dapat dibatalkan.']]);
        }

        if ($payment->proof_path && Storage::disk('public')->exists($payment->proof_path)) {
            Storage::disk('public')->delete($payment->proof_path);
        }
        $payment->delete();

        return response()->json(['message' => 'Bukti transfer dibatalkan. Anda dapat mengunggah ulang atau beralih ke Midtrans.']);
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

    public function checkoutBundle(Request $request, MidtransGateway $gateway)
    {
        $data = $request->validate([
            'invoice_ids' => ['required', 'array', 'min:1'],
            'invoice_ids.*' => ['required', 'integer'],
            'channel' => ['required', Rule::in(PaymentGatewayTransaction::CHANNELS)],
        ]);

        $ids = array_values(array_unique($data['invoice_ids']));
        $invoices = Invoice::ownedBy($request->user())
            ->whereIn('id', $ids)
            ->with(['registration.program', 'payments'])
            ->get();

        if ($invoices->count() !== count($ids)) {
            abort(404);
        }

        $tx = $gateway->createBundleCheckout($invoices, $data['channel'], $request->user());

        return (new PaymentGatewayTransactionResource($tx))->response()->setStatusCode(201);
    }

    public function cancelCheckout(Request $request, int $invoice, PaymentGatewayTransaction $transaction, MidtransGateway $gateway)
    {
        $inv = $this->own($request, $invoice);
        if (! $this->transactionBelongsToInvoice($inv, $transaction)) {
            abort(404);
        }

        $updated = $gateway->cancelTransaction($transaction);

        return new PaymentGatewayTransactionResource($updated);
    }

    public function simulateCheckout(Request $request, int $invoice, PaymentGatewayTransaction $transaction, MidtransGateway $gateway)
    {
        if ($gateway->mode() !== 'mock') {
            abort(403, 'Simulasi pembayaran hanya tersedia pada mode mock.');
        }

        $inv = $this->own($request, $invoice);
        if (! $this->transactionBelongsToInvoice($inv, $transaction)) {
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

            return $lockedInv->fresh()->load('registration.program', 'payments', 'gatewayTransactions');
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

            return $lockedInv->fresh()->load('registration.program', 'payments', 'gatewayTransactions');
        });

        return new ParentInvoiceResource($updated);
    }

    public function syncCheckout(Request $request, int $invoice, PaymentGatewayTransaction $transaction, MidtransGateway $gateway)
    {
        $inv = $this->own($request, $invoice);
        if (! $this->transactionBelongsToInvoice($inv, $transaction)) {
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

    private function activePendingGatewayQuery(Invoice $invoice)
    {
        return PaymentGatewayTransaction::where('transaction_status', 'pending')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->where(function ($q) use ($invoice) {
                $q->where('invoice_id', $invoice->id);
                if ($invoice->payment_bundle_id) {
                    $q->orWhere('payment_bundle_id', $invoice->payment_bundle_id);
                }
            })
            ->latest('id');
    }

    private function transactionBelongsToInvoice(Invoice $inv, PaymentGatewayTransaction $tx): bool
    {
        if ((int) $tx->invoice_id === (int) $inv->id) {
            return true;
        }

        return $inv->payment_bundle_id !== null
            && $tx->payment_bundle_id !== null
            && (int) $inv->payment_bundle_id === (int) $tx->payment_bundle_id;
    }

    private function guardOrCancelPendingGatewayTx(Invoice $invoice): void
    {
        $activePending = $this->activePendingGatewayQuery($invoice)->lockForUpdate()->get();

        foreach ($activePending as $tx) {
            if ($tx->payment_bundle_id !== null) {
                throw ValidationException::withMessages([
                    'code' => ['Tagihan ini sedang masuk dalam kode bayar gabungan aktif ('.$tx->order_id.'). Batalkan kode bayar gabungan terlebih dahulu sebelum mengubah promo.'],
                ]);
            }
            if ($tx->mode !== 'mock') {
                throw ValidationException::withMessages([
                    'code' => ['Tagihan ini sedang memiliki kode bayar Midtrans aktif ('.$tx->order_id.'). Klik Batalkan Kode Bayar terlebih dahulu sebelum mengubah promo.'],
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
