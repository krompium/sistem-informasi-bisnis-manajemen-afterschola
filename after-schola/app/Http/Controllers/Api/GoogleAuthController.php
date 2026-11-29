<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\TurnstileVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Public parent account registration (/daftar) and Google Sign-In (OAuth id_token verification).
 * Defaults to GOOGLE_AUTH_MODE=mock for safe local testing without Google Cloud credentials.
 */
class GoogleAuthController extends Controller
{
    public function publicConfig(): JsonResponse
    {
        return response()->json([
            'data' => [
                'google_mode' => (string) config('services.google.mode', 'mock'),
                'google_client_id' => (string) config('services.google.client_id', ''),
                'turnstile_mode' => (string) config('services.turnstile.mode', 'mock'),
                'turnstile_site_key' => (string) config('services.turnstile.site_key', ''),
            ],
        ]);
    }

    /** Standard parent self-registration with email + password (always assigns role "parent"). */
    public function registerParent(Request $request, TurnstileVerifier $turnstile): JsonResponse
    {
        $turnstile->verify($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ], [
            'email.unique' => 'Email ini sudah terdaftar. Silakan masuk menggunakan akun Anda.',
        ]);

        $user = User::create([
            'name' => trim($data['name']),
            'email' => Str::lower(trim($data['email'])),
            'phone' => trim($data['phone']),
            'password' => $data['password'],
            'is_active' => true,
        ]);
        $user->assignRole('parent');

        return $this->issueAuthResponse($user, $data['device_name'] ?? 'web-spa', 201);
    }

    /** Sign in or register via Google (Gmail). New accounts always receive strictly the "parent" role. */
    public function googleLogin(Request $request): JsonResponse
    {
        $mode = (string) config('services.google.mode', 'mock');

        if ($mode === 'mock') {
            $data = $request->validate([
                'mock_email' => ['required', 'email', 'max:150'],
                'mock_name' => ['nullable', 'string', 'max:150'],
                'device_name' => ['nullable', 'string', 'max:100'],
            ]);

            $email = Str::lower(trim($data['mock_email']));
            $name = trim((string) ($data['mock_name'] ?? '')) ?: Str::title(str_replace(['.', '_', '-'], ' ', strstr($email, '@', true) ?: 'Orang Tua'));
            $googleId = 'mock-google-'.substr(hash('sha256', $email), 0, 24);
            $avatar = null;
            $deviceName = $data['device_name'] ?? 'google-mock-spa';
        } else {
            $data = $request->validate([
                'id_token' => ['required', 'string'],
                'device_name' => ['nullable', 'string', 'max:100'],
            ]);

            $clientId = trim((string) config('services.google.client_id', ''));
            if ($clientId === '') {
                throw ValidationException::withMessages(['google' => ['GOOGLE_CLIENT_ID belum dikonfigurasi pada server.']]);
            }

            $tokeninfoUrl = (string) config('services.google.tokeninfo_url', 'https://oauth2.googleapis.com/tokeninfo');
            $res = Http::acceptJson()->timeout(10)->get($tokeninfoUrl, [
                'id_token' => $data['id_token'],
            ]);

            if ($res->failed()) {
                throw ValidationException::withMessages(['google' => ['Token Google tidak valid atau sudah kedaluwarsa.']]);
            }

            $payload = $res->json();
            $aud = (string) ($payload['aud'] ?? '');
            $verified = filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $email = Str::lower(trim((string) ($payload['email'] ?? '')));
            $googleId = trim((string) ($payload['sub'] ?? ''));

            if ($aud !== $clientId || ! $verified || $email === '' || $googleId === '') {
                throw ValidationException::withMessages(['google' => ['Verifikasi akun Google gagal. Pastikan email Gmail terverifikasi.']]);
            }

            $name = trim((string) ($payload['name'] ?? '')) ?: (strstr($email, '@', true) ?: 'Pengguna Google');
            $avatar = isset($payload['picture']) ? (string) $payload['picture'] : null;
            $deviceName = $data['device_name'] ?? 'google-spa';
        }

        $user = User::where('google_id', $googleId)
            ->orWhereRaw('LOWER(email) = ?', [$email])
            ->first();

        $created = false;
        if ($user) {
            if (! $user->is_active) {
                throw ValidationException::withMessages(['email' => ['Akun ini dinonaktifkan. Hubungi admin After Schola.']]);
            }
            $updates = [];
            if (! $user->google_id) {
                $updates['google_id'] = $googleId;
            }
            if ($avatar && ! $user->avatar_url) {
                $updates['avatar_url'] = $avatar;
            }
            if ($updates !== []) {
                $user->update($updates);
            }
            if (! $user->email_verified_at) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }
        } else {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'google_id' => $googleId,
                'avatar_url' => $avatar,
                'password' => Str::random(40),
                'is_active' => true,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->assignRole('parent');
            $created = true;
        }

        return $this->issueAuthResponse($user->fresh(), $deviceName, $created ? 201 : 200);
    }

    private function issueAuthResponse(User $user, string $deviceName, int $status): JsonResponse
    {
        $ttlDays = (int) config('sanctum.web_token_ttl_days', 7);
        $expiresAt = $ttlDays > 0 ? now()->addDays($ttlDays) : null;
        $token = $user->createToken($deviceName, ['*'], $expiresAt)->plainTextToken;

        // Flat auth response per docs/konvensi.md §3.2.
        return response()->json([
            'token' => $token,
            'user' => new UserResource($user->load('assignedSchools', 'branches')),
        ], $status);
    }
}
