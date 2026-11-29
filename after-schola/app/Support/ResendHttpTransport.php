<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MessageConverter;

/** Native Resend HTTP API mail transport using Laravel Http client (zero extra Composer packages). */
class ResendHttpTransport extends AbstractTransport
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $endpoint = 'https://api.resend.com/emails',
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        if (trim($this->apiKey) === '') {
            throw new RuntimeException('RESEND_API_KEY belum dikonfigurasi.');
        }

        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $from = $email->getFrom()[0] ?? null;
        $fromFormatted = $from
            ? ($from->getName() !== '' ? sprintf('%s <%s>', $from->getName(), $from->getAddress()) : $from->getAddress())
            : config('mail.from.address');

        $payload = [
            'from' => $fromFormatted,
            'to' => array_map(fn (Address $a) => $a->getAddress(), $email->getTo()),
            'subject' => (string) $email->getSubject(),
        ];

        if ($cc = $email->getCc()) {
            $payload['cc'] = array_map(fn (Address $a) => $a->getAddress(), $cc);
        }
        if ($bcc = $email->getBcc()) {
            $payload['bcc'] = array_map(fn (Address $a) => $a->getAddress(), $bcc);
        }
        if ($html = $email->getHtmlBody()) {
            $payload['html'] = (string) $html;
        }
        if ($text = $email->getTextBody()) {
            $payload['text'] = (string) $text;
        }

        $response = Http::withToken($this->apiKey)
            ->acceptJson()
            ->timeout(15)
            ->post($this->endpoint, $payload);

        if ($response->failed()) {
            throw new RuntimeException('Resend API error ('.$response->status().'): '.$response->body());
        }
    }

    public function __toString(): string
    {
        return 'resend-http';
    }
}
