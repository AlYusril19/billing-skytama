<?php

namespace App\Services\Notification;

use App\Services\Configuration\ConfigurationService;

/**
 * Membaca pengaturan notifikasi dari tabel configurations (group "notification").
 * Kredensial provider (token) TIDAK disimpan di sini, melainkan di .env.
 */
class NotificationSettings
{
    public const TEMPLATE_INVOICE = "Yth. {nama},\n\nTagihan internet {perusahaan} periode {periode} sudah terbit.\n\nNo. Invoice : {invoice}\nLayanan     : {paket} ({layanan})\nTotal       : {tagihan}\nJatuh tempo : {jatuh_tempo}\n\nTerima kasih.";

    public const TEMPLATE_DUE = "Yth. {nama},\n\nMengingatkan tagihan internet {perusahaan} periode {periode} sebesar {sisa} akan jatuh tempo pada {jatuh_tempo}.\n\nNo. Invoice: {invoice}\n\nAbaikan pesan ini bila sudah membayar. Info: {telepon_perusahaan}";

    public const TEMPLATE_OVERDUE = "Yth. {nama},\n\nTagihan internet {perusahaan} periode {periode} sebesar {sisa} sudah lewat jatuh tempo {hari_lewat} hari (jatuh tempo {jatuh_tempo}).\n\nNo. Invoice: {invoice}\n\nMohon segera melakukan pembayaran agar layanan tidak terganggu. Info: {telepon_perusahaan}";

    public const TEMPLATE_PAYMENT = "Yth. {nama},\n\nPembayaran sebesar {dibayar} untuk invoice {invoice} (periode {periode}) telah kami terima pada {tanggal_bayar}.\nSisa tagihan: {sisa}\n\nTerima kasih - {perusahaan}";

    /** Placeholder yang dapat dipakai di template WhatsApp. */
    public const PLACEHOLDERS = [
        '{nama}' => 'nama pelanggan',
        '{alias}' => 'nama alias pelanggan (nama KTP bila alias kosong)',
        '{invoice}' => 'nomor invoice',
        '{periode}' => 'periode tagihan (mis. November 2026)',
        '{layanan}' => 'nomor layanan',
        '{paket}' => 'nama paket',
        '{tagihan}' => 'total tagihan',
        '{sisa}' => 'sisa tagihan',
        '{jatuh_tempo}' => 'tanggal jatuh tempo',
        '{hari_lewat}' => 'jumlah hari lewat jatuh tempo',
        '{dibayar}' => 'nominal pembayaran (bukti bayar)',
        '{tanggal_bayar}' => 'tanggal pembayaran (bukti bayar)',
        '{perusahaan}' => 'nama perusahaan',
        '{telepon_perusahaan}' => 'telepon perusahaan',
        '{link_bayar}' => 'link bayar online (Duitku; kosong bila nonaktif/lunas)',
        '{link_portal}' => 'link login portal pelanggan',
    ];

    public function __construct(private ConfigurationService $config) {}

    /**
     * Baris default untuk tabel configurations (dipakai migration & seeder).
     *
     * @return list<array{key: string, value: string, type: string, description: string}>
     */
    public static function defaults(): array
    {
        return array_map(fn (array $c) => [
            'key' => $c[0],
            'value' => $c[1],
            'type' => $c[2],
            'description' => $c[3],
        ], [
            ['notification_whatsapp_enabled', '0', 'boolean', 'Kirim notifikasi WhatsApp ke pelanggan'],
            ['notification_telegram_enabled', '0', 'boolean', 'Kirim notifikasi Telegram ke admin'],
            ['telegram_admin_chat_ids', '', 'string', 'Chat ID Telegram admin (pisahkan dengan koma)'],
            ['telegram_network_chat_ids', '', 'string', 'Chat ID Telegram grup jaringan/NOC untuk router down & gangguan massal (kosong = chat admin)'],
            ['notify_invoice_issued', '1', 'boolean', 'WA saat tagihan baru dibuat'],
            ['notify_due_reminder_days', '3', 'string', 'Pengingat sebelum jatuh tempo (hari, pisahkan koma)'],
            ['notify_overdue_days', '1,7', 'string', 'Pengingat setelah jatuh tempo (hari, pisahkan koma)'],
            ['notify_payment_received', '1', 'boolean', 'WA bukti pembayaran'],
            ['notify_portal_transactions', '1', 'boolean', 'WA instruksi bayar & pembayaran gagal/kedaluwarsa (portal pelanggan)'],
            ['notify_service_status', '1', 'boolean', 'WA ke pelanggan saat layanan disuspend, diaktifkan kembali, atau diputus'],
            ['template_invoice_issued', self::TEMPLATE_INVOICE, 'text', 'Template WA tagihan baru'],
            ['template_due_reminder', self::TEMPLATE_DUE, 'text', 'Template WA pengingat jatuh tempo'],
            ['template_overdue_reminder', self::TEMPLATE_OVERDUE, 'text', 'Template WA tagihan lewat jatuh tempo'],
            ['template_payment_received', self::TEMPLATE_PAYMENT, 'text', 'Template WA bukti pembayaran'],
        ]);
    }

