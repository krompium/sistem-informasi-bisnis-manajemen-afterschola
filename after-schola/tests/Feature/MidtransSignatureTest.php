<?php

namespace Tests\Feature;

use App\Support\MidtransGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sejak 28 Okt 2026 Midtrans menandatangani notifikasi dengan Signature Secret Key:
 * SHA512(order_id + status_code + gross_amount + Signature Secret Key). Server Key tetap diterima sebagai cadangan.
 */
class MidtransSignatureTest extends TestCase
{
    use RefreshDatabase;

    private function midtransSigned(string $secret, string $orderId = 'AS-1-TEST', string $status = '200', string $gross = '450000.00'): string
    {
        return hash('sha512', $orderId.$status.$gross.$secret);
    }

    private function gateway(string $serverKey, string $signatureSecret): MidtransGateway
    {
        config([
            'services.midtrans.mode' => 'sandbox',
            'services.midtrans.server_key' => $serverKey,
            'services.midtrans.signature_secret_key' => $signatureSecret,
        ]);

        return app(MidtransGateway::class);
    }

    public function test_notification_signed_with_signature_secret_key_is_accepted(): void
    {
        $gw = $this->gateway('SB-Mid-server-baru', 'signature-secret-beda');

        $this->assertTrue($gw->verifySignature('AS-1-TEST', '200', '450000.00', $this->midtransSigned('signature-secret-beda')));
    }

    public function test_server_key_still_accepted_for_accounts_where_both_keys_are_equal(): void
    {
        $gw = $this->gateway('SB-Mid-server-lama', 'signature-secret-beda');

        $this->assertTrue($gw->verifySignature('AS-1-TEST', '200', '450000.00', $this->midtransSigned('SB-Mid-server-lama')));
    }

    public function test_wrong_secret_tampered_amount_or_empty_signature_is_rejected(): void
    {
        $gw = $this->gateway('SB-Mid-server-baru', 'signature-secret-beda');

        $this->assertFalse($gw->verifySignature('AS-1-TEST', '200', '450000.00', $this->midtransSigned('kunci-palsu')));
        $this->assertFalse($gw->verifySignature('AS-1-TEST', '200', '1.00', $this->midtransSigned('signature-secret-beda')));
        $this->assertFalse($gw->verifySignature('AS-1-TEST', '200', '450000.00', ''));
    }

    public function test_without_signature_secret_key_the_server_key_is_used(): void
    {
        $gw = $this->gateway('SB-Mid-server-saja', '');

        $this->assertTrue($gw->verifySignature('AS-1-TEST', '200', '450000.00', $this->midtransSigned('SB-Mid-server-saja')));
        $this->assertSame('SB-Mid-server-saja', $gw->signingSecret());
    }

    public function test_webhook_endpoint_rejects_old_style_signature_when_secret_keys_differ(): void
    {
        $this->gateway('SB-Mid-server-baru', 'signature-secret-beda');

        $this->postJson('/api/webhooks/midtrans', [
            'order_id' => 'AS-1-TEST', 'status_code' => '200', 'gross_amount' => '450000.00',
            'signature_key' => $this->midtransSigned('kunci-palsu'), 'transaction_status' => 'settlement',
        ])->assertForbidden();

        // Ditandatangani benar dengan Signature Secret Key → lolos verifikasi, lalu 404 karena order tidak ada.
        $this->postJson('/api/webhooks/midtrans', [
            'order_id' => 'AS-1-TEST', 'status_code' => '200', 'gross_amount' => '450000.00',
            'signature_key' => $this->midtransSigned('signature-secret-beda'), 'transaction_status' => 'settlement',
        ])->assertNotFound();
    }
}
