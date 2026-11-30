<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CommunicationLogResource;
use App\Http\Resources\PaymentGatewayTransactionResource;
use App\Models\CommunicationLog;
use App\Models\PaymentGatewayTransaction;
use App\Support\QontakWhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/** Management Hub for external integrations status (Midtrans, Gmail SMTP / Resend, Qontak), test dispatch, and audit logs. */
class IntegrationHubController extends Controller
{
    public function status(): JsonResponse
    {
        $midtransMode = (string) config('services.midtrans.mode', 'mock');
        $mailDriver = (string) config('mail.default', 'log');
        $qontakDriver = (string) config('services.qontak.driver', 'log');

        $resendKeySet = trim((string) config('services.resend.key', '')) !== '';
        $smtpReady = $mailDriver === 'smtp'
            && trim((string) config('mail.mailers.smtp.host', '')) !== ''
            && trim((string) config('mail.mailers.smtp.username', '')) !== ''
            && trim((string) config('mail.mailers.smtp.password', '')) !== '';

        return response()->json([
            'data' => [
                'midtrans' => [
                    'mode' => $midtransMode,
                    'is_production' => (bool) config('services.midtrans.is_production', false),
                    'is_configured' => trim((string) config('services.midtrans.server_key', '')) !== ''
                        && trim((string) config('services.midtrans.client_key', '')) !== '',
                    'signature_key_configured' => trim((string) config('services.midtrans.signature_secret_key', '')) !== '',
                    'webhook_url' => rtrim((string) config('app.url'), '/').'/api/webhooks/midtrans',
                ],
                'resend' => [
                    'mail_driver' => $mailDriver,
                    'is_configured' => $mailDriver === 'smtp' ? $smtpReady : $resendKeySet,
                    'smtp_configured' => $smtpReady,
                    'resend_configured' => $resendKeySet,
                    'from_address' => config('mail.from.address'),
                ],
                'qontak' => [
                    'driver' => $qontakDriver,
                    'is_configured' => trim((string) config('services.qontak.access_token', '')) !== ''
                        && trim((string) config('services.qontak.channel_integration_id', '')) !== '',
                    'base_url' => config('services.qontak.base_url'),
                ],
            ],
        ]);
    }

    public function logs(Request $request)
    {
        $query = CommunicationLog::visibleTo($request->user())
            ->with('branch:id,name')
            ->latest('id');

        if ($request->filled('channel')) {
            $query->where('channel', $request->query('channel'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        return CommunicationLogResource::collection($query->paginate(min($request->integer('per_page', 25), 100)));
    }

    public function gatewayTransactions(Request $request)
    {
        $query = PaymentGatewayTransaction::visibleTo($request->user())
            ->with('invoice:id,number')
            ->latest('id');

        if ($request->filled('status')) {
            $query->where('transaction_status', $request->query('status'));
        }

        return PaymentGatewayTransactionResource::collection($query->paginate(min($request->integer('per_page', 25), 100)));
    }

    public function testWhatsApp(Request $request, QontakWhatsAppService $whatsapp)
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'recipient_name' => ['nullable', 'string', 'max:120'],
            'message' => ['required', 'string', 'max:500'],
        ]);

        $actor = $request->user();
        $branchId = $actor->hasAllBranches() ? null : ($actor->accessibleBranchIds()[0] ?? null);

        $log = $whatsapp->send(
            $data['phone'],
            $data['recipient_name'] ?? 'Uji Coba After Schola',
            'test_whatsapp',
            $data['message'],
            $branchId,
            $actor,
        );

        return (new CommunicationLogResource($log))->response()->setStatusCode(201);
    }

    public function testEmail(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:160'],
            'subject' => ['required', 'string', 'max:160'],
            'message' => ['required', 'string', 'max:1000'],
        ]);

        $actor = $request->user();
        $branchId = $actor->hasAllBranches() ? null : ($actor->accessibleBranchIds()[0] ?? null);
        $driver = (string) config('mail.default', 'log');

        Mail::raw($data['message'], function ($mail) use ($data) {
            $mail->to($data['email'])->subject($data['subject']);
        });

        $log = CommunicationLog::create([
            'branch_id' => $branchId,
            'user_id' => $actor->id,
            'channel' => 'email',
            'provider' => $driver,
            'event' => 'test_email',
            'recipient' => $data['email'],
            'subject' => $data['subject'],
            'body_preview' => $data['message'],
            'status' => $driver === 'log' ? 'logged' : 'sent',
            'sent_at' => now(),
        ]);

        return (new CommunicationLogResource($log))->response()->setStatusCode(201);
    }
}
