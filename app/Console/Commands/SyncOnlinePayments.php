<?php

namespace App\Console\Commands;

use App\Services\PaymentGateway\OnlinePaymentService;
use Illuminate\Console\Command;

/**
 * Cadangan bila callback Duitku tidak sampai: cek status transaksi pending
 * (maks. --limit per jalan) dan tandai invoice yang sudah lama kedaluwarsa.
 */
class SyncOnlinePayments extends Command
{
    protected $signature = 'payments:sync-online {--limit=20}';

    protected $description = 'Sinkronkan status pembayaran online pending dengan Duitku';

    public function handle(OnlinePaymentService $online): int
    {
        if (! $online->enabled()) {
            $this->info('Pembayaran online (Duitku) nonaktif.');

            return self::SUCCESS;
        }

        $result = $online->syncPending(max(1, min(50, (int) $this->option('limit'))));
        $this->info("Dicek: {$result['checked']}, lunas: {$result['paid']}.");

        return self::SUCCESS;
    }
}
