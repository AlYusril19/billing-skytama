<?php

namespace App\Console\Commands;

use App\Services\PaymentGateway\OnlinePaymentService;
use Illuminate\Console\Command;

/**
 * Rekonsiliasi harian status gateway vs Billing (Phase 12):
 * transaksi gagal/kedaluwarsa dicek ulang ke API status gateway (callback hilang),
 * dan transaksi dibayar tanpa catatan pembayaran/saldo ditandai untuk dicek admin.
 */
class ReconcileOnlinePayments extends Command
{
    protected $signature = 'payments:reconcile-online {--limit=20}';

    protected $description = 'Rekonsiliasi transaksi online (gateway) dengan pembayaran billing';

    public function handle(OnlinePaymentService $online): int
    {
        $result = $online->reconcile(max(1, min(50, (int) $this->option('limit'))));
        $this->info("Dicek ulang: {$result['rechecked']}, ternyata dibayar: {$result['recovered']}, perlu dicek admin: {$result['flagged']}.");

        return self::SUCCESS;
    }
}
