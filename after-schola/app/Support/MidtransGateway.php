<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentGatewayTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Midtrans Snap / Webhook gateway service (Patch 13 + Patch 19 B-02 hardening).
 * Supports Rp0 voucher auto-settlement and prevents voucher/payment nominal drift.
 */
class MidtransGateway
{
    public function __construct(
        private readonly ParentNotifier $notifier,
        private readonly QontakWhatsAppService $whatsapp,
    ) {}

    public function mode(): string
    {
        return (string) config('services.midtrans.mode', 'mock');
    }

    /**
     * Secret untuk menandatangani notifikasi. Sejak 28 Okt 2026 Midtrans memakai Signature Secret Key
     * (Settings > Access Keys), bukan Server Key lagi: SHA512(order_id + status_code + gross_amount + Signature Secret Key).
     */
    public function signingSecret(): string
    {
        return $this->acceptedSigningSecrets()[0] ?? '';
    }

    /**
     * Secret yang diterima saat memverifikasi notifikasi, urut prioritas. Server Key tetap diterima sebagai cadangan
     * untuk akun lama yang Signature Secret Key-nya masih sama dengan Server Key bawaan.
     *
     * @return list<string>
     */
    private function acceptedSigningSecrets(): array
    {
        if ($this->mode() === 'mock') {
            return [(string) config('services.midtrans.mock_secret', 'midtrans-local-mock-secret')];
        }

        $secrets = [
            trim((string) config('services.midtrans.signature_secret_key', '')),
            trim((string) config('services.midtrans.server_key', '')),
        ];

        return array_values(array_unique(array_filter($secrets, fn (string $s) => $s !== '')));
    }

    public function signature(string $orderId, string $statusCode, string $grossAmount): string
    {
        return hash('sha512', $orderId.$statusCode.$grossAmount.$this->signingSecret());
    }

    public function verifySignature(string $orderId, string $statusCode, string $grossAmount, string $providedSignature): bool
    {
        if ($providedSignature === '') {
            return false;
        }

        foreach ($this->acceptedSigningSecrets() as $secret) {
            if (hash_equals(hash('sha512', $orderId.$statusCode.$grossAmount.$secret), $providedSignature)) {
                return true;
            }
        }

        return false;
    }

