<?php

namespace App\Services\Network;

use App\Models\CustomerService;
use App\Models\NetworkMonitorEvent;
use App\Models\ServiceConnection;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Monitoring IP client layanan dedicated (tanpa PPPoE).
 *
 * - configure(): atur IP + metode (ICMP / TCP port) per layanan dedicated;
 * - checkAll(): dijalankan scheduler tiap menit (network:ping-dedicated), probe paralel dari server;
 * - observe(): catat online/down + latensi + packet loss, buka/tutup riwayat down
 *   (network_monitor_events kind=client, details.type=dedicated) setelah masa tenggang;
 * - rows(): baris monitoring (priority "high") untuk halaman & API monitoring.
 *
 * Tidak ada notifikasi per client (keputusan pengguna 2026-12-08); teknisi membaca
 * priority=high dari API monitoring untuk tiket prioritas tinggi.
 */
class DedicatedMonitoringService
{
    public function __construct(
        private IpProbe $probe,
        private AuditLogger $audit,
    ) {}

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'ip_address' => ['nullable', 'ip', 'max:45'],
            'monitor_method' => ['nullable', Rule::in(array_keys(IpProbe::METHODS))],
            'monitor_port' => ['nullable', 'integer', 'between:1,65535'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Simpan pengaturan monitoring IP. IP kosong / metode kosong = berhenti dipantau.
     *
     * @param  array{ip_address?: string|null, monitor_method?: string|null, monitor_port?: int|string|null, notes?: string|null}  $data
     */
    public function configure(CustomerService $service, array $data): ServiceConnection
    {
        if (! $service->isDedicated()) {
            throw ValidationException::withMessages(['ip_address' => 'Monitoring IP hanya untuk layanan dedicated; layanan biasa dipantau lewat PPPoE.']);
        }

        $ip = filled($data['ip_address'] ?? null) ? trim((string) $data['ip_address']) : null;
        $method = $ip ? ($data['monitor_method'] ?? null ?: IpProbe::METHOD_ICMP) : null;
        $port = $method === IpProbe::METHOD_TCP ? ((int) ($data['monitor_port'] ?? 0) ?: null) : null;

        if ($method === IpProbe::METHOD_TCP && $port === null) {
            throw ValidationException::withMessages(['monitor_port' => 'Port wajib diisi untuk metode TCP connect.']);
        }

        return DB::transaction(function () use ($service, $ip, $method, $port, $data) {
            $connection = ServiceConnection::firstOrNew(['customer_service_id' => $service->id]);
            $old = $connection->exists
                ? ['ip_address' => $connection->ip_address, 'monitor_method' => $connection->monitor_method, 'monitor_port' => $connection->monitor_port]
                : null;
            $changed = $connection->ip_address !== $ip || $connection->monitor_method !== $method || $connection->monitor_port !== $port;

            $connection->fill([
                'ip_address' => $ip,
                'monitor_method' => $method,
                'monitor_port' => $port,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $connection->notes,
            ]);

            if ($changed) {
                $this->closeDownEvent($connection, 'unmapped');
                $connection->forceFill([
                    'ip_online' => null, 'ip_latency_ms' => null, 'ip_loss_percent' => null,
                    'ip_checked_at' => null, 'ip_last_seen_at' => null, 'ip_down_since' => null,
                ]);
            }

            $connection->save();

            $this->audit->record('network.ip_monitor_configured', 'network', $service, $old,
                ['ip_address' => $ip, 'monitor_method' => $method, 'monitor_port' => $port],
                $service->service_number.($ip ? ": monitoring IP {$ip} (".IpProbe::METHODS[$method].($port ? " :{$port}" : '').')' : ': monitoring IP dihentikan'));

            return $connection->fresh();
        });
    }

    /**
     * Cek semua IP dedicated yang dipantau.
     *
     * @return array{checked: int, online: int, offline: int, excluded: int}
     */
    public function checkAll(?CarbonInterface $now = null): array
    {
        $now ??= now();
        $connections = $this->connections();
        [$monitored, $excluded] = $connections->partition(fn (ServiceConnection $c) => $c->isIpMonitored());

        // Layanan suspend / putus / arsip / bukan dedicated lagi: tutup riwayat down, bukan gangguan.
        foreach ($excluded as $connection) {
            if ($connection->ip_down_event_id !== null || $connection->ip_down_since !== null) {
                $this->closeDownEvent($connection, 'excluded', $now);
                $connection->ip_down_since = null;
                $connection->saveQuietly();
            }
        }

        $results = $this->probe->probeMany($monitored->mapWithKeys(fn (ServiceConnection $c) => [$c->id => [
            'ip' => $c->ip_address, 'method' => $c->monitor_method, 'port' => $c->monitor_port,
        ]])->all());

        $online = 0;
        foreach ($monitored as $connection) {
            $result = $results[$connection->id] ?? ['ok' => false, 'latency_ms' => null, 'loss_percent' => 100, 'error' => null];
            $this->observe($connection, $result, $now);
            $online += $result['ok'] ? 1 : 0;
        }

        return ['checked' => $monitored->count(), 'online' => $online, 'offline' => $monitored->count() - $online, 'excluded' => $excluded->count()];
    }

    /**
     * Cek satu layanan sekarang (setelah IP diatur), tanpa menunggu scheduler.
     *
     * @return array{ok: bool, latency_ms: float|null, loss_percent: int, error: string|null}|null null = tidak dipantau
     */
    public function checkNow(CustomerService $service): ?array
    {
        $connection = $this->connections()->firstWhere('customer_service_id', $service->id);
        if (! $connection?->isIpMonitored()) {
            return null;
        }

        $result = $this->probe->probeMany([$connection->id => [
            'ip' => $connection->ip_address, 'method' => $connection->monitor_method, 'port' => $connection->monitor_port,
        ]])[$connection->id];
        $this->observe($connection, $result);

        return $result;
    }

    /**
     * Catat satu hasil probe. Koneksi butuh relasi customerService.customer & customerService.package.catalog.
     *
     * @param  array{ok: bool, latency_ms: float|null, loss_percent: int, error?: string|null}  $result
     */
    public function observe(ServiceConnection $connection, array $result, ?CarbonInterface $now = null): void
    {
        $now ??= now();

        $connection->forceFill([
            'ip_online' => $result['ok'],
            'ip_latency_ms' => $result['ok'] ? $result['latency_ms'] : null,
            'ip_loss_percent' => $result['loss_percent'],
            'ip_checked_at' => $now,
        ]);

        if ($result['ok']) {
            $connection->ip_last_seen_at = $now;
            $connection->ip_down_since = null;
            $this->closeDownEvent($connection, 'up', $now);
        } elseif ($connection->ip_last_seen_at !== null) {
            $connection->ip_down_since ??= $now;

            $graceEnd = $connection->ip_down_since->copy()->addMinutes(ServiceConnection::ipDownGraceMinutes());
            if ($connection->ip_down_event_id === null && $graceEnd->lte($now)) {
                $service = $connection->customerService;
                $event = NetworkMonitorEvent::create([
                    'kind' => NetworkMonitorEvent::KIND_CLIENT,
                    'customer_service_id' => $connection->customer_service_id,
                    'group_type' => 'dedicated',
                    'group_key' => (string) $connection->customer_service_id,
                    'label' => $service?->customer?->displayName() ?? $connection->ip_address,
                    'started_at' => $connection->ip_down_since,
                    'details' => array_filter([
                        'type' => 'dedicated',
                        'priority' => 'high',
                        'service_number' => $service?->service_number,
                        'ip_address' => $connection->ip_address,
                        'method' => $connection->monitor_method,
                        'port' => $connection->monitor_port,
                        'village' => ClientMonitoringService::villageLabel($service?->customer?->village),
                        'error' => $result['error'] ?? null,
                    ]),
                ]);
                $connection->ip_down_event_id = $event->id;
            }
        }

        if ($connection->isDirty()) {
            $connection->saveQuietly();
        }
    }

    public function closeDownEvent(ServiceConnection $connection, string $reason, ?CarbonInterface $at = null): void
    {
        if ($connection->ip_down_event_id === null) {
            return;
        }

        $event = NetworkMonitorEvent::find($connection->ip_down_event_id);
        if ($event?->isOpen()) {
            $event->close($reason, $at);
        }

        $connection->ip_down_event_id = null;
    }

    /**
     * Baris monitoring layanan dedicated (semua yang IP-nya sudah diatur).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(): Collection
    {
        $now = now();

        return $this->connections()->map(function (ServiceConnection $c) use ($now) {
            $service = $c->customerService;
            $customer = $service?->customer;
            $state = $c->ipMonitorState();
            $failing = in_array($state, ['down', 'reconnecting'], true);

            return [
                'type' => 'dedicated',
                'priority' => 'high',
                'service_id' => $c->customer_service_id,
                'service_number' => $service?->service_number,
                'package_name' => $service?->package?->name,
                'customer_id' => $customer?->id,
                'customer_code' => $customer?->customer_code,
                'customer_name' => $customer?->name,
                'customer_alias' => $customer?->alias,
                'village' => ClientMonitoringService::villageLabel($customer?->village),
                'village_key' => ClientMonitoringService::villageKey($customer?->village),
                'router_id' => null,
                'router_name' => null,
                'pppoe_username' => null,
                'ip_address' => $c->ip_address,
                'monitor_method' => $c->monitor_method,
                'monitor_port' => $c->monitor_port,
                'latency_ms' => $c->ip_online ? $c->ip_latency_ms : null,
                'loss_percent' => $c->ip_loss_percent,
                'checked_at' => $c->ip_checked_at,
                'state' => $state,
                'ppp_address' => null,
                'ppp_uptime' => null,
                'last_seen_at' => $c->ip_last_seen_at,
                'down_since' => $failing ? $c->ip_down_since : null,
                'down_minutes' => $failing && $c->ip_down_since ? (int) $c->ip_down_since->diffInMinutes($now, true) : null,
            ];
        });
    }

    /** @return Collection<int, ServiceConnection> */
    private function connections(): Collection
    {
        return ServiceConnection::query()
            ->whereNotNull('ip_address')
            ->whereNotNull('monitor_method')
            ->with([
                'customerService:id,customer_id,service_package_id,service_number,status',
                'customerService.customer' => fn ($q) => $q->withTrashed()->select('id', 'customer_code', 'name', 'alias', 'village', 'deleted_at'),
                'customerService.package:id,service_catalog_id,name',
                'customerService.package.catalog:id,service_type',
            ])
            ->get();
    }
}
