<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use App\Support\ResendHttpTransport;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // App API-only: tidak ada route web `password.reset`, jadi tautan reset diarahkan ke halaman SPA.
        ResetPassword::createUrlUsing(fn (User $user, string $token) => $user->passwordResetUrl($token));

        // Native Resend HTTP transport so MAIL_MAILER=resend works without external SDK packages.
        Mail::extend('resend', fn () => new ResendHttpTransport(
            (string) config('services.resend.key', ''),
            (string) config('services.resend.endpoint', 'https://api.resend.com/emails'),
        ));

        // NFR-03: 5 percobaan per menit untuk tiap kombinasi endpoint, email, dan IP. Per email supaya satu akun yang dibrute-force
        // tidak mengunci rekan sekantor di Wi-Fi yang sama (satu IP).
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(5)->by($request->path().'|'.Str::lower((string) $request->input('email')).'|'.$request->ip()));

        // Form publik (trial, waitlist, kemitraan, lamaran karir): 5 kiriman per menit per form per IP. Wajib limiter bernama:
        // `throttle:5,1` tanpa nama memakai kunci domain+IP yang sama dengan `throttle:60,1` pada GET data publik, sehingga
        // pengunjung yang sekadar membuka beberapa halaman langsung kena 429 saat mengirim form.
        RateLimiter::for('public-forms', fn (Request $request) => Limit::perMinute(5)->by('public-form|'.$request->path().'|'.$request->ip()));

        // Configure trusted reverse proxies from cached config so rate-limit IP & HTTPS detection stay accurate.
        $trustedProxies = trim((string) config('app.trusted_proxies', ''));
        if ($trustedProxies !== '') {
            TrustProxies::at(
                $trustedProxies === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $trustedProxies))))
            );
        }
    }
}
