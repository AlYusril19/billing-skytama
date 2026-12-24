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
    // Penagihan kolektif offline (PWA / APK petugas).
    'collection' => [
        // Bila tidak sinkron lebih lama dari ini, app menolak input baru sampai sinkron.
        'offline_max_hours' => (int) env('COLLECTION_OFFLINE_MAX_HOURS', 24),
        // Lokasi petugas saat bertugas (APK): interval titik & lama simpan (UU PDP: batasi seperlunya).
        'location_interval_minutes' => (int) env('COLLECTION_LOCATION_INTERVAL_MINUTES', 10),
        'location_retention_days' => (int) env('COLLECTION_LOCATION_RETENTION_DAYS', 90),
    ],

    'gudang' => [
        'url' => env('APP_URL_API'),
        // Alamat Gudang yang bisa dibuka browser user (untuk foto profil dari storage Gudang).
        // Kosong = sama dengan APP_URL_API.
        'public_url' => env('GUDANG_PUBLIC_URL'),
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

    /*
    | Payment gateway Duitku (pembayaran online pelanggan). Kredensial hanya
    | di .env. DUITKU_SANDBOX=true memakai server uji Duitku.
    | Callback: {APP_URL}/api/payments/duitku/callback (harus dapat diakses publik).
    */
    'duitku' => [
        'enabled' => (bool) env('DUITKU_ENABLED', false),
        'sandbox' => (bool) env('DUITKU_SANDBOX', true),
        'merchant_code' => env('DUITKU_MERCHANT_CODE'),
        'api_key' => env('DUITKU_API_KEY'),
        // Masa berlaku invoice di Duitku (menit). Link di aplikasi tetap bisa dipakai; invoice baru dibuat otomatis.
        'expiry_minutes' => (int) env('DUITKU_EXPIRY_MINUTES', 1440),
        // Tolak callback dari IP di luar daftar resmi Duitku (aktifkan di production bila server tidak di belakang proxy).
        'verify_callback_ip' => (bool) env('DUITKU_VERIFY_CALLBACK_IP', false),
        'callback_ips' => [
            'production' => ['182.23.85.14', '103.177.101.190', '182.23.85.8', '182.23.85.9', '182.23.85.10', '182.23.85.13', '103.177.101.184', '103.177.101.185', '103.177.101.186', '103.177.101.189'],
            'sandbox' => ['182.23.85.11', '182.23.85.12', '103.177.101.187', '103.177.101.188'],
        ],
        'timeout' => (int) env('DUITKU_TIMEOUT', 15),
        // Siapa yang menanggung biaya admin Duitku (sesuai setelan akun merchant):
        // merchant = dipotong dari dana yang diterima (uang bersih = nominal − biaya admin),
        // customer = dibayar pelanggan di atas nominal (uang bersih = nominal).
        'fee_bearer' => env('DUITKU_FEE_BEARER', 'merchant') === 'customer' ? 'customer' : 'merchant',
    ],

    /*
    | Phase 11 — MikroTik / PPPoE. Kredensial router disimpan per router di
    | database (terenkripsi APP_KEY), bukan di .env.
    */
    'routeros' => [
        // Verifikasi sertifikat API-SSL. Router MikroTik umumnya self-signed → false; aman bila lewat VPN.
        'verify_tls' => (bool) env('ROUTEROS_VERIFY_TLS', false),
        // Nama antrian job tindakan jaringan.
        'queue' => env('NETWORK_QUEUE', 'network'),
        // true = scheduler ikut menjalankan worker antrian tiap menit (XAMPP / tanpa supervisor).
        'scheduler_worker' => (bool) env('NETWORK_SCHEDULER_WORKER', true),
        // Percobaan maksimum bila router tidak dapat dihubungi.
        'max_attempts' => (int) env('NETWORK_MAX_ATTEMPTS', 3),
        // Router dianggap mati & admin diberi tahu setelah tidak terlihat selama (menit).
        // true = network:monitor (koneksi API tetap, ±1 login/jam per router) menggantikan
        // network:health & network:sync terjadwal yang login setiap kali jalan.
        'persistent_monitor' => (bool) env('NETWORK_PERSISTENT_MONITOR', true),
        'offline_alert_minutes' => (int) env('NETWORK_OFFLINE_ALERT_MINUTES', 10),
        // Monitoring client: PPPoE terputus lebih lama dari ini (menit) baru dihitung "down".
        'client_down_grace_minutes' => (int) env('NETWORK_CLIENT_DOWN_GRACE_MINUTES', 5),
        // Dugaan gangguan massal per desa / router: minimal N client down DAN ≥ persen client terpantau.
        'outage_min_clients' => (int) env('NETWORK_OUTAGE_MIN_CLIENTS', 3),
        'outage_min_percent' => (int) env('NETWORK_OUTAGE_MIN_PERCENT', 30),
        // Suspend layanan yang BELUM dipetakan: true = ditolak, false = hanya status Billing (perilaku lama).
        'require_mapping' => (bool) env('NETWORK_REQUIRE_MAPPING', false),
    ],

    // Monitoring IP client layanan dedicated (tanpa PPPoE), dijalankan dari server billing.
    'dedicated_monitor' => [
        // Jumlah paket ping / percobaan TCP per pengecekan dan batas tunggu per paket (detik).
        'probe_count' => (int) env('DEDICATED_PROBE_COUNT', 3),
        'probe_timeout' => (int) env('DEDICATED_PROBE_TIMEOUT', 2),
        // Gagal terus lebih lama dari ini (menit) baru dihitung "down" & dicatat ke riwayat.
        'down_grace_minutes' => (int) env('DEDICATED_DOWN_GRACE_MINUTES', 3),
        // Hasil cek lebih tua dari ini (menit) = status tidak diketahui (scheduler mati).
        'stale_minutes' => (int) env('DEDICATED_STALE_MINUTES', 10),
        // Jumlah proses ping yang dijalankan bersamaan.
        'concurrency' => (int) env('DEDICATED_PROBE_CONCURRENCY', 20),
        // Port bawaan metode TCP connect (dipakai bila ICMP diblokir).
        'default_tcp_port' => (int) env('DEDICATED_DEFAULT_TCP_PORT', 80),
    ],

    'billing_api' => [
        'key' => env('BILLING_API_KEY'),
        // Hak akses API key (Phase 10), dipisah koma. Kosong = hanya baca (semua *.view).
        'permissions' => env('BILLING_API_PERMISSIONS'),
    ],

    // API baca-saja untuk web finance (docs/API-FINANCE-V1.md).
    'finance_api' => [
        // Hanya berlaku di production. Matikan bila server di belakang proxy yang tidak meneruskan status HTTPS.
        'require_https' => (bool) env('FINANCE_API_REQUIRE_HTTPS', true),
        'per_minute' => (int) env('FINANCE_API_PER_MINUTE', 120),
        'proof_url_minutes' => 10,
    ],

];
