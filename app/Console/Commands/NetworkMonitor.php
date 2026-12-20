<?php

namespace App\Console\Commands;

use App\Models\NetworkRouter;
use App\Services\Network\NetworkMonitoringService;
use App\Services\Network\NetworkSyncService;
use App\Services\Network\RouterOs\RouterOsClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;

/**
 * Pemantau router dengan koneksi API tetap.
 *
 * Health check (tiap 2 menit) dan sinkronisasi secret (tiap 15 menit) memakai satu koneksi
 * per router yang dibiarkan terbuka, sehingga router hanya mencatat ±1 login API per jam
 * (saat pemantau dimulai ulang) alih-alih ±34 login per jam. Hanya membaca router.
 *
 * Dijalankan scheduler tiap menit dengan withoutOverlapping: selama satu proses masih hidup
 * (default 60 menit) tidak ada proses kedua; setelah berhenti, menit berikutnya dimulai lagi.
 */
class NetworkMonitor extends Command
{
    public const HEARTBEAT_KEY = 'network:monitor_heartbeat';

    protected $signature = 'network:monitor
        {--minutes=60 : Lama proses berjalan sebelum berhenti (lalu dimulai ulang scheduler)}
        {--health=120 : Jeda health check (detik)}
        {--sync=900 : Jeda sinkronisasi secret (detik)}
        {--iterations=0 : Batas putaran (0 = tanpa batas, untuk test)}';

    protected $description = 'Pantau router dengan koneksi API tetap (health + sync, login sekali per jalan)';

    private bool $stop = false;

    public function handle(RouterOsClient $client): int
    {
        if (extension_loaded('pcntl')) {
            $this->trap([SIGTERM, SIGINT], fn () => $this->stop = true);
        }

        $healthEvery = max(10, (int) $this->option('health'));
        $syncEvery = max(60, (int) $this->option('sync'));
        $deadline = now()->addMinutes(max(1, (int) $this->option('minutes')));
        $maxIterations = (int) $this->option('iterations');

        $nextHealth = now();
        $nextSync = now();
        $iterations = 0;
        /** @var array<int, string> router id => sidik data koneksi */
        $versions = [];

        $client->keepAlive();

        try {
            while (! $this->stop && now()->lt($deadline)) {
                $routers = NetworkRouter::query()->where('is_active', true)->orderBy('id')->get();
                $this->resetChangedRouters($client, $routers, $versions);

                if (now()->gte($nextHealth)) {
                    $monitoring = app(NetworkMonitoringService::class);
                    foreach ($routers as $router) {
                        $result = $monitoring->poll($router);
                        $this->line(now()->format('H:i:s').' '.$router->name.': '.($result['ok'] ? "online, {$result['active']} sesi" : 'GAGAL - '.$result['error']));
                    }
                    $nextHealth = now()->addSeconds($healthEvery);
                }

                if (now()->gte($nextSync)) {
                    $sync = app(NetworkSyncService::class);
                    foreach ($routers as $router) {
                        $router->refresh();
                        if ($router->last_status === NetworkRouter::STATUS_ONLINE) {
                            $sync->sync($router);
                        }
                    }
                    $nextSync = now()->addSeconds($syncEvery);
                }

                Cache::put(self::HEARTBEAT_KEY, now()->toIso8601String(), now()->addMinutes(10));

                if ($maxIterations > 0 && ++$iterations >= $maxIterations) {
                    break;
                }

                // Bulatkan ke atas (milidetik) supaya tidak bangun sepersekian detik sebelum jadwal lalu putaran terbuang.
                $wake = min($nextHealth, $nextSync, $deadline);
                Sleep::for(max(1, (int) ceil(now()->diffInMilliseconds($wake, false) / 1000)))->seconds();
            }
        } finally {
            $client->keepAlive(false);
            $client->disconnect();
        }

        return self::SUCCESS;
    }

    /**
     * Router yang datanya diubah admin (host, port, user, password) atau dinonaktifkan:
     * tutup semua koneksi agar login ulang memakai data terbaru.
     *
     * @param  \Illuminate\Support\Collection<int, NetworkRouter>  $routers
     * @param  array<int, string>  $versions
     */
    private function resetChangedRouters(RouterOsClient $client, $routers, array &$versions): void
    {
        // Bukan updated_at: kolom itu berubah setiap health check.
        $current = $routers->mapWithKeys(fn (NetworkRouter $r) => [$r->id => md5(implode('|', [
            $r->host, $r->port, (int) $r->use_ssl, $r->username, $r->timeout, (string) $r->getRawOriginal('password'),
        ]))])->all();

        if ($versions !== [] && $versions !== $current) {
            $client->keepAlive(false);
            $client->disconnect();
            $client->keepAlive();
        }

        $versions = $current;
    }
}
