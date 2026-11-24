<?php

namespace App\Console\Commands;

use App\Services\Billing\BillingService;
use App\Services\BillingPeriod\BillingPeriodService;
use App\Services\Configuration\ConfigurationService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Phase 7 — generate billing otomatis.
 *
 * Dijalankan scheduler setiap hari (routes/console.php). Mulai tanggal
 * "auto_generate_day", periode bulan berjalan dibuat otomatis (bila belum ada)
 * lalu billing digenerate. Run berikutnya di bulan yang sama hanya menagih
 * layanan yang baru aktif, jadi aman dijalankan berulang.
 */
class GenerateMonthlyBilling extends Command
{
    protected $signature = 'billing:generate-monthly
        {--date= : Tanggal acuan YYYY-MM-DD (default: hari ini)}
        {--force : Abaikan pengaturan aktif/tanggal auto generate}';

    protected $description = 'Buat periode bulan berjalan dan generate billing otomatis';

    public function handle(
        BillingService $billingService,
        BillingPeriodService $periodService,
        ConfigurationService $configuration
    ): int {
        $date = $this->option('date')
            ? Carbon::parse($this->option('date'))->startOfDay()
            : today();

        $force = (bool) $this->option('force');

        if (! $force && (string) $configuration->get('auto_generate_enabled', '0') !== '1') {
            $this->info('Auto generate billing nonaktif (Konfigurasi → Billing).');

            return self::SUCCESS;
        }

        $day = min(28, max(1, (int) $configuration->get('auto_generate_day', 1)));

        if (! $force && $date->day < $day) {
            $this->info("Belum tanggal generate (setiap tanggal {$day}).");

            return self::SUCCESS;
        }

        $period = $periodService->findOrCreateFor($date);

        try {
            $count = $billingService->generate($period);
        } catch (\DomainException $e) {
            $this->warn($e->getMessage());

            return self::SUCCESS;
        }

        $message = "Periode {$period->code}: {$count} billing baru dibuat.";

        $this->info($message);

        if ($count > 0) {
            Log::info('[billing:generate-monthly] '.$message);
        }

        return self::SUCCESS;
    }
}
