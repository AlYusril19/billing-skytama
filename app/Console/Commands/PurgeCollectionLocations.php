<?php

namespace App\Console\Commands;

use App\Services\Collection\LocationService;
use Illuminate\Console\Command;

/**
 * Hapus titik lokasi berkala petugas kolektif yang melewati masa simpan
 * (COLLECTION_LOCATION_RETENTION_DAYS, bawaan 90 hari). Geotag kunjungan/setoran tidak dihapus
 * karena menjadi bukti transaksi.
 */
class PurgeCollectionLocations extends Command
{
    protected $signature = 'collection:purge-locations {--days= : Masa simpan (hari), bawaan dari konfigurasi}';

    protected $description = 'Hapus lokasi berkala petugas kolektif yang melewati masa simpan';

    public function handle(LocationService $locations): int
    {
        $days = $this->option('days') !== null ? (int) $this->option('days') : null;
        $deleted = $locations->purge($days);
        $this->info("Titik lokasi dihapus: {$deleted}");

        return self::SUCCESS;
    }
}