    public function createCheckout(Invoice $invoice, string $channel, User $actor): PaymentGatewayTransaction
    {
        if ($invoice->status !== 'unpaid') {
            throw ValidationException::withMessages(['invoice' => ['Hanya tagihan belum dibayar yang dapat diproses checkout.']]);
        }
        if ($invoice->payments()->whereIn('status', ['pending', 'confirmed'])->exists()) {
            throw ValidationException::withMessages(['invoice' => ['Tagihan ini sudah memiliki pembayaran aktif atau sedang dikonfirmasi.']]);
        }

        $invoice->loadMissing('registration.program', 'registration.branch', 'registration.lead.parent');
        $mode = $this->mode();
        $gross = round((float) $invoice->amount, 2);
        $orderId = 'AS-'.$invoice->id.'-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4));

        // B-02 fix: 100% discount voucher (Rp0 invoice) settles instantly without calling Midtrans.
        if ($gross <= 0.0) {
            $tx = DB::transaction(function () use ($invoice, $actor, $mode, $orderId) {
                $lockedInvoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
                $payment = Payment::create([
                    'invoice_id' => $lockedInvoice->id,
                    'amount' => 0,
                    'method' => 'voucher_100',
                    'paid_date' => now(config('app.display_timezone'))->toDateString(),
                    'proof_path' => null,
                    'status' => 'confirmed',
                    'recorded_by' => $actor->id,
                    'confirmed_by' => null,
                    'confirmed_at' => now(),
                ]);
                $lockedInvoice->update(['status' => 'paid', 'paid_at' => now()]);

                return PaymentGatewayTransaction::create([
                    'invoice_id' => $lockedInvoice->id,
                    'payment_id' => $payment->id,
                    'provider' => 'voucher',
                    'mode' => $mode,
                    'order_id' => $orderId,
                    'payment_type' => 'voucher_100',
                    'channel_code' => 'voucher',
                    'gross_amount' => 0,
                    'transaction_status' => 'settlement',
                    'status_code' => '200',
                    'settled_at' => now(),
                    'created_by' => $actor->id,
                ]);
            });

            $this->dispatchSettledNotifications($invoice->fresh());

            return $tx;
        }

        $expiresAt = now()->addHours(24);

        [$paymentType, $channelCode, $enabledPayments] = match ($channel) {
            'va_bca' => ['bank_transfer', 'bca', ['bca_va']],
            'va_bni' => ['bank_transfer', 'bni', ['bni_va']],
            'va_mandiri' => ['echannel', 'mandiri', ['echannel']],
            'gopay' => ['gopay', 'gopay', ['gopay']],
            default => ['qris', 'qris', ['other_qris', 'gopay']],
        };

        $snapToken = null;
        $redirectUrl = null;
        $paymentCode = null;

        if ($mode === 'mock') {
            $snapToken = 'mock-snap-'.Str::uuid();
            $redirectUrl = rtrim((string) config('app.frontend_url'), '/').'/portal/tagihan?order='.$orderId;
            $paymentCode = match ($channel) {
                'va_bca' => '3901'.str_pad((string) $invoice->id, 10, '0', STR_PAD_LEFT),
                'va_bni' => '8808'.str_pad((string) $invoice->id, 10, '0', STR_PAD_LEFT),
                'va_mandiri' => '70012-'.str_pad((string) $invoice->id, 9, '0', STR_PAD_LEFT),
                'gopay' => 'GOPAY-'.Str::upper(Str::random(10)),
                default => '00020101021226620014ID.AFTERSCHOLA.MOCK520482995303360540'.((int) $gross).'5802ID6304MOCK',
            };
        } else {
            $serverKey = (string) config('services.midtrans.server_key', '');
            if ($serverKey === '') {
                throw ValidationException::withMessages(['gateway' => ['MIDTRANS_SERVER_KEY belum dikonfigurasi pada server.']]);
            }

            $isProd = $mode === 'production' || (bool) config('services.midtrans.is_production', false);
            $snapUrl = $isProd
                ? 'https://app.midtrans.com/snap/v1/transactions'
                : 'https://app.sandbox.midtrans.com/snap/v1/transactions';

            $res = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->timeout(15)
                ->post($snapUrl, [
                    'transaction_details' => [
                        'order_id' => $orderId,
                        'gross_amount' => (int) round($gross),
                    ],
                    'enabled_payments' => $enabledPayments,
                    'customer_details' => [
                        'first_name' => $invoice->registration?->parent_name ?? $actor->name,
                        'email' => $invoice->registration?->parent_email ?? $actor->email,
                        'phone' => $invoice->registration?->parent_phone ?? $actor->phone,
                    ],
                    'item_details' => [[
                        'id' => 'INV-'.$invoice->id,
                        'price' => (int) round($gross),
                        'quantity' => 1,
                        'name' => mb_substr(($invoice->registration?->program?->name ?? 'Program After Schola').' - '.$invoice->number, 0, 50),
                    ]],
                    'expiry' => ['unit' => 'hours', 'duration' => 24],
                ]);

            if ($res->failed()) {
                throw ValidationException::withMessages(['gateway' => ['Gagal membuat transaksi Midtrans (HTTP '.$res->status().').']]);
            }

            $snapToken = (string) $res->json('token');
            $redirectUrl = (string) $res->json('redirect_url');
        }

        return PaymentGatewayTransaction::create([
            'invoice_id' => $invoice->id,
            'provider' => 'midtrans',
            'mode' => $mode,
            'order_id' => $orderId,
            'snap_token' => $snapToken,
            'redirect_url' => $redirectUrl,
            'payment_type' => $paymentType,
            'channel_code' => $channelCode,
            'payment_code' => $paymentCode,
            'gross_amount' => $gross,
            'transaction_status' => 'pending',
            'expires_at' => $expiresAt,
            'created_by' => $actor->id,
        ]);
    }

