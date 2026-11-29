<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/** Cloudflare Turnstile anti-bot verifier (mock mode passes locally; live mode verifies via siteverify). */
class TurnstileVerifier
{
    public function verify(Request $request): void
    {
        $mode = (string) config('services.turnstile.mode', 'mock');
        $secret = trim((string) config('services.turnstile.secret_key', ''));

        if ($mode !== 'live' || $secret === '') {
            return;
        }

        $token = trim((string) $request->input('cf_turnstile_response', ''));
        if ($token === '') {
            throw ValidationException::withMessages([
                'cf_turnstile_response' => ['Verifikasi keamanan anti-bot wajib diselesaikan.'],
            ]);
        }

        $url = (string) config('services.turnstile.verify_url', 'https://challenges.cloudflare.com/turnstile/v0/siteverify');
        $res = Http::asForm()->timeout(10)->post($url, [
            'secret' => $secret,
            'response' => $token,
            'remoteip' => $request->ip(),
        ]);

        if ($res->failed() || ! (bool) $res->json('success', false)) {
            throw ValidationException::withMessages([
                'cf_turnstile_response' => ['Verifikasi anti-bot gagal atau kedaluwarsa. Muat ulang dan coba lagi.'],
            ]);
        }
    }
}
