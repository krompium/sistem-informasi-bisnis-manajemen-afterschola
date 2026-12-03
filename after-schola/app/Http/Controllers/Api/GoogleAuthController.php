<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CompleteProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\TurnstileVerifier;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Public parent registration (/daftar), multi-role Google Sign-In (OAuth id_token verification),
 * and post-Google profile completion (WhatsApp + UU PDP consent + optional first password).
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
        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email', ''))),
        ]);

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
            'pdp_consented_at' => now(),
            'password' => $data['password'],
            'has_password' => true,
            'is_active' => true,
        ]);
        $user->assignRole('parent');

        return $this->issueAuthResponse($user, $data['device_name'] ?? 'web-spa', 201);
    }

    /**
     * Sign in or register via Google (Gmail).
     * Existing accounts of ANY role keep their assigned roles; new accounts receive strictly "parent"
     * with has_password=false and must complete WhatsApp + UU PDP consent on /lengkapi-profil.
     */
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

            try {
                $res = Http::acceptJson()->connectTimeout(8)->timeout(15)->get($tokeninfoUrl, [
                    'id_token' => $data['id_token'],
                ]);
            } catch (ConnectionException $e) {
                Log::warning('Google tokeninfo connection failed.', ['error' => $e->getMessage()]);

                throw ValidationException::withMessages([
                    'google' => ['Tidak dapat terhubung ke server Google untuk verifikasi akun. Periksa koneksi internet server lalu coba lagi.'],
                ]);
            }

            if ($res->failed()) {
                Log::warning('Google tokeninfo rejected token.', [
                    'status' => $res->status(),
                    'error' => $res->json('error'),
                ]);

                throw ValidationException::withMessages(['google' => ['Token Google tidak valid atau sudah kedaluwarsa. Silakan ulangi login Google.']]);
            }

            $payload = $res->json();
            $aud = trim((string) ($payload['aud'] ?? ''));
            $iss = trim((string) ($payload['iss'] ?? ''));
            $verified = filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $email = Str::lower(trim((string) ($payload['email'] ?? '')));
            $googleId = trim((string) ($payload['sub'] ?? ''));

            $validIssuer = $iss === '' || in_array($iss, ['accounts.google.com', 'https://accounts.google.com'], true);

            if ($aud !== $clientId || ! $validIssuer || ! $verified || $email === '' || $googleId === '') {
                Log::warning('Google token claim mismatch.', [
                    'aud_match' => $aud === $clientId,
                    'iss_valid' => $validIssuer,
                    'email_verified' => $verified,
                ]);

                throw ValidationException::withMessages(['google' => ['Verifikasi akun Google gagal. Pastikan email Gmail terverifikasi dan Client ID sesuai.']]);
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
                $msg = 'Akun Anda telah dinonaktifkan. Hubungi HR atau Admin cabang After Schola.';

                return response()->json([
                    'code' => 'ACCOUNT_INACTIVE',
                    'message' => $msg,
                    'errors' => ['email' => [$msg]],
                ], 422);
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
                'phone' => null,
                'pdp_consented_at' => null,
                'password' => Str::random(40),
                'has_password' => false,
                'is_active' => true,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->assignRole('parent');
            $created = true;
        }

        return $this->issueAuthResponse($user->fresh(), $deviceName, $created ? 201 : 200);
    }

    /** Complete WhatsApp number, UU PDP consent, and optional first password after Google Sign-In. */
    public function completeProfile(CompleteProfileRequest $request): UserResource
    {
        $data = $request->validated();
        $user = $request->user();

        $updates = [
            'name' => trim($data['name']),
            'phone' => trim($data['phone']),
            'pdp_consented_at' => now(),
        ];

        if (! empty($data['password'])) {
            $updates['password'] = Hash::make($data['password']);
            $updates['has_password'] = true;
        }

        $user->forceFill($updates)->save();

        return new UserResource($user->fresh()->load('assignedSchools', 'branches'));
    }

    private function issueAuthResponse(User $user, string $deviceName, int $status): JsonResponse
    {
        $ttlDays = (int) config('sanctum.web_token_ttl_days', 7);
        $expiresAt = $ttlDays > 0 ? now()->addDays($ttlDays) : null;
        $token = $user->createToken($deviceName, ['*'], $expiresAt)->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user->load('assignedSchools', 'branches')),
        ], $status);
    }
}