    /** Process a Midtrans server webhook payload after SHA-512 signature check. */
    public function handleWebhook(array $payload): PaymentGatewayTransaction
    {
        $orderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $signatureKey = (string) ($payload['signature_key'] ?? '');
        $txStatus = (string) ($payload['transaction_status'] ?? '');
        $fraudStatus = isset($payload['fraud_status']) ? (string) $payload['fraud_status'] : null;
        $paymentType = isset($payload['payment_type']) ? (string) $payload['payment_type'] : null;
        $extTxId = isset($payload['transaction_id']) ? (string) $payload['transaction_id'] : null;

        if (! $this->verifySignature($orderId, $statusCode, $grossAmount, $signatureKey)) {
            abort(403, 'Signature Midtrans tidak valid.');
        }

        $tx = PaymentGatewayTransaction::where('order_id', $orderId)->first();
        if (! $tx) {
            abort(404, 'Transaksi order_id tidak ditemukan.');
        }

        if (abs((float) $grossAmount - (float) $tx->gross_amount) > 0.01) {
            throw ValidationException::withMessages(['gross_amount' => ['Nominal webhook tidak cocok dengan transaksi gateway.']]);
        }

        $becameSettled = false;

        $updated = DB::transaction(function () use ($tx, $txStatus, $fraudStatus, $statusCode, $paymentType, $extTxId, &$becameSettled) {
            $lockedTx = PaymentGatewayTransaction::lockForUpdate()->findOrFail($tx->id);
            $lockedInvoice = Invoice::lockForUpdate()->with('registration.lead.parent')->findOrFail($lockedTx->invoice_id);

            $isSettled = $txStatus === 'settlement' || ($txStatus === 'capture' && ($fraudStatus === null || $fraudStatus === 'accept'));
            $method = 'midtrans_'.($paymentType ?: ($lockedTx->payment_type ?: 'online'));

            $lockedTx->update([
                'transaction_status' => $txStatus,
                'fraud_status' => $fraudStatus,
                'status_code' => $statusCode,
                'payment_type' => $paymentType ?: $lockedTx->payment_type,
                'external_transaction_id' => $extTxId ?: $lockedTx->external_transaction_id,
            ]);

            // Record the exact amount settled in Midtrans (never drop paid money even if invoice changed).
            if ($isSettled && $lockedTx->payment_id === null && $lockedInvoice->status !== 'void') {
                $paidAmount = (float) $lockedTx->gross_amount;
                $payment = Payment::create([
                    'invoice_id' => $lockedInvoice->id,
                    'amount' => $paidAmount,
                    'method' => mb_substr($method, 0, 40),
                    'paid_date' => now(config('app.display_timezone'))->toDateString(),
                    'proof_path' => null,
                    'status' => 'confirmed',
                    'recorded_by' => $lockedTx->created_by,
                    'confirmed_by' => null,
                    'confirmed_at' => now(),
                ]);

                $confirmedSum = (float) $lockedInvoice->payments()->where('status', 'confirmed')->sum('amount');
                if ($lockedInvoice->status === 'unpaid' && $confirmedSum >= (float) $lockedInvoice->amount) {
                    $lockedInvoice->update(['status' => 'paid', 'paid_at' => now()]);
                    $becameSettled = true;
                } elseif (abs($paidAmount - (float) $lockedInvoice->amount) > 0.01) {
                    Log::warning('Midtrans settlement amount differs from current invoice amount; requires Finance reconciliation.', [
                        'invoice_id' => $lockedInvoice->id,
                        'order_id' => $lockedTx->order_id,
                        'settled_amount' => $paidAmount,
                        'invoice_amount' => (float) $lockedInvoice->amount,
                    ]);
                }

                $lockedTx->update([
                    'payment_id' => $payment->id,
                    'settled_at' => now(),
                ]);
            }

            return $lockedTx->fresh();
        });

        if ($becameSettled) {
            $this->dispatchSettledNotifications($updated->invoice);
        }

        return $updated;
    }

