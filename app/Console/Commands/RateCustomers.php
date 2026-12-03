<?php

namespace App\Console\Commands;

use App\Services\Customer\CustomerRatingService;
use Illuminate\Console\Command;

/**
 * Hitung ulang rating pelanggan semu 1–10 (tabel customer_ratings).
 * Idempoten: dijalankan berkali-kali menghasilkan baris yang sama (upsert per customer).
 */
class RateCustomers extends Command
{
    protected $signature = 'customers:rate {--customer=* : ID customer tertentu saja (boleh berulang)}';

    protected $description = 'Hitung rating pelanggan semu 1–10 untuk prioritas gangguan & kandidat undian';

    public function handle(CustomerRatingService $ratings): int
    {
        $ids = array_values(array_filter(array_map('intval', (array) $this->option('customer'))));

        $started = microtime(true);
        $result = $ratings->recalculate($ids === [] ? null : $ids);

        $this->info(sprintf(
            'Rating dihitung: %d pelanggan, dihapus (tidak memenuhi syarat): %d, versi rumus %s, %.1f dtk.',
            $result['rated'],
            $result['removed'],
            config('rating.version'),
            microtime(true) - $started
        ));

        return self::SUCCESS;
    }
}
