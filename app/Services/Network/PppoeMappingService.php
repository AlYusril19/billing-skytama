<?php

namespace App\Services\Network;

use App\Models\CustomerService;
use App\Models\NetworkAction;
use App\Models\NetworkRouter;
use App\Models\ServiceConnection;
use App\Services\Audit\AuditLogger;
use App\Services\Network\RouterOs\RouterOsException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pemetaan layanan → router + PPPoE secret. Pemetaan selalu dikonfirmasi
 * admin dan divalidasi langsung ke router (secret harus ada).
 */
class PppoeMappingService
{
    public function __construct(
        private PppoeService $pppoe,
        private NetworkSyncService $sync,
        private ClientMonitoringService $monitor,
        private AuditLogger $audit,
    ) {}

    /**
     * @throws ValidationException
     */
    public function map(CustomerService $service, NetworkRouter $router, string $username, ?string $notes = null): ServiceConnection
    {
        $username = trim($username);
        $this->assertNoOpenAction($service);

        if ($service->isDedicated()) {
            throw ValidationException::withMessages(['pppoe_username' => 'Layanan dedicated tidak memakai PPPoE. Atur monitoring IP client di halaman Monitoring IP Dedicated.']);
        }

        if (! $router->is_active) {
            throw ValidationException::withMessages(['network_router_id' => 'Router nonaktif tidak dapat dipakai untuk pemetaan.']);
        }

        $taken = ServiceConnection::query()
            ->where('network_router_id', $router->id)
            ->where('pppoe_username', $username)
            ->where('customer_service_id', '!=', $service->id)
            ->with('customerService:id,service_number')
            ->first();

        if ($taken) {
            throw ValidationException::withMessages([
                'pppoe_username' => "Secret {$username} sudah dipetakan ke layanan ".($taken->customerService?->service_number ?? '#'.$taken->customer_service_id).'.',
            ]);
        }

        $session = null;
        $sessionChecked = false;

        try {
            $secret = $this->pppoe->findSecret($router, $username);

            // Langsung baca sesi aktif (hanya baca) agar status Online/Offline
            // benar sejak dipetakan, tidak menunggu health check berikutnya.
            if ($secret !== null) {
                try {
                    $session = PppoeService::matchSession(
                        $this->pppoe->activeSessions($router, $secret['name'] ?? $username),
                        $username
                    );
                    $sessionChecked = true;
                } catch (RouterOsException) {
                    // Status online akan diisi health check / sync berikutnya.
                }
            }
        } catch (RouterOsException $e) {
            throw ValidationException::withMessages(['network_router_id' => 'Router tidak dapat dicek: '.$e->getMessage()]);
        } finally {
            $this->pppoe->client()->disconnect();
        }

        if ($secret === null) {
            throw ValidationException::withMessages([
                'pppoe_username' => "Secret \"{$username}\" tidak ditemukan di router {$router->name}.",
            ]);
        }

        return DB::transaction(function () use ($service, $router, $username, $notes, $secret, $session, $sessionChecked) {
            $connection = ServiceConnection::firstOrNew(['customer_service_id' => $service->id]);
            $old = $connection->exists
                ? ['network_router_id' => $connection->network_router_id, 'pppoe_username' => $connection->pppoe_username]
                : null;

            $changedTarget = $connection->network_router_id !== $router->id || $connection->pppoe_username !== $username;
            // Salinan pemetaan lama, agar secret yang dilepas bisa dipilih lagi.
            $released = $changedTarget && $connection->isMapped() ? clone $connection : null;

            $connection->fill([
                'network_router_id' => $router->id,
                'pppoe_username' => $username,
                'notes' => $notes ?? $connection->notes,
                'mapped_at' => now(),
                'mapped_by' => Auth::id(),
            ]);

            if ($changedTarget) {
                $connection->original_profile = null;
                $connection->ppp_online = false;
                $connection->ppp_address = null;
                $connection->ppp_uptime = null;
                $connection->ppp_last_seen_at = null;
                $connection->ppp_down_since = null;
                $this->monitor->closeDownEvent($connection, 'unmapped');
            }

            if ($sessionChecked) {
                $connection->ppp_online = $session !== null;
                $connection->ppp_address = $session['address'] ?? null;
                $connection->ppp_uptime = \App\Support\RouterOsUptime::days($session['uptime'] ?? null);
                if ($session !== null) {
                    $connection->ppp_last_seen_at = now();
                    $connection->ppp_down_since = null;
                    $this->monitor->closeDownEvent($connection, 'up');
                }
            }

            $this->sync->applySecret($connection, $router, $secret);
            $connection->last_synced_at = now();
            $connection->save();

            if ($released) {
                $this->sync->releaseSecret($released);
            }

            $this->audit->record('network.mapped', 'network', $service, $old, [
                'router' => $router->name,
                'network_router_id' => $router->id,
                'pppoe_username' => $username,
            ], "{$service->service_number} → {$username} @ {$router->name}");

            return $connection;
        });
    }

    public function unmap(CustomerService $service): void
    {
        $this->assertNoOpenAction($service);

        $connection = $service->connection;

        if (! $connection?->isMapped()) {
            return;
        }

        $old = ['network_router_id' => $connection->network_router_id, 'pppoe_username' => $connection->pppoe_username];

        $released = clone $connection;

        $this->monitor->closeDownEvent($connection, 'unmapped');
        $connection->forceFill([
            'network_router_id' => null,
            'secret_ref' => null,
            'original_profile' => null,
            'secret_exists' => null,
            'secret_disabled' => null,
            'secret_profile' => null,
            'ppp_online' => false,
            'ppp_address' => null,
            'ppp_uptime' => null,
            'ppp_last_seen_at' => null,
            'ppp_down_since' => null,
            'mapped_at' => null,
            'mapped_by' => null,
        ])->save();

        $this->sync->releaseSecret($released);

        $this->audit->record('network.unmapped', 'network', $service, $old, null, "{$service->service_number} · {$old['pppoe_username']}");
    }

    private function assertNoOpenAction(CustomerService $service): void
    {
        if ($service->networkActions()->whereIn('status', NetworkAction::OPEN_STATUSES)->exists()) {
            throw ValidationException::withMessages([
                'pppoe_username' => 'Layanan masih punya tindakan jaringan yang belum selesai.',
            ]);
        }
    }
}
