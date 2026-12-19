<?php

namespace App\Services\Network;

use App\Models\NetworkMonitorEvent;
use App\Models\NetworkRouter;
use App\Models\NetworkSyncLog;
use App\Models\ServiceConnection;
use App\Services\Network\RouterOs\RouterOsException;

/**
 * Health check router: identity, versi, CPU/memori/uptime, jumlah sesi aktif.
 * Sekaligus menyegarkan status online PPPoE layanan yang dipetakan.
 *
 * Disimpan dengan saveQuietly() agar polling rutin tidak membanjiri audit trail;
 * riwayat hanya dicatat ke network_sync_logs saat gagal atau status berubah.
 */
class NetworkMonitoringService
{
    public function __construct(
        private PppoeService $pppoe,
        private ClientMonitoringService $clients,
        private NetworkAlertService $alerts,
    ) {}

    /** @return array{ok: bool, error?: string, identity?: string|null, version?: string|null, active?: int, profiles?: list<string>} */
    public function poll(NetworkRouter $router, ?int $userId = null, bool $alert = true): array
    {
        $startedAt = now();
        $previous = $router->last_status;
        $wasAlerted = $router->offline_alerted_at !== null;
        $client = $this->pppoe->client();

        try {
            $identity = $client->run($router, '/system/identity/print')[0]['name'] ?? null;
            $resource = $client->run($router, '/system/resource/print')[0] ?? [];
            $active = $this->pppoe->activeSessions($router);
            $profiles = $this->pppoe->profileNames($router);

            $router->forceFill([
                'identity' => $identity,
                'routeros_version' => $resource['version'] ?? null,
                'last_status' => NetworkRouter::STATUS_ONLINE,
                'last_seen_at' => now(),
                'last_checked_at' => now(),
                'last_error' => filled($router->isolation_profile) && ! in_array($router->isolation_profile, $profiles, true)
                    ? "Profile isolir \"{$router->isolation_profile}\" tidak ditemukan di router."
                    : null,
                'health' => array_filter([
                    'cpu_load' => $resource['cpu-load'] ?? null,
                    'free_memory' => $resource['free-memory'] ?? null,
                    'total_memory' => $resource['total-memory'] ?? null,
                    'uptime' => \App\Support\RouterOsUptime::days($resource['uptime'] ?? null),
                    'board_name' => $resource['board-name'] ?? null,
                    'architecture' => $resource['architecture-name'] ?? null,
                ], fn ($v) => $v !== null),
                'active_sessions' => count($active),
                'offline_alerted_at' => null,
            ])->saveQuietly();

            $this->refreshOnline($router, $active);
            $this->closeRouterEvent($router, $wasAlerted);

            if ($previous !== NetworkRouter::STATUS_ONLINE) {
                $this->log($router, 'succeeded', $startedAt, $userId, count($active));
            }

            return [
                'ok' => true,
                'identity' => $identity,
                'version' => $router->routeros_version,
                'active' => count($active),
                'profiles' => $profiles,
            ];
        } catch (RouterOsException $e) {
            $router->forceFill([
                'last_status' => NetworkRouter::STATUS_OFFLINE,
                'last_checked_at' => now(),
                'last_error' => mb_substr($e->getMessage(), 0, 500),
            ])->saveQuietly();

            $this->log($router, 'failed', $startedAt, $userId, null, $e->getMessage());

            if ($alert) {
                $this->maybeAlert($router);
            }

            return ['ok' => false, 'error' => $e->getMessage()];
        } finally {
            $client->disconnect();
        }
    }

    /**
     * Perbarui status online layanan dari daftar /ppp/active.
     *
     * @param  list<array<string, string>>  $active
     */
    public function refreshOnline(NetworkRouter $router, array $active): void
    {
        // Cocok persis dulu; bila tidak ada, cocok longgar (huruf besar-kecil,
        // spasi tepi, atau nama berformat interface "<pppoe-NAMA>").
        $now = now();
        $byName = [];
        $byKey = [];
        foreach ($active as $session) {
            if (filled($session['name'] ?? null)) {
                $byName[$session['name']] ??= $session;
                $byKey[PppoeService::nameKey($session['name'])] ??= $session;
            }
        }

        ServiceConnection::query()
            ->where('network_router_id', $router->id)
            ->whereNotNull('pppoe_username')
            ->with([
                'customerService:id,customer_id,service_number,status',
                'customerService.customer' => fn ($q) => $q->withTrashed()->select('id', 'name', 'alias', 'village', 'deleted_at'),
            ])
            ->get()
            ->each(function (ServiceConnection $connection) use ($router, $byName, $byKey, $now) {
                $connection->setRelation('router', $router);
                $session = $byName[$connection->pppoe_username]
                    ?? $byKey[PppoeService::nameKey($connection->pppoe_username)]
                    ?? null;

                $this->clients->observe($connection, $session, $now);
            });

        $this->clients->detectAreaOutages();
    }

    /** Router merespons lagi: tutup riwayat down & kabari bila sebelumnya sudah diumumkan down. */
    private function closeRouterEvent(NetworkRouter $router, bool $wasAlerted): void
    {
        $event = NetworkMonitorEvent::query()->open()
            ->where('kind', NetworkMonitorEvent::KIND_ROUTER)
            ->where('network_router_id', $router->id)
            ->latest('id')
            ->first();

        if (! $event) {
            return;
        }

        $event->close('up');

        if ($wasAlerted) {
            $this->alerts->routerRecovered($router, $event);
        }
    }

    /** Beri tahu admin sekali saat router tidak terlihat melewati batas menit. */
    private function maybeAlert(NetworkRouter $router): void
    {
        if ($router->offline_alerted_at !== null || ! $router->is_active) {
            return;
        }

        $minutes = max(1, (int) config('services.routeros.offline_alert_minutes', 10));
        $since = $router->last_seen_at ?? $router->created_at;

        if ($since !== null && $since->gt(now()->subMinutes($minutes))) {
            return;
        }

        $router->forceFill(['offline_alerted_at' => now()])->saveQuietly();

        $event = NetworkMonitorEvent::create([
            'kind' => NetworkMonitorEvent::KIND_ROUTER,
            'network_router_id' => $router->id,
            'group_type' => 'router',
            'group_key' => (string) $router->id,
            'label' => $router->name,
            'started_at' => $since ?? now(),
            'details' => array_filter(['host' => $router->host, 'error' => $router->last_error]),
        ]);

        $this->alerts->routerDown($router, $event);
    }

    private function log(NetworkRouter $router, string $status, $startedAt, ?int $userId, ?int $active, ?string $error = null): void
    {
        NetworkSyncLog::create([
            'network_router_id' => $router->id,
            'type' => NetworkSyncLog::TYPE_HEALTH,
            'status' => $status,
            'started_at' => $startedAt,
            'finished_at' => now(),
            'active_count' => $active,
            'error' => $error ? mb_substr($error, 0, 1000) : null,
            'triggered_by' => $userId,
        ]);
    }
}
