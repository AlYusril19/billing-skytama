<?php

namespace App\Support;

/**
 * Daftar koneksi ke sistem lain yang bisa diatur dari web (menu Sistem → Koneksi API).
 *
 * Gudang sengaja TIDAK di sini: alamat Gudang (login semua user) diatur programmer di .env
 * (APP_URL_API, GUDANG_*), tanpa campur tangan user.
 *
 * Setiap field memetakan ke satu key config (config/services.php). Nilai dari web
 * menimpa .env; field yang dikosongkan kembali memakai .env. Field `secret`
 * disimpan terenkripsi dan tidak pernah ditampilkan ulang utuh.
 *
 * Tipe field: url | text | secret | int | bool | select.
 */
final class Integrations
{
    public const CONNECTIONS = [
        'whatsapp' => [
            'label' => 'WhatsApp (Fonnte)',
            'icon' => 'bxl-whatsapp',
            'description' => 'Pengiriman notifikasi WhatsApp ke pelanggan. Mode log = pesan hanya dicatat, tidak dikirim.',
            'fields' => [
                'driver' => ['config' => 'services.whatsapp.driver', 'env' => 'WHATSAPP_DRIVER', 'type' => 'select', 'label' => 'Status / driver',
                    'options' => ['log' => 'Nonaktif (mode log)', 'fonnte' => 'Aktif — Fonnte']],
                'fonnte_token' => ['config' => 'services.whatsapp.fonnte_token', 'env' => 'FONNTE_TOKEN', 'type' => 'secret', 'label' => 'Token Fonnte'],
                'fonnte_url' => ['config' => 'services.whatsapp.fonnte_url', 'env' => 'FONNTE_URL', 'type' => 'url', 'label' => 'URL kirim Fonnte',
                    'help' => 'Bawaan https://api.fonnte.com/send.'],
            ],
        ],
        'telegram' => [
            'label' => 'Telegram bot',
            'icon' => 'bxl-telegram',
            'description' => 'Notifikasi Telegram (gangguan jaringan, dll.). Mode log = pesan hanya dicatat, tidak dikirim.',
            'fields' => [
                'driver' => ['config' => 'services.telegram.driver', 'env' => 'TELEGRAM_DRIVER', 'type' => 'select', 'label' => 'Status / driver',
                    'options' => ['log' => 'Nonaktif (mode log)', 'telegram' => 'Aktif — Telegram Bot API']],
                'bot_token' => ['config' => 'services.telegram.bot_token', 'env' => 'TELEGRAM_BOT_TOKEN', 'type' => 'secret', 'label' => 'Token bot'],
            ],
        ],
        'duitku' => [
            'label' => 'Duitku (payment gateway)',
            'icon' => 'bx-credit-card',
            'description' => 'Pembayaran online pelanggan. Callback: {APP_URL}/api/payments/duitku/callback.',
            'fields' => [
                'enabled' => ['config' => 'services.duitku.enabled', 'env' => 'DUITKU_ENABLED', 'type' => 'bool', 'label' => 'Aktif'],
                'sandbox' => ['config' => 'services.duitku.sandbox', 'env' => 'DUITKU_SANDBOX', 'type' => 'bool', 'label' => 'Mode sandbox (server uji)'],
                'merchant_code' => ['config' => 'services.duitku.merchant_code', 'env' => 'DUITKU_MERCHANT_CODE', 'type' => 'text', 'label' => 'Merchant code'],
                'api_key' => ['config' => 'services.duitku.api_key', 'env' => 'DUITKU_API_KEY', 'type' => 'secret', 'label' => 'API key merchant'],
                'expiry_minutes' => ['config' => 'services.duitku.expiry_minutes', 'env' => 'DUITKU_EXPIRY_MINUTES', 'type' => 'int', 'min' => 5, 'max' => 10080, 'label' => 'Masa berlaku invoice (menit)'],
                'timeout' => ['config' => 'services.duitku.timeout', 'env' => 'DUITKU_TIMEOUT', 'type' => 'int', 'min' => 1, 'max' => 120, 'label' => 'Batas waktu respons (detik)'],
                'verify_callback_ip' => ['config' => 'services.duitku.verify_callback_ip', 'env' => 'DUITKU_VERIFY_CALLBACK_IP', 'type' => 'bool', 'label' => 'Tolak callback dari IP di luar daftar Duitku'],
                'fee_bearer' => ['config' => 'services.duitku.fee_bearer', 'env' => 'DUITKU_FEE_BEARER', 'type' => 'select', 'label' => 'Penanggung biaya admin',
                    'options' => ['merchant' => 'Merchant (dipotong dari dana)', 'customer' => 'Pelanggan (di atas nominal)']],
            ],
        ],
    ];

    /** @return list<string> */
    public static function services(): array
    {
        return array_keys(self::CONNECTIONS);
    }

    public static function exists(string $service): bool
    {
        return isset(self::CONNECTIONS[$service]);
    }

    /** @return array<string, array<string, mixed>> */
    public static function fields(string $service): array
    {
        return self::CONNECTIONS[$service]['fields'] ?? [];
    }

    public static function label(string $service): string
    {
        return self::CONNECTIONS[$service]['label'] ?? $service;
    }
}
