<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY', ''),
        'endpoint' => env('RESEND_ENDPOINT', 'https://api.resend.com/emails'),
    ],

    'midtrans' => [
        // mock (simulasi lokal tanpa API key) | sandbox | production
        'mode' => env('MIDTRANS_MODE', 'mock'),
        'merchant_id' => env('MIDTRANS_MERCHANT_ID', ''),
        'client_key' => env('MIDTRANS_CLIENT_KEY', ''),
        'server_key' => env('MIDTRANS_SERVER_KEY', ''),
        // Verifikasi signature_key notifikasi (Settings > Access Keys > Signature Secret Key). Kosong = pakai Server Key.
        'signature_secret_key' => env('MIDTRANS_SIGNATURE_SECRET_KEY', ''),
        'is_production' => (bool) env('MIDTRANS_IS_PRODUCTION', false),
        'mock_secret' => env('MIDTRANS_MOCK_SECRET', 'midtrans-local-mock-secret'),
    ],

    'qontak' => [
        // log (dry-run lokal tanpa kredensial/nomor real) | qontak (live Mekari Qontak API)
        'driver' => env('QONTAK_DRIVER', 'log'),
        'base_url' => env('QONTAK_BASE_URL', 'https://service-chat.qontak.com/api/open/v1'),
        'access_token' => env('QONTAK_ACCESS_TOKEN', ''),
        'channel_integration_id' => env('QONTAK_CHANNEL_INTEGRATION_ID', ''),
        'default_template_id' => env('QONTAK_DEFAULT_TEMPLATE_ID', ''),
    ],

    'google' => [
        // mock (simulasi lokal tanpa Google Cloud Client ID) | live (verifikasi id_token resmi Google)
        'mode' => env('GOOGLE_AUTH_MODE', 'mock'),
        'client_id' => env('GOOGLE_CLIENT_ID', ''),
        'tokeninfo_url' => env('GOOGLE_TOKENINFO_URL', 'https://oauth2.googleapis.com/tokeninfo'),
    ],

    'turnstile' => [
        // mock (aman di lokal tanpa site/secret key) | live (verifikasi Cloudflare Turnstile)
        'mode' => env('TURNSTILE_MODE', 'mock'),
        'site_key' => env('TURNSTILE_SITE_KEY', ''),
        'secret_key' => env('TURNSTILE_SECRET_KEY', ''),
        'verify_url' => env('TURNSTILE_VERIFY_URL', 'https://challenges.cloudflare.com/turnstile/v0/siteverify'),
    ],

    'github' => [
        'webhook_secret' => env('GITHUB_WEBHOOK_SECRET', ''),
    ],

    'sentry' => [
        'dsn' => env('SENTRY_LARAVEL_DSN', ''),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
