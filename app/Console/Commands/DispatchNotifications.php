<?php

namespace App\Console\Commands;

use App\Services\Notification\NotificationService;
use Illuminate\Console\Command;

/**
 * Mengirim pesan notifikasi yang masih menunggu di antrian.
 * Dijadwalkan setiap menit pada jam 07:00–21:00 WIB (lihat routes/console.php).
 */
class DispatchNotifications extends Command
{
    protected $signature = 'notifications:dispatch
                            {--limit=30 : Maksimal pesan per proses}';

    protected $description = 'Kirim antrian notifikasi WhatsApp / Telegram';

    public function handle(NotificationService $notifications): int
    {
        $result = $notifications->dispatchPending(max(1, (int) $this->option('limit')));

        $this->info("Terkirim: {$result['sent']}, gagal: {$result['failed']}.");

        return self::SUCCESS;
    }
}
