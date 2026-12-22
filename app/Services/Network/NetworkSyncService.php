<?php

namespace App\Services\Network;

use App\Models\CustomerService;
use App\Models\NetworkRouter;
use App\Models\NetworkSyncLog;
use App\Models\ServiceConnection;
use App\Services\Network\RouterOs\RouterOsException;

/**
 * Sinkronisasi PPPoE (HANYA BACA dari router).
 *
 * Mencocokkan /ppp/secret & /ppp/active dengan pemetaan di service_connections:
 * - memperbarui snapshot secret_* / ppp_* tiap layanan terpetakan;
 * - melaporkan secret tanpa layanan & layanan yang secret-nya hilang.
 * Tidak pernah membuat, mengubah, atau menghapus apa pun di router.
 */
class NetworkSyncService
{
    /** Batas jumlah nama yang disimpan di detail log. */
    private const DETAIL_LIMIT = 1000;

    public function __construct(
        private PppoeService $pppoe,
        private NetworkMonitoringService $monitoring,
    ) {}

    public function sync(NetworkRouter $router, ?int $userId = null): NetworkSyncLog
    {
        $startedAt = now();

        try {
            $secrets = $this->pppoe->secrets($router);
            $active = $this->pppoe->activeSessions($router);
        } catch (RouterOsException $e) {
            $this->pppoe->client()->disconnect();

            return NetworkSyncLog::create([
                'network_router_id' => $router->id,
                'type' => NetworkSyncLog::TYPE_SYNC,
                'status' => 'failed',
                'started_at' => $startedAt,
                'finished_at' => now(),
                'error' => mb_substr($e->getMessage(), 0, 1000),
                'triggered_by' => $userId,
            ]);
        }

        $this->pppoe->client()->disconnect();

        $secretsByName = [];
        foreach ($secrets as $secret) {
            if (filled($secret['name'] ?? null)) {
                $secretsByName[$secret['name']] = $secret;
            }
        }

        $connections = ServiceConnection::query()
            ->with('customerService:id,service_number,customer_id')
            ->where('network_router_id', $router->id)
            ->whereNotNull('pppoe_username')
            ->get();

        $matched = 0;
        $missing = [];

        foreach ($connections as $connection) {
            $secret = $secretsByName[$connection->pppoe_username] ?? null;

            if ($secret === null) {
                $missing[] = [
                    'service_id' => $connection->customer_service_id,
                    'service_number' => $connection->customerService?->service_number,
                    'username' => $connection->pppoe_username,
                ];
            } else {
                $matched++;
            }

            $this->applySecret($connection, $router, $secret);
            $connection->last_synced_at = now();
            $connection->saveQuietly();
        }

        $mappedNames = $connections->pluck('pppoe_username')->flip();
        $unmatched = [];
        foreach ($secretsByName as $name => $secret) {
            if (! isset($mappedNames[$name])) {
                $unmatched[] = [
                    'name' => (string) $name,
                    'profile' => $secret['profile'] ?? null,
                    'disabled' => PppoeService::isDisabled($secret),
                ];
            }
        }

        $router->forceFill([
            'last_synced_at' => now(),
            'last_status' => NetworkRouter::STATUS_ONLINE,
            'last_seen_at' => now(),
            'last_checked_at' => now(),
            'active_sessions' => count($active),
        ])->saveQuietly();

        $this->monitoring->refreshOnline($router, $active);

        return NetworkSyncLog::create([
            'network_router_id' => $router->id,
            'type' => NetworkSyncLog::TYPE_SYNC,
            'status' => 'succeeded',
            'started_at' => $startedAt,
            'finished_at' => now(),
            'secrets_count' => count($secretsByName),
            'active_count' => count($active),
            'matched_count' => $matched,
            'unmatched_secrets_count' => count($unmatched),
            'missing_secrets_count' => count($missing),
            'details' => [
                'unmatched_secrets' => array_slice($unmatched, 0, self::DETAIL_LIMIT),
                'missing_secrets' => array_slice($missing, 0, self::DETAIL_LIMIT),
            ],
            'triggered_by' => $userId,
        ]);
    }

    /**
     * Salin kondisi secret ke snapshot koneksi. Profile non-isolir dicatat sebagai
     * original_profile agar restore tahu profile asal.
     *
     * @param  array<string, string>|null  $secret
     */
    public function applySecret(ServiceConnection $connection, NetworkRouter $router, ?array $secret): void
    {
        if ($secret === null) {
            $connection->forceFill([
                'secret_exists' => false,
                'secret_ref' => null,
                'secret_disabled' => null,
                'secret_profile' => null,
            ]);

            return;
        }

        $profile = $secret['profile'] ?? null;

        $connection->forceFill([
            'secret_exists' => true,
            'secret_ref' => $secret['.id'] ?? $connection->secret_ref,
            'secret_disabled' => PppoeService::isDisabled($secret),
            'secret_profile' => $profile,
        ]);

        if (filled($profile) && $profile !== $router->isolation_profile) {
            $connection->original_profile = $profile;
        }
    }

    /**
     * Secret yang belum dipetakan menurut sync terakhir (untuk saran pemetaan).
     *
     * @return list<array{name: string, profile: string|null, disabled: bool}>
     */
    public function unmatchedSecrets(NetworkRouter $router): array
    {
        $log = NetworkSyncLog::query()
            ->where('network_router_id', $router->id)
            ->where('type', NetworkSyncLog::TYPE_SYNC)
            ->where('status', 'succeeded')
            ->latest('id')
            ->first();

        $mapped = ServiceConnection::where('network_router_id', $router->id)->pluck('pppoe_username')->flip();

        return array_values(array_filter(
            $log?->details['unmatched_secrets'] ?? [],
            fn ($secret) => ! isset($mapped[$secret['name']])
        ));
    }

    /**
     * Kembalikan secret yang dilepas dari sebuah layanan (pemetaan diganti / dihapus)
     * ke daftar "belum dipetakan" milik sync terakhir, supaya langsung bisa dipilih
     * lagi tanpa menunggu sinkronisasi berikutnya. Secret yang menurut snapshot
     * sudah tidak ada di router tidak dikembalikan.
     */
    public function releaseSecret(ServiceConnection $released): void
    {
        $routerId = $released->network_router_id;
        $name = (string) $released->pppoe_username;

        if (! $routerId || $name === '' || $released->secret_exists === false) {
            return;
        }

        $log = NetworkSyncLog::query()
            ->where('network_router_id', $routerId)
            ->where('type', NetworkSyncLog::TYPE_SYNC)
            ->where('status', 'succeeded')
            ->latest('id')
            ->first();

        if ($log === null) {
            return;
        }

        $details = $log->details ?? [];
        $unmatched = $details['unmatched_secrets'] ?? [];

        if (in_array($name, array_column($unmatched, 'name'), true)) {
            return;
        }

        $unmatched[] = [
            'name' => $name,
            'profile' => $released->secret_profile,
            'disabled' => (bool) $released->secret_disabled,
        ];
        $details['unmatched_secrets'] = $unmatched;

        $log->forceFill(['details' => $details])->saveQuietly();
    }

    /** Layanan yang masih aktif / suspend tetapi belum dipetakan. */
    public function unmappedServicesCount(): int
    {
        return CustomerService::query()
            ->whereIn('status', [CustomerService::STATUS_ACTIVE, CustomerService::STATUS_SUSPENDED])
            ->whereHas('customer')
            ->whereDoesntHave('connection', fn ($q) => $q->whereNotNull('network_router_id')->whereNotNull('pppoe_username'))
            ->count();
    }
}
