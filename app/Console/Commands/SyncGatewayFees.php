<?php

namespace App\Console\Commands;

use App\Services\PaymentGateway\GatewayFeeService;
use App\Services\PaymentGateway\OnlinePaymentService;
use Illuminate\Console\Command;

/**
 * Callback Duitku tidak membawa biaya admin. Perintah ini mengambil biaya admin
 * transaksi yang sudah lunas dari API cek status Duitku (maks. --limit per jalan)
 * lalu menghitung uang bersihnya.
 */
class SyncGatewayFees extends Command
{
    protected $signature = 'payments:sync-gateway-fees {--limit=20}';

    protected $description = 'Ambil biaya admin Duitku untuk pembayaran online yang sudah lunas';

    public function handle(OnlinePaymentService $online, GatewayFeeService $fees): int
    {
        if (! $online->enabled()) {
            $this->info('Pembayaran online (Duitku) nonaktif.');

            return self::SUCCESS;
        }

        $result = $fees->syncFees(max(1, min(50, (int) $this->option('limit'))));
        $this->info("Dicek: {$result['checked']}, biaya admin terisi: {$result['filled']}.");

        return self::SUCCESS;
    }
}
