<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** Cloudflare Turnstile anti-bot verifier (mock passes locally; live verifies via siteverify). */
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

        try {
            $res = Http::asForm()->connectTimeout(5)->timeout(10)->post($url, [
                'secret' => $secret,
                'response' => $token,
                'remoteip' => $request->ip(),
            ]);
        } catch (ConnectionException $e) {
            Log::warning('Turnstile siteverify connection failed.', ['error' => $e->getMessage()]);

            throw ValidationException::withMessages([
                'cf_turnstile_response' => ['Layanan verifikasi anti-bot sedang tidak dapat dihubungi. Periksa koneksi internet server lalu coba lagi.'],
            ]);
        }

        if ($res->failed() || ! (bool) $res->json('success', false)) {
            Log::warning('Turnstile verification rejected.', [
                'status' => $res->status(),
                'error_codes' => $res->json('error-codes'),
            ]);

            throw ValidationException::withMessages([
                'cf_turnstile_response' => ['Verifikasi anti-bot gagal atau kedaluwarsa. Muat ulang dan coba lagi.'],
            ]);
        }
    }
}
