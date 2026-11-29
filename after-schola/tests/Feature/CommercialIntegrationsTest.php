<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Invoice;
use App\Models\Lead;
use App\Support\MidtransGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

/** Patch 13: Midtrans in-app checkout + SHA-512 webhook idempotency, Resend HTTP mail transport & Qontak WA logs. */
class CommercialIntegrationsTest extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_parent_in_app_midtrans_checkout_webhook_signature_and_idempotent_settlement(): void
    {
        config(['services.midtrans.mode' => 'mock', 'services.qontak.driver' => 'log']);
        $branch = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
        $program = $this->makeProgram(500000);
        $parent = $this->makeUser('parent');
        $otherParent = $this->makeUser('parent');

        $lead = Lead::create([
            'name' => 'Hana', 'education_level' => 'sd', 'origin_school' => 'SDN 1',
            'parent_email' => $parent->email, 'parent_id' => $parent->id,
            'branch_id' => $branch->id, 'program_id' => $program->id, 'status' => 'trial_scheduled',
        ]);
        $reg = $this->makeRegistration([
            'status' => 'terverifikasi', 'lead_id' => $lead->id, 'branch_id' => $branch->id,
            'parent_phone' => '081234567890', 'parent_name' => 'Ibu Hana',
        ], $program);
        $invoice = Invoice::create([
            'registration_id' => $reg->id, 'number' => 'INV/BDG/202611/0001',
            'amount' => 500000, 'due_date' => now()->addDays(7)->toDateString(), 'status' => 'unpaid', 'issued_at' => now(),
        ]);

        // Other parent gets 404 (isolation BR-19).
        Sanctum::actingAs($otherParent);
        $this->postJson("/api/parent/invoices/{$invoice->id}/checkout", ['channel' => 'qris'])->assertNotFound();

        // Owner parent creates QRIS checkout.
        Sanctum::actingAs($parent);
        $txRes = $this->postJson("/api/parent/invoices/{$invoice->id}/checkout", ['channel' => 'qris'])
            ->assertCreated()
            ->assertJsonPath('data.mode', 'mock')
            ->assertJsonPath('data.payment_type', 'qris')
            ->assertJsonPath('data.transaction_status', 'pending');
        $orderId = $txRes->json('data.order_id');
        $txId = $txRes->json('data.id');

        // Invalid webhook signature is rejected 403.
        $this->postJson('/api/webhooks/midtrans', [
            'order_id' => $orderId, 'status_code' => '200', 'gross_amount' => '500000.00',
            'signature_key' => 'bad-signature', 'transaction_status' => 'settlement',
        ])->assertForbidden();

        // Mismatched amount is rejected 422 even with valid signature.
        $gw = app(MidtransGateway::class);
        $this->postJson('/api/webhooks/midtrans', [
            'order_id' => $orderId, 'status_code' => '200', 'gross_amount' => '100000.00',
            'signature_key' => $gw->signature($orderId, '200', '100000.00'), 'transaction_status' => 'settlement',
        ])->assertUnprocessable();

        // Simulate settlement via mock endpoint -> invoice becomes paid, payment confirmed, WhatsApp dry-run logged.
        $this->postJson("/api/parent/invoices/{$invoice->id}/checkout/{$txId}/simulate", ['outcome' => 'settlement'])
            ->assertOk()
            ->assertJsonPath('data.transaction_status', 'settlement');

        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'paid']);
        $this->assertDatabaseHas('payments', ['invoice_id' => $invoice->id, 'status' => 'confirmed', 'method' => 'midtrans_qris']);
        $this->assertDatabaseHas('communication_logs', ['channel' => 'whatsapp', 'event' => 'payment_confirmed', 'recipient' => '6281234567890', 'status' => 'logged']);

        // Duplicate settlement webhook is idempotent (still exactly 1 payment row).
        $this->postJson('/api/webhooks/midtrans', [
            'order_id' => $orderId, 'status_code' => '200', 'gross_amount' => '500000.00',
            'signature_key' => $gw->signature($orderId, '200', '500000.00'), 'transaction_status' => 'settlement',
        ])->assertOk();
        $this->assertSame(1, $invoice->payments()->count());
    }

    public function test_resend_http_transport_and_qontak_live_driver_post_to_official_apis_when_configured(): void
    {
        Http::fake([
            'https://api.resend.com/emails' => Http::response(['id' => 're_12345'], 200),
            'https://service-chat.qontak.com/api/open/v1/broadcasts/whatsapp/direct' => Http::response(['status' => 'success', 'data' => ['id' => 'qt_999']], 201),
        ]);

        config([
            'mail.default' => 'resend',
            'services.resend.key' => 're_test_key',
            'services.qontak.driver' => 'qontak',
            'services.qontak.access_token' => 'qontak_test_token',
            'services.qontak.channel_integration_id' => 'ch_test_1',
            'services.qontak.default_template_id' => 'tpl_test_1',
        ]);
        Mail::purge('resend');

        $admin = $this->makeUser('management', ['manage integrations']);
        Sanctum::actingAs($admin);

        $this->getJson('/api/integrations/status')->assertOk()
            ->assertJsonPath('data.resend.is_configured', true)
            ->assertJsonPath('data.qontak.is_configured', true);

        $this->postJson('/api/integrations/test-email', [
            'email' => 'ortu@example.test', 'subject' => 'Uji Resend', 'message' => 'Halo dari After Schola',
        ])->assertCreated()->assertJsonPath('data.status', 'sent');

        $this->postJson('/api/integrations/test-whatsapp', [
            'phone' => '081999888777', 'recipient_name' => 'Ibu Uji', 'message' => 'Konfirmasi trial',
        ])->assertCreated()
            ->assertJsonPath('data.provider', 'qontak')
            ->assertJsonPath('data.status', 'sent')
            ->assertJsonPath('data.external_message_id', 'qt_999');

        Http::assertSent(fn ($req) => $req->url() === 'https://api.resend.com/emails' && $req->hasHeader('Authorization', 'Bearer re_test_key'));
        Http::assertSent(fn ($req) => str_contains($req->url(), '/broadcasts/whatsapp/direct') && $req['to_number'] === '6281999888777');
    }
}