    /**
     * Pull latest transaction status directly from Midtrans Core API (/v2/{order_id}/status)
     * and settle the invoice idempotently. Enables 100% live auto-settlement on localhost
     * without requiring a public domain or Midtrans Notification URL webhook.
     */
    public function syncTransactionStatus(PaymentGatewayTransaction $tx): PaymentGatewayTransaction
    {
        if ($tx->payment_id !== null || in_array($tx->transaction_status, ['settlement', 'capture'], true)) {
            return $tx->fresh();
        }
        if ($this->mode() === 'mock') {
            return $tx->fresh();
        }

        $serverKey = trim((string) config('services.midtrans.server_key', ''));
        if ($serverKey === '') {
            throw ValidationException::withMessages(['gateway' => ['MIDTRANS_SERVER_KEY belum dikonfigurasi pada server.']]);
        }

        $isProd = $this->mode() === 'production' || (bool) config('services.midtrans.is_production', false);
        $baseApi = $isProd ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
        $res = Http::withBasicAuth($serverKey, '')
            ->acceptJson()
            ->timeout(15)
            ->get($baseApi.'/v2/'.urlencode($tx->order_id).'/status');

        if ($res->failed()) {
            return $tx->fresh();
        }

        $statusCode = (string) ($res->json('status_code') ?? '');
        if ($statusCode === '404' || ! $res->json('transaction_status')) {
            return $tx->fresh();
        }

        $txStatus = (string) $res->json('transaction_status');
        $fraudStatus = $res->json('fraud_status') ? (string) $res->json('fraud_status') : null;
        $paymentType = $res->json('payment_type') ? (string) $res->json('payment_type') : $tx->payment_type;
        $extTxId = $res->json('transaction_id') ? (string) $res->json('transaction_id') : $tx->external_transaction_id;

        $becameSettled = false;

        $updated = DB::transaction(function () use ($tx, $txStatus, $fraudStatus, $statusCode, $paymentType, $extTxId, &$becameSettled) {
            $lockedTx = PaymentGatewayTransaction::lockForUpdate()->findOrFail($tx->id);
            $lockedInvoice = Invoice::lockForUpdate()->with('registration.lead.parent')->findOrFail($lockedTx->invoice_id);

            $isSettled = $txStatus === 'settlement' || ($txStatus === 'capture' && ($fraudStatus === null || $fraudStatus === 'accept'));
            $method = 'midtrans_'.($paymentType ?: ($lockedTx->payment_type ?: 'online'));

            $lockedTx->update([
                'transaction_status' => $txStatus,
                'fraud_status' => $fraudStatus,
                'status_code' => $statusCode,
                'payment_type' => $paymentType ?: $lockedTx->payment_type,
                'external_transaction_id' => $extTxId ?: $lockedTx->external_transaction_id,
            ]);

            if ($isSettled && $lockedTx->payment_id === null && $lockedInvoice->status !== 'void') {
                $paidAmount = (float) $lockedTx->gross_amount;
                $payment = Payment::create([
                    'invoice_id' => $lockedInvoice->id,
                    'amount' => $paidAmount,
                    'method' => mb_substr($method, 0, 40),
                    'paid_date' => now(config('app.display_timezone'))->toDateString(),
                    'proof_path' => null,
                    'status' => 'confirmed',
                    'recorded_by' => $lockedTx->created_by,
                    'confirmed_by' => null,
                    'confirmed_at' => now(),
                ]);

                $confirmedSum = (float) $lockedInvoice->payments()->where('status', 'confirmed')->sum('amount');
                if ($lockedInvoice->status === 'unpaid' && $confirmedSum >= (float) $lockedInvoice->amount) {
                    $lockedInvoice->update(['status' => 'paid', 'paid_at' => now()]);
                    $becameSettled = true;
                }

                $lockedTx->update([
                    'payment_id' => $payment->id,
                    'settled_at' => now(),
                ]);
            }

            return $lockedTx->fresh();
        });

        if ($becameSettled) {
            $this->dispatchSettledNotifications($updated->invoice);
        }

        return $updated;
    }

    private function dispatchSettledNotifications(Invoice $invoice): void
    {
        $invoice->loadMissing('registration.lead.parent');
        $registration = $invoice->registration;
        $parent = $registration?->lead?->parent;
        $amountStr = 'Rp '.number_format((float) $invoice->amount, 0, ',', '.');
        $msg = "Pembayaran instan invoice {$invoice->number} sebesar {$amountStr} telah LUNAS. Kuitansi PDF sudah tersedia di portal.";

        $this->notifier->notify($parent, 'payment_confirmed', 'Pembayaran berhasil & lunas', $msg, [
            'lead_id' => $registration?->lead_id,
            'invoice_id' => $invoice->id,
        ]);

        $phone = $registration?->parent_phone ?: $parent?->phone;
        if ($phone) {
            $this->whatsapp->send(
                $phone,
                $registration?->parent_name ?: ($parent?->name ?? 'Orang Tua'),
                'payment_confirmed',
                $msg,
                $registration?->branch_id,
                $parent,
            );
        }
    }
}
