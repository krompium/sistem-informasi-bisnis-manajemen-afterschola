<?php

namespace App\Support;

use App\Models\CommunicationLog;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mekari Qontak WhatsApp Business API dispatcher.
 * Defaults to driver="log" so local/staging runs safely with zero real phone numbers or tokens.
 */
class QontakWhatsAppService
{
    public static function normalizePhone(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '' || $digits === null) {
            return '';
        }
        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }
        if (str_starts_with($digits, '8')) {
            return '62'.$digits;
        }

        return $digits;
    }

    /** @param  array<int, array{key: string, value: string, value_text: string}>  $bodyParams */
    public function send(
        string $phone,
        string $recipientName,
        string $event,
        string $bodyPreview,
        ?int $branchId = null,
        ?User $user = null,
        ?string $templateId = null,
        array $bodyParams = [],
    ): CommunicationLog {
        $normalized = self::normalizePhone($phone);
        $driver = (string) config('services.qontak.driver', 'log');
        $resolvedTemplate = $templateId ?: (string) config('services.qontak.default_template_id', 'afterschola_general_v1');

        if ($normalized === '') {
            return CommunicationLog::create([
                'branch_id' => $branchId,
                'user_id' => $user?->id,
                'channel' => 'whatsapp',
                'provider' => $driver,
                'event' => $event,
                'recipient' => '(kosong)',
                'template_name' => $resolvedTemplate,
                'body_preview' => $bodyPreview,
                'status' => 'failed',
                'error_message' => 'Nomor WhatsApp penerima tidak tersedia.',
            ]);
        }

        $token = (string) config('services.qontak.access_token', '');
        $channelId = (string) config('services.qontak.channel_integration_id', '');

        // Safe dry-run in local/test or whenever Qontak credentials are not yet supplied.
        if ($driver !== 'qontak' || $token === '' || $channelId === '') {
            Log::info('[WhatsApp:dry-run] '.$event, [
                'to' => $normalized,
                'name' => $recipientName,
                'template' => $resolvedTemplate,
                'body' => $bodyPreview,
            ]);

            return CommunicationLog::create([
                'branch_id' => $branchId,
                'user_id' => $user?->id,
                'channel' => 'whatsapp',
                'provider' => 'log',
                'event' => $event,
                'recipient' => $normalized,
                'template_name' => $resolvedTemplate,
                'body_preview' => $bodyPreview,
                'status' => 'logged',
                'sent_at' => now(),
            ]);
        }

        $baseUrl = rtrim((string) config('services.qontak.base_url'), '/');
        $params = $bodyParams !== [] ? $bodyParams : [[
            'key' => '1',
            'value' => 'message',
            'value_text' => $bodyPreview,
        ]];

        try {
            $res = Http::withToken($token)
                ->acceptJson()
                ->timeout(15)
                ->post($baseUrl.'/broadcasts/whatsapp/direct', [
                    'to_number' => $normalized,
                    'to_name' => $recipientName ?: 'Orang Tua After Schola',
                    'message_template_id' => $resolvedTemplate,
                    'channel_integration_id' => $channelId,
                    'language' => ['code' => 'id'],
                    'parameters' => ['body' => $params],
                ]);

            if ($res->failed()) {
                return CommunicationLog::create([
                    'branch_id' => $branchId,
                    'user_id' => $user?->id,
                    'channel' => 'whatsapp',
                    'provider' => 'qontak',
                    'event' => $event,
                    'recipient' => $normalized,
                    'template_name' => $resolvedTemplate,
                    'body_preview' => $bodyPreview,
                    'status' => 'failed',
                    'error_message' => 'HTTP '.$res->status().': '.mb_substr($res->body(), 0, 500),
                ]);
            }

            $externalId = (string) ($res->json('data.id') ?? $res->json('id') ?? '');

            return CommunicationLog::create([
                'branch_id' => $branchId,
                'user_id' => $user?->id,
                'channel' => 'whatsapp',
                'provider' => 'qontak',
                'event' => $event,
                'recipient' => $normalized,
                'template_name' => $resolvedTemplate,
                'body_preview' => $bodyPreview,
                'status' => 'sent',
                'external_message_id' => $externalId !== '' ? $externalId : null,
                'sent_at' => now(),
            ]);
        } catch (Throwable $e) {
            return CommunicationLog::create([
                'branch_id' => $branchId,
                'user_id' => $user?->id,
                'channel' => 'whatsapp',
                'provider' => 'qontak',
                'event' => $event,
                'recipient' => $normalized,
                'template_name' => $resolvedTemplate,
                'body_preview' => $bodyPreview,
                'status' => 'failed',
                'error_message' => mb_substr($e->getMessage(), 0, 500),
            ]);
        }
    }
}
