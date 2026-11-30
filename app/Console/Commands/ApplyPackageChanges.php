<?php

namespace App\Console\Commands;

use App\Services\CustomerService\PackageChangeService;
use Illuminate\Console\Command;

/**
 * Terapkan jadwal ubah paket (downgrade siklus berikutnya) yang tanggal
 * efektifnya sudah tiba. Dijadwalkan harian (lihat routes/console.php).
 */
class ApplyPackageChanges extends Command
{
    protected $signature = 'services:apply-package-changes';

    protected $description = 'Terapkan jadwal ubah paket layanan yang sudah jatuh tanggal efektif';

    public function handle(PackageChangeService $changes): int
    {
        $count = $changes->applyDue(today());

        $this->info("Ubah paket diterapkan: {$count}.");

        return self::SUCCESS;
    }
}
