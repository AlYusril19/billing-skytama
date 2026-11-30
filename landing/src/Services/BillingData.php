<?php

namespace Landing\Services;

use App\Models\NotificationLog;
use App\Services\Notification\NotificationService;
use App\Services\Notification\NotificationSettings;
use App\Services\PublicCatalog\PublicCatalogService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * SATU-SATUNYA pintu modul landing ke data & layanan Billing.
 *
 * - Profil perusahaan & paket: PublicCatalogService (sumber yang sama dengan
 *   API publik /api/v1/public/*). Tidak ada salinan data di modul landing.
 * - WhatsApp Gateway: driver notifikasi Billing (Fonnte) + saklar
 *   notification_whatsapp_enabled di Konfigurasi Billing.
 *
 * Semua pembacaan dibungkus try/catch: bila Billing/DB bermasalah, landing
 * tetap tampil (bagian terkait disembunyikan).
 */
class BillingData
{
    public function __construct(
        private PublicCatalogService $catalog,
        private NotificationService $notifications,
        private NotificationSettings $notificationSettings,
    ) {}

    /** @return array{name: ?string, short_name: ?string, address: ?string, phone: ?string, email: ?string, logo: ?string} */
    public function company(): array
    {
        try {
            return $this->catalog->company();
        } catch (Throwable $e) {
            Log::warning('Landing: profil perusahaan Billing tidak terbaca', ['error' => $e->getMessage()]);

            return ['name' => 'SKYTAMA', 'short_name' => 'SKYTAMA', 'address' => null, 'phone' => null, 'email' => null, 'logo' => null];
        }
    }

    /**
     * Paket aktif Billing, di-key per id.
     *
     * @return array<int, array<string, mixed>>
     */
    public function packages(): array
    {
        try {
            return collect($this->catalog->packages())->keyBy('id')->all();
        } catch (Throwable $e) {
            Log::warning('Landing: paket Billing tidak terbaca', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /** Gateway WhatsApp Billing bisa dipakai: saklar aktif & driver sungguhan (bukan "log") terkonfigurasi. */
    public function whatsappGatewayAvailable(): bool
    {
        try {
            $driver = $this->notifications->driver(NotificationLog::CHANNEL_WHATSAPP);

            return $this->notificationSettings->whatsappEnabled()
                && $driver->isConfigured()
                && $driver->name() !== 'log';
        } catch (Throwable) {
            return false;
        }
    }

    /** Kirim WA lewat gateway. false bila gagal (pemanggil memakai fallback wa.me). */
    public function sendWhatsApp(string $phone, string $message): bool
    {
        $number = NotificationService::normalizePhone($phone);
        if ($number === null) {
            return false;
        }

        try {
            $result = $this->notifications->driver(NotificationLog::CHANNEL_WHATSAPP)->send($number, $message);
            if (! $result->ok) {
                Log::warning('Landing: WA gateway gagal', ['error' => $result->error]);
            }

            return $result->ok;
        } catch (Throwable $e) {
            Log::warning('Landing: WA gateway error', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /** Kabari admin lewat Telegram Billing bila aktif (tidak wajib berhasil). */
    public function notifyAdminsTelegram(string $message): void
    {
        try {
            if (! $this->notificationSettings->telegramEnabled()) {
                return;
            }
            $driver = $this->notifications->driver(NotificationLog::CHANNEL_TELEGRAM);
            foreach ($this->notificationSettings->telegramAdminChatIds() as $chatId) {
                $driver->send($chatId, $message);
            }
        } catch (Throwable $e) {
            Log::warning('Landing: notifikasi Telegram admin gagal', ['error' => $e->getMessage()]);
        }
    }
}
