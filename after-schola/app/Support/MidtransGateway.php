<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentBundle;
use App\Models\PaymentGatewayTransaction;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Unified Midtrans Snap / Cancel / Direct Status Sync / Bundle Checkout service
 * (DEF-05, C-02, C-05, MF-24, MF-26).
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

    public function signingSecret(): string
    {
        return $this->acceptedSigningSecrets()[0] ?? '';
    }

    /** @return list<string> */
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
        if ($invoice->payments()->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['invoice' => ['Tagihan ini sedang memiliki bukti transfer manual menunggu verifikasi Keuangan. Batalkan bukti manual dulu jika ingin pindah ke Midtrans.']]);
        }
        if ($invoice->payment_bundle_id) {
            $bundleTx = PaymentGatewayTransaction::where('payment_bundle_id', $invoice->payment_bundle_id)
                ->where('transaction_status', 'pending')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->latest('id')
                ->first();
            if ($bundleTx) {
                throw ValidationException::withMessages(['invoice' => ["Tagihan ini sedang masuk dalam pembayaran gabungan aktif ({$bundleTx->order_id}). Batalkan kode bayar gabungan dulu jika ingin membayar satuan."]]);
            }
        }

        $invoice->loadMissing('registration.program', 'registration.branch', 'registration.lead.parent');
        $mode = $this->mode();
        $paidAlready = (float) $invoice->payments()->where('status', 'confirmed')->sum('amount');
        $gross = max(0.0, round((float) $invoice->amount - $paidAlready, 2));

        [$paymentType, $channelCode, $enabledPayments] = $this->resolveChannel($channel);

        // MF-24: Reuse active pending Snap token for same channel & amount instead of creating duplicate Midtrans order_ids!
        if ($gross > 0.0) {
            $reusable = $invoice->gatewayTransactions()
                ->whereNull('payment_bundle_id')
                ->where('transaction_status', 'pending')
                ->where('channel_code', $channelCode)
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->latest('id')
                ->first();

            if ($reusable && abs((float) $reusable->gross_amount - $gross) < 0.01) {
                return $reusable;
            }
        }

        $orderId = 'AS-'.$invoice->id.'-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4));

        // 100% discount voucher (Rp0 remaining) settles instantly without calling Midtrans.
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

            $freshInv = $invoice->fresh();
            InvoiceSettlementHook::onInvoicePaid($freshInv);
            $this->dispatchSettledNotifications($freshInv);

            return $tx;
        }

        [$snapToken, $redirectUrl, $paymentCode, $expiresAt] = $this->requestSnap(
            $orderId,
            $gross,
            $channel,
            $enabledPayments,
            [
                'first_name' => $invoice->registration?->parent_name ?? $actor->name,
                'email' => $invoice->registration?->parent_email ?? $actor->email,
                'phone' => $invoice->registration?->parent_phone ?? $actor->phone,
            ],
            [[
                'id' => 'INV-'.$invoice->id,
                'price' => (int) round($gross),
                'quantity' => 1,
                'name' => mb_substr(($invoice->registration?->program?->name ?? 'Program After Schola').' - '.$invoice->number, 0, 50),
            ]],
            $invoice->id
        );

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

    /** Multi-Child Combined Checkout (DEF-05 / C-05): settle multiple unpaid parent invoices in 1 Midtrans transaction. */
    public function createBundleCheckout(Collection $invoices, string $channel, User $actor): PaymentGatewayTransaction
    {
        if ($invoices->isEmpty()) {
            throw ValidationException::withMessages(['invoice_ids' => ['Pilih minimal 1 tagihan untuk dibayar.']]);
        }

        $items = [];
        $totalGross = 0.0;
        foreach ($invoices as $inv) {
            if ($inv->status !== 'unpaid') {
                throw ValidationException::withMessages(['invoice_ids' => ["Invoice {$inv->number} sudah tidak berstatus belum dibayar."]]);
            }
            if ($inv->payments()->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages(['invoice_ids' => ["Invoice {$inv->number} sedang menunggu verifikasi transfer manual."]]);
            }
            $hasPendingGw = PaymentGatewayTransaction::where('transaction_status', 'pending')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->where(function ($q) use ($inv) {
                    $q->where('invoice_id', $inv->id);
                    if ($inv->payment_bundle_id) {
                        $q->orWhere('payment_bundle_id', $inv->payment_bundle_id);
                    }
                })
                ->exists();
            if ($hasPendingGw) {
                throw ValidationException::withMessages(['invoice_ids' => ["Invoice {$inv->number} sedang memiliki kode bayar Midtrans aktif. Batalkan kode bayar sebelumnya terlebih dahulu."]]);
            }
            $paidAlready = (float) $inv->payments()->where('status', 'confirmed')->sum('amount');
            $rem = max(0.0, round((float) $inv->amount - $paidAlready, 2));
            if ($rem <= 0) {
                continue;
            }
            $totalGross += $rem;
            $items[] = [
                'id' => 'INV-'.$inv->id,
                'price' => (int) round($rem),
                'quantity' => 1,
                'name' => mb_substr(($inv->registration?->student_name ?? 'Siswa').' - '.($inv->registration?->program?->name ?? $inv->number), 0, 50),
            ];
        }

        if ($totalGross <= 0.0) {
            throw ValidationException::withMessages(['invoice_ids' => ['Total tagihan yang dipilih adalah Rp 0.']]);
        }

        $bundleCode = 'AS-BDL-'.$actor->id.'-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4));
        [$paymentType, $channelCode, $enabledPayments] = $this->resolveChannel($channel);

        $firstInv = $invoices->first();
        [$snapToken, $redirectUrl, $paymentCode, $expiresAt] = $this->requestSnap(
            $bundleCode,
            $totalGross,
            $channel,
            $enabledPayments,
            [
                'first_name' => $actor->name,
                'email' => $actor->email,
                'phone' => $actor->phone,
            ],
            $items,
            $firstInv->id
        );

        return DB::transaction(function () use ($invoices, $actor, $bundleCode, $totalGross, $firstInv, $snapToken, $redirectUrl, $paymentType, $channelCode, $paymentCode, $expiresAt) {
            $bundle = PaymentBundle::create([
                'parent_id' => $actor->id,
                'bundle_code' => $bundleCode,
                'total_amount' => $totalGross,
                'status' => 'pending',
            ]);

            Invoice::whereIn('id', $invoices->pluck('id'))->update(['payment_bundle_id' => $bundle->id]);

            return PaymentGatewayTransaction::create([
                'invoice_id' => $firstInv->id,
                'payment_bundle_id' => $bundle->id,
                'provider' => 'midtrans',
                'mode' => $this->mode(),
                'order_id' => $bundleCode,
                'snap_token' => $snapToken,
                'redirect_url' => $redirectUrl,
                'payment_type' => $paymentType,
                'channel_code' => $channelCode,
                'payment_code' => $paymentCode,
                'gross_amount' => $totalGross,
                'transaction_status' => 'pending',
                'expires_at' => $expiresAt,
                'created_by' => $actor->id,
            ]);
        });
    }

    /** Cancel an active pending Midtrans transaction via Core API (/v2/{order_id}/cancel) so parent can switch method or voucher (C-02). */
    public function cancelTransaction(PaymentGatewayTransaction $tx): PaymentGatewayTransaction
    {
        if ($tx->transaction_status !== 'pending') {
            throw ValidationException::withMessages(['transaction' => ['Hanya transaksi pending yang dapat dibatalkan.']]);
        }

        if ($this->mode() !== 'mock') {
            $serverKey = trim((string) config('services.midtrans.server_key', ''));
            if ($serverKey !== '') {
                $isProd = $this->mode() === 'production' || (bool) config('services.midtrans.is_production', false);
                $baseApi = $isProd ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
                try {
                    Http::withBasicAuth($serverKey, '')
                        ->acceptJson()
                        ->timeout(12)
                        ->post($baseApi.'/v2/'.urlencode($tx->order_id).'/cancel');
                } catch (\Throwable $e) {
                    Log::warning('Midtrans cancel API non-fatal error.', ['order_id' => $tx->order_id, 'error' => $e->getMessage()]);
                }
            }
        }

        DB::transaction(function () use ($tx) {
            $tx->update(['transaction_status' => 'cancelled']);
            if ($tx->payment_bundle_id) {
                PaymentBundle::whereKey($tx->payment_bundle_id)->update(['status' => 'cancelled']);
                Invoice::where('payment_bundle_id', $tx->payment_bundle_id)->update(['payment_bundle_id' => null]);
            }
        });

        return $tx->fresh();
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

        return $this->applyTransactionStatus($tx, $txStatus, $fraudStatus, $statusCode, $paymentType, $extTxId);
    }

    /** Direct status sync with Midtrans Core API (/v2/{order_id}/status). */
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

        return $this->applyTransactionStatus(
            $tx,
            (string) $res->json('transaction_status'),
            $res->json('fraud_status') ? (string) $res->json('fraud_status') : null,
            $statusCode,
            $res->json('payment_type') ? (string) $res->json('payment_type') : $tx->payment_type,
            $res->json('transaction_id') ? (string) $res->json('transaction_id') : $tx->external_transaction_id,
        );
    }

    private function applyTransactionStatus(
        PaymentGatewayTransaction $tx,
        string $txStatus,
        ?string $fraudStatus,
        string $statusCode,
        ?string $paymentType,
        ?string $extTxId
    ): PaymentGatewayTransaction {
        $settledInvoices = [];

        $updated = DB::transaction(function () use ($tx, $txStatus, $fraudStatus, $statusCode, $paymentType, $extTxId, &$settledInvoices) {
            $lockedTx = PaymentGatewayTransaction::lockForUpdate()->findOrFail($tx->id);
            $isSettled = $txStatus === 'settlement' || ($txStatus === 'capture' && ($fraudStatus === null || $fraudStatus === 'accept'));
            $method = 'midtrans_'.($paymentType ?: ($lockedTx->payment_type ?: 'online'));

            $lockedTx->update([
                'transaction_status' => $txStatus,
                'fraud_status' => $fraudStatus,
                'status_code' => $statusCode,
                'payment_type' => $paymentType ?: $lockedTx->payment_type,
                'external_transaction_id' => $extTxId ?: $lockedTx->external_transaction_id,
            ]);

            if ($isSettled && $lockedTx->payment_id === null) {
                $targetInvoices = $lockedTx->payment_bundle_id
                    ? Invoice::lockForUpdate()->where('payment_bundle_id', $lockedTx->payment_bundle_id)->with('registration.lead.parent')->get()
                    : Invoice::lockForUpdate()->whereKey($lockedTx->invoice_id)->with('registration.lead.parent')->get();

                $firstPaymentId = null;
                foreach ($targetInvoices as $lockedInvoice) {
                    if ($lockedInvoice->status === 'void') {
                        continue;
                    }
                    $paidAlready = (float) $lockedInvoice->payments()->where('status', 'confirmed')->sum('amount');
                    $payAmount = $lockedTx->payment_bundle_id
                        ? max(0.0, round((float) $lockedInvoice->amount - $paidAlready, 2))
                        : (float) $lockedTx->gross_amount;

                    $payment = Payment::create([
                        'invoice_id' => $lockedInvoice->id,
                        'amount' => $payAmount,
                        'method' => mb_substr($method, 0, 40),
                        'paid_date' => now(config('app.display_timezone'))->toDateString(),
                        'proof_path' => null,
                        'status' => 'confirmed',
                        'recorded_by' => $lockedTx->created_by,
                        'confirmed_by' => null,
                        'confirmed_at' => now(),
                    ]);
                    $firstPaymentId ??= $payment->id;

                    $confirmedSum = (float) $lockedInvoice->payments()->where('status', 'confirmed')->sum('amount');
                    if ($lockedInvoice->status === 'unpaid' && $confirmedSum >= (float) $lockedInvoice->amount) {
                        $lockedInvoice->update(['status' => 'paid', 'paid_at' => now()]);
                        $settledInvoices[] = $lockedInvoice->fresh();
                    }
                }

                if ($lockedTx->payment_bundle_id) {
                    PaymentBundle::whereKey($lockedTx->payment_bundle_id)->update(['status' => 'paid']);
                }

                if ($firstPaymentId) {
                    $lockedTx->update([
                        'payment_id' => $firstPaymentId,
                        'settled_at' => now(),
                    ]);
                }
            }

            return $lockedTx->fresh();
        });

        foreach ($settledInvoices as $inv) {
            InvoiceSettlementHook::onInvoicePaid($inv);
            $this->dispatchSettledNotifications($inv);
        }

        return $updated;
    }

    /** @return array{0: string, 1: string, 2: list<string>} */
    private function resolveChannel(string $channel): array
    {
        return match ($channel) {
            'va_bca' => ['bank_transfer', 'bca', ['bca_va']],
            'va_bni' => ['bank_transfer', 'bni', ['bni_va']],
            'va_mandiri' => ['echannel', 'mandiri', ['echannel']],
            'gopay' => ['gopay', 'gopay', ['gopay']],
            default => ['qris', 'qris', ['other_qris', 'gopay']],
        };
    }

    /** @return array{0: ?string, 1: ?string, 2: ?string, 3: \Illuminate\Support\Carbon} */
    private function requestSnap(
        string $orderId,
        float $gross,
        string $channel,
        array $enabledPayments,
        array $customerDetails,
        array $itemDetails,
        int $refId
    ): array {
        $mode = $this->mode();
        $expiresAt = now()->addHours(24);

        if ($mode === 'mock') {
            $snapToken = 'mock-snap-'.Str::uuid();
            $redirectUrl = rtrim((string) config('app.frontend_url'), '/').'/portal/tagihan?order='.$orderId;
            $paymentCode = match ($channel) {
                'va_bca' => '3901'.str_pad((string) $refId, 10, '0', STR_PAD_LEFT),
                'va_bni' => '8808'.str_pad((string) $refId, 10, '0', STR_PAD_LEFT),
                'va_mandiri' => '70012-'.str_pad((string) $refId, 9, '0', STR_PAD_LEFT),
                'gopay' => 'GOPAY-'.Str::upper(Str::random(10)),
                default => '00020101021226620014ID.AFTERSCHOLA.MOCK520482995303360540'.((int) $gross).'5802ID6304MOCK',
            };

            return [$snapToken, $redirectUrl, $paymentCode, $expiresAt];
        }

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
                'customer_details' => $customerDetails,
                'item_details' => $itemDetails,
                'expiry' => ['unit' => 'hours', 'duration' => 24],
            ]);

        if ($res->failed()) {
            throw ValidationException::withMessages(['gateway' => ['Gagal membuat transaksi Midtrans (HTTP '.$res->status().').']]);
        }

        return [(string) $res->json('token'), (string) $res->json('redirect_url'), null, $expiresAt];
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
