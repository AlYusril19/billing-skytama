<?php

namespace App\Console\Commands;

use App\Models\NetworkRouter;
use App\Services\Network\NetworkSyncService;
use Illuminate\Console\Command;

/** Sinkronisasi PPPoE hanya-baca dari semua router aktif. */
class NetworkSync extends Command
{
    protected $signature = 'network:sync {--router= : ID router tertentu}';

    protected $description = 'Sinkronkan status PPPoE secret & sesi aktif dari router (hanya baca)';

    public function handle(NetworkSyncService $sync): int
    {
        $routers = NetworkRouter::query()
            ->where('is_active', true)
            ->when($this->option('router'), fn ($q, $id) => $q->whereKey($id))
            ->orderBy('id')
            ->get();

        foreach ($routers as $router) {
            $log = $sync->sync($router);

            $this->line($router->name.': '.($log->status === 'succeeded'
                ? "{$log->secrets_count} secret, {$log->matched_count} cocok, {$log->unmatched_secrets_count} belum dipetakan, {$log->missing_secrets_count} hilang"
                : 'GAGAL - '.$log->error));
        }

        return self::SUCCESS;
    }
}
