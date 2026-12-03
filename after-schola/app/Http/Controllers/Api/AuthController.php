<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Login: email + password -> token Sanctum.
     * Detects Google-only accounts (has_password=false), pending trial accounts, and inactive accounts clearly.
     */
    public function login(Request $request): JsonResponse
    {
        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email', ''))),
        ]);

        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['sometimes', 'string'],
        ]);

        $email = Str::lower(trim($data['email']));
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => ['Email atau password salah.'],
            ]);
        }

        if (! $user->is_active) {
            $msg = 'Akun Anda telah dinonaktifkan. Hubungi HR atau Admin cabang After Schola.';

            return response()->json([
                'code' => 'ACCOUNT_INACTIVE',
                'message' => $msg,
                'errors' => ['email' => [$msg]],
            ], 422);
        }

        if (! Hash::check($data['password'], $user->password)) {
            if (! $user->hasLocalPassword()) {
                if ($user->google_id !== null) {
                    $msg = 'Akun ini terdaftar lewat Google dan belum memiliki kata sandi. Silakan masuk dengan tombol Google atau buat kata sandi terlebih dahulu.';

                    return response()->json([
                        'code' => 'GOOGLE_ONLY_ACCOUNT',
                        'message' => $msg,
                        'errors' => ['email' => [$msg]],
                    ], 422);
                }

                $msg = 'Akun ini belum mengatur kata sandi. Buka tautan Atur Password di email Anda atau klik kirim ulang tautan di bawah ini.';

                return response()->json([
                    'code' => 'PASSWORD_NOT_SET',
                    'message' => $msg,
                    'errors' => ['email' => [$msg]],
                ], 422);
            }

            throw ValidationException::withMessages([
                'email' => ['Email atau password salah.'],
            ]);
        }

        // Self-heal has_password if a legacy backfilled account actually logged in with a valid password.
        if (! $user->hasLocalPassword()) {
            $user->forceFill(['has_password' => true])->save();
        }

        // Web SPA login tokens expire automatically per config; integration tokens are issued separately.
        $ttlDays = (int) config('sanctum.web_token_ttl_days', 7);
        $expiresAt = $ttlDays > 0 ? now()->addDays($ttlDays) : null;
        $token = $user->createToken($data['device_name'] ?? 'web', ['*'], $expiresAt)->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user->load('assignedSchools', 'branches')),
        ]);
    }

    /**
     * Data user yang sedang login (untuk routing dashboard per role).
     */
    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('assignedSchools', 'branches'));
    }

    /**
     * Update own profile (name and phone for any authenticated role).
     */
    public function updateProfile(Request $request): UserResource
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $user = $request->user();
        $user->update($data);

        return new UserResource($user->fresh()->load('assignedSchools', 'branches'));
    }

    /**
     * Change own password OR set first-ever password for Google-only accounts (without current_password).
     */
    public function updatePassword(Request $request): JsonResponse
    {
        $user = $request->user();
        $hasPassword = $user->hasLocalPassword();

        if ($hasPassword) {
            $data = $request->validate([
                'current_password' => ['required', 'string'],
                'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
            ]);

            if (! Hash::check($data['current_password'], $user->password)) {
                throw ValidationException::withMessages([
                    'current_password' => ['Password saat ini tidak sesuai.'],
                ]);
            }
        } else {
            $data = $request->validate([
                'password' => ['required', 'string', 'min:8', 'confirmed'],
            ]);
        }

        $user->forceFill([
            'password' => Hash::make($data['password']),
            'has_password' => true,
        ])->save();
        $user->setRememberToken(Str::random(60));

        $currentTokenId = $user->currentAccessToken()?->id;
        $user->tokens()->when($currentTokenId, fn ($q) => $q->whereKeyNot($currentTokenId))->delete();

        return response()->json([
            'message' => $hasPassword
                ? 'Password berhasil diperbarui.'
                : 'Kata sandi akun berhasil dibuat. Kini Anda dapat masuk menggunakan Email & Kata Sandi maupun Google.',
            'user' => new UserResource($user->fresh()->load('assignedSchools', 'branches')),
        ]);
    }

    /**
     * Logout: cabut token yang sedang dipakai.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logout berhasil.']);
    }

    /**
     * Kirim link reset / buat kata sandi ke email.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email', ''))),
        ]);
        $request->validate(['email' => ['required', 'email']]);

        Password::sendResetLink($request->only('email'));

        // Return the same response whether the email exists or not to prevent account enumeration.
        return response()->json(['message' => 'Jika email terdaftar, tautan atur ulang password telah dikirim.']);
    }

    /**
     * Reset / set password dengan token email.
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email', ''))),
        ]);
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'has_password' => true,
                ])->save();
                $user->setRememberToken(Str::random(60));
                $user->tokens()->delete();
            }
        );

        if ($status !== Password::PasswordReset) {
            throw ValidationException::withMessages(['email' => [__($status)]]);
        }

        return response()->json(['message' => __($status)]);
    }
}
