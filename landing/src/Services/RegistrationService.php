<?php

namespace Landing\Services;

use Landing\Support\LandingSettings;
use Landing\Support\WhatsAppLink;

/**
 * Pendaftaran pasang baru dari website (Phase 13).
 *
 * Data pendaftar TIDAK disimpan (keputusan user, sama seperti website lama).
 * Alur:
 * 1. WA Gateway Billing aktif & diizinkan di pengaturan landing →
 *    kirim data pendaftaran ke WA Admin + konfirmasi ke WA pendaftar.
 *    Berhasil bila pesan ke Admin terkirim.
 * 2. Gateway nonaktif / gagal → pengunjung diarahkan ke chat WA Admin
 *    (wa.me) dengan pesan otomatis berisi data form.
 * Di kedua kasus link wa.me tetap diberikan, jadi pengunjung selalu bisa
 * menghubungi Admin.
 */
class RegistrationService
{
    public const CHANNEL_GATEWAY = 'gateway';

    public const CHANNEL_WHATSAPP_LINK = 'whatsapp_link';

    public function __construct(
        private SiteContent $content,
        private BillingData $billing,
        private LandingSettings $settings,
    ) {}

    /**
     * @param  array{name: string, whatsapp: string, address: string, package_slug: string, location?: ?string, notes?: ?string}  $data  sudah tervalidasi
     * @return array{channel: string, whatsapp_url: ?string, package: string}
     */
    public function submit(array $data): array
    {
        $package = $this->content->package($data['package_slug']);
        $packageLabel = $package ? $package['name'].' — Rp'.number_format($package['monthly_price'], 0, ',', '.').'/bulan' : '-';
        $message = $this->adminMessage($data, $packageLabel);
        $adminNumber = $this->content->whatsappNumber('admin');
        $link = WhatsAppLink::to($adminNumber, $message);

        $channel = self::CHANNEL_WHATSAPP_LINK;
        if ($adminNumber && $this->settings->enabled('use_whatsapp_gateway') && $this->billing->whatsappGatewayAvailable()) {
            if ($this->billing->sendWhatsApp($adminNumber, "📥 Pendaftaran baru dari website\n\n".$message)) {
                $channel = self::CHANNEL_GATEWAY;
                $this->billing->sendWhatsApp($data['whatsapp'], $this->visitorMessage($data, $packageLabel));
            }
        }

        $this->billing->notifyAdminsTelegram("Pendaftaran baru dari website\n\n".$message);

        return ['channel' => $channel, 'whatsapp_url' => $link, 'package' => $packageLabel];
    }

    /** Format pesan sesuai brief Phase 13. Semua isian dibersihkan & dibatasi panjangnya. */
    public function adminMessage(array $data, string $packageLabel): string
    {
        $brand = $this->content->company()['brand'];
        $c = fn (?string $v, int $limit = 200, bool $multi = false) => WhatsAppLink::clean($v, $limit, $multi) ?: '-';

        return implode("\n", [
            "Halo Admin {$brand}, saya ingin mendaftar layanan internet.",
            '',
            'Nama: '.$c($data['name'], 100),
            'Nomor WhatsApp: '.$c($data['whatsapp'], 20),
            'Alamat pemasangan: '.$c($data['address'], 300),
            'Paket internet: '.$c($packageLabel, 120),
            'Lokasi: '.$c($data['location'] ?? null, 300),
            'Catatan: '.$c($data['notes'] ?? null, 500, true),
            '',
            'Mohon informasi lebih lanjut mengenai pendaftaran dan ketersediaan jaringan.',
        ]);
    }

    private function visitorMessage(array $data, string $packageLabel): string
    {
        $brand = $this->content->company()['brand'];

        return implode("\n", [
            'Halo '.WhatsAppLink::clean($data['name'], 100).',',
            '',
            "Terima kasih telah mendaftar layanan internet {$brand}.",
            'Paket pilihan: '.WhatsAppLink::clean($packageLabel, 120),
            'Alamat pemasangan: '.WhatsAppLink::clean($data['address'], 300),
            '',
            'Tim kami akan segera menghubungi Anda untuk pengecekan jaringan dan jadwal pemasangan.',
        ]);
    }
}