    public function whatsappEnabled(): bool
    {
        return $this->flag('notification_whatsapp_enabled', false);
    }

    public function telegramEnabled(): bool
    {
        return $this->flag('notification_telegram_enabled', false)
            && $this->telegramAdminChatIds() !== [];
    }

    /** @return list<string> */
    public function telegramAdminChatIds(): array
    {
        return array_values(array_filter(array_map(
            'trim',
            explode(',', (string) $this->config->get('telegram_admin_chat_ids', ''))
        ), fn ($id) => $id !== ''));
    }

    /**
     * Penerima Telegram notifikasi jaringan (router down/pulih, gangguan massal).
     * Kosong → memakai chat ID admin.
     *
     * @return list<string>
     */
    public function telegramNetworkChatIds(): array
    {
        if (! $this->flag('notification_telegram_enabled', false)) {
            return [];
        }

        $ids = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) $this->config->get('telegram_network_chat_ids', ''))
        ), fn ($id) => $id !== ''));

        return $ids !== [] ? $ids : $this->telegramAdminChatIds();
    }

    public function notifyInvoiceIssued(): bool
    {
        return $this->whatsappEnabled() && $this->flag('notify_invoice_issued', true);
    }

    public function notifyPaymentReceived(): bool
    {
        return $this->whatsappEnabled() && $this->flag('notify_payment_received', true);
    }

    public function notifyPortalTransactions(): bool
    {
        return $this->whatsappEnabled() && $this->flag('notify_portal_transactions', true);
    }

    public function notifyServiceStatus(): bool
    {
        return $this->whatsappEnabled() && $this->flag('notify_service_status', true);
    }

    /** @return list<int> hari sebelum jatuh tempo */
    public function dueReminderDays(): array
    {
        return $this->days('notify_due_reminder_days', '3');
    }

    /** @return list<int> hari setelah jatuh tempo */
    public function overdueReminderDays(): array
    {
        return $this->days('notify_overdue_days', '1,7');
    }

    public function template(string $type): string
    {
        $fallback = match ($type) {
            'invoice_issued' => self::TEMPLATE_INVOICE,
            'due_reminder' => self::TEMPLATE_DUE,
            'payment_received' => self::TEMPLATE_PAYMENT,
            default => self::TEMPLATE_OVERDUE,
        };

        $key = match ($type) {
            'invoice_issued' => 'template_invoice_issued',
            'due_reminder' => 'template_due_reminder',
            'payment_received' => 'template_payment_received',
            default => 'template_overdue_reminder',
        };

        $template = trim((string) $this->config->get($key, ''));

        return $template !== '' ? $template : $fallback;
    }

    public function company(string $key, string $default = ''): string
    {
        return (string) $this->config->get($key, $default);
    }

    private function flag(string $key, bool $default): bool
    {
        return (string) $this->config->get($key, $default ? '1' : '0') === '1';
    }

    /** "3, 1,abc" → [1, 3] (unik, 0–365) */
    private function days(string $key, string $default): array
    {
        $days = array_map('intval', array_filter(
            array_map('trim', explode(',', (string) $this->config->get($key, $default))),
            fn ($v) => ctype_digit($v)
        ));

        $days = array_values(array_unique(array_filter($days, fn ($d) => $d >= 0 && $d <= 365)));
        sort($days);

        return $days;
    }
}
