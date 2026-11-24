<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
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

    // start konfig by develop
    'gudang' => [
        'url' => env('APP_URL_API'),
        // Batas waktu request ke Gudang (detik). Gudang mati → pesan jelas, bukan menggantung.
        'connect_timeout' => (int) env('GUDANG_CONNECT_TIMEOUT', 5),
        'timeout' => (int) env('GUDANG_TIMEOUT', 10),
        // Lama token yang di-logout tetap ditolak di sisi billing (hari).
        'revoked_token_ttl_days' => (int) env('GUDANG_REVOKED_TOKEN_TTL_DAYS', 30),
        // Interval cek ulang session web ke Gudang (detik): user nonaktif → logout.
        'session_check_interval' => (int) env('GUDANG_SESSION_CHECK_INTERVAL', 300),
    ],

    /*
    | API key untuk aplikasi eksternal yang mengakses Billing API
    | (header: X-API-Key). Kosong = API ditolak seluruhnya.
    */
    /*
    | Notifikasi (Phase 8). Token provider hanya di .env, tidak di database.
    | WHATSAPP_DRIVER : log (default, hanya dicatat ke laravel.log) | fonnte
    | TELEGRAM_DRIVER : log (default) | telegram
    */
    'whatsapp' => [
        'driver' => env('WHATSAPP_DRIVER', 'log'),
        'fonnte_token' => env('FONNTE_TOKEN'),
        'fonnte_url' => env('FONNTE_URL', 'https://api.fonnte.com/send'),
    ],

    'telegram' => [
        'driver' => env('TELEGRAM_DRIVER', 'log'),
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
    ],

    'billing_api' => [
        'key' => env('BILLING_API_KEY'),
        // Hak akses API key (Phase 10), dipisah koma. Kosong = hanya baca (semua *.view).
        'permissions' => env('BILLING_API_PERMISSIONS'),
    ],

];
