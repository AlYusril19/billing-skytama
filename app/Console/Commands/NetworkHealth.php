<?php

namespace App\Console\Commands;

use App\Models\NetworkRouter;
use App\Services\Network\NetworkMonitoringService;
use Illuminate\Console\Command;

/** Health check semua router aktif (status online, versi, CPU/memori, sesi PPPoE aktif). */
class NetworkHealth extends Command
{
    protected $signature = 'network:health {--router= : ID router tertentu}';

    protected $description = 'Cek kesehatan router MikroTik dan status online PPPoE';

    public function handle(NetworkMonitoringService $monitoring): int
    {
        $routers = NetworkRouter::query()
            ->where('is_active', true)
            ->when($this->option('router'), fn ($q, $id) => $q->whereKey($id))
            ->orderBy('id')
            ->get();

        foreach ($routers as $router) {
            $result = $monitoring->poll($router);
            $this->line($router->name.': '.($result['ok'] ? "online, {$result['active']} sesi aktif" : 'GAGAL - '.$result['error']));
        }

        return self::SUCCESS;
    }
}
