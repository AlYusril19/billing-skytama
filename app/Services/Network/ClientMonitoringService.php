<?php

namespace App\Services\Network;

use App\Models\CollectionVillagePic;
use App\Models\NetworkMonitorEvent;
use App\Models\NetworkRouter;
use App\Models\ServiceConnection;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Monitoring client PPPoE pelanggan yang dipetakan.
 *
 * - observe(): dipanggil setiap health check / sync berhasil, mencatat kapan client terakhir
 *   terlihat, sejak kapan terputus, dan membuka/menutup riwayat down (network_monitor_events).
 * - detectAreaOutages(): dugaan gangguan massal per desa & per router → notifikasi.
 * - rows()/summary()/groups(): data untuk halaman Monitoring dan API.
 *
 * Yang tidak dipantau (bukan "down"): layanan bukan aktif (suspend, pending, putus), pelanggan
 * terarsip, secret hilang/disabled/isolir. Client di router yang mati berstatus "unknown".
 */
class ClientMonitoringService
{
    public const STATES = [
        'online' => 'Online',
        'down' => 'Down',
        'reconnecting' => 'Baru terputus',
        'never_online' => 'Belum pernah online',
        'unknown' => 'Tidak diketahui',
        'not_monitored' => 'Tidak dipantau',
    ];

    /** Status router dianggap basi bila health check terakhir lebih lama dari ini (menit). */
    public const STALE_MINUTES = 15;

    /** @var Collection<int, array<string, mixed>>|null */
    private ?Collection $memo = null;

    /** Prioritas tiket gangguan untuk web teknisi: dedicated = high, lainnya normal. */
    public const PRIORITY_HIGH = 'high';

    public const PRIORITY_NORMAL = 'normal';

    public const TYPES = [
        'pppoe' => 'PPPoE',
        'dedicated' => 'Dedicated (IP)',
    ];

    public function __construct(
        private NetworkAlertService $alerts,
        private DedicatedMonitoringService $dedicated,
    ) {}

    /**
     * Catat hasil pengamatan satu client. Koneksi butuh relasi customerService.customer & router.
     *
     * @param  array<string, string>|null  $session  sesi /ppp/active, null = tidak tersambung
     */
    public function observe(ServiceConnection $connection, ?array $session, ?CarbonInterface $now = null): void
    {
        $now ??= now();
        $monitored = $connection->isMonitored();

        $connection->forceFill([
            'ppp_online' => $session !== null,
            'ppp_address' => $session['address'] ?? null,
            'ppp_uptime' => \App\Support\RouterOsUptime::days($session['uptime'] ?? null),
        ]);

        if ($session !== null) {
            $connection->ppp_last_seen_at = $now;
            $connection->ppp_down_since = null;
            $this->closeDownEvent($connection, 'up', $now);
        } elseif (! $monitored) {
            // Suspend / isolir / arsip: terputus karena disengaja, bukan gangguan.
            $connection->ppp_down_since = null;
            $this->closeDownEvent($connection, 'excluded', $now);
        } elseif ($connection->ppp_last_seen_at !== null) {
            $connection->ppp_down_since ??= $now;

            $graceEnd = $connection->ppp_down_since->copy()->addMinutes(ServiceConnection::downGraceMinutes());
            if ($connection->ppp_down_event_id === null && $graceEnd->lte($now)) {
                $service = $connection->customerService;
                $event = NetworkMonitorEvent::create([
                    'kind' => NetworkMonitorEvent::KIND_CLIENT,
                    'network_router_id' => $connection->network_router_id,
                    'customer_service_id' => $connection->customer_service_id,
                    'pppoe_username' => $connection->pppoe_username,
                    'group_type' => 'village',
                    'group_key' => self::villageKey($service?->customer?->village),
                    'label' => $service?->customer?->displayName() ?? $connection->pppoe_username,
                    'started_at' => $connection->ppp_down_since,
                    'details' => array_filter([
                        'service_number' => $service?->service_number,
                        'village' => self::villageLabel($service?->customer?->village),
                        'router' => $connection->router?->name,
                    ]),
                ]);
                $connection->ppp_down_event_id = $event->id;
            }
        }

        if ($connection->isDirty()) {
            $connection->saveQuietly();
        }
    }

    /** Tutup riwayat down yang masih terbuka (client online lagi / dikecualikan / dipetakan ulang). */
    public function closeDownEvent(ServiceConnection $connection, string $reason, ?CarbonInterface $at = null): void
    {
        if ($connection->ppp_down_event_id === null) {
            return;
        }

        $event = NetworkMonitorEvent::find($connection->ppp_down_event_id);
        if ($event?->isOpen()) {
            $event->close($reason, $at);
        }

        $connection->ppp_down_event_id = null;
    }

    /**
     * Dugaan gangguan massal: dalam satu desa / satu router, client down ≥ N dan ≥ P% dari client
     * terpantau yang statusnya diketahui. Notifikasi sekali saat mulai dan sekali saat pulih.
     */
    public function detectAreaOutages(): void
    {
        $minClients = max(1, (int) config('services.routeros.outage_min_clients', 3));
        $minPercent = max(1, (int) config('services.routeros.outage_min_percent', 30));
        $rows = $this->rows(fresh: true);

        $open = NetworkMonitorEvent::query()->open()->where('kind', NetworkMonitorEvent::KIND_AREA)->get()
            ->keyBy(fn ($e) => $e->group_type.'|'.$e->group_key);

        foreach (['village', 'router'] as $by) {
            foreach ($this->groupRows($rows, $by) as $group) {
                $base = $group['online'] + $group['down'] + $group['reconnecting'];
                $outage = $group['down'] >= $minClients && $group['down'] * 100 >= $minPercent * max(1, $base);
                $key = $by.'|'.$group['key'];
                $event = $open->pull($key);

                if ($outage && ! $event) {
                    $event = NetworkMonitorEvent::create([
                        'kind' => NetworkMonitorEvent::KIND_AREA,
                        'network_router_id' => $by === 'router' ? (int) $group['key'] : null,
                        'group_type' => $by,
                        'group_key' => (string) $group['key'],
                        'label' => $group['label'],
                        'started_at' => $group['down_since'] ?? now(),
                        'details' => ['down' => $group['down'], 'total' => $base],
                    ]);
                    $this->alerts->areaDown($event);
                } elseif ($outage && $event) {
                    $event->forceFill(['details' => ['down' => $group['down'], 'total' => $base]])->save();
                } elseif (! $outage && $event && $group['unknown'] === 0) {
                    // Saat router mati client berstatus unknown: jangan dianggap pulih.
                    $event->close('cleared');
                    $this->alerts->areaRecovered($event);
                }
            }
        }

        // Grup yang sudah tidak punya client terpantau sama sekali.
        foreach ($open as $event) {
            $event->close('cleared');
        }
    }

    /**
     * Baris monitoring semua client terpetakan (memo per request).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(bool $fresh = false): Collection
    {
        if ($this->memo !== null && ! $fresh) {
            return $this->memo;
        }

        $now = now();

        $pppoe = ServiceConnection::query()
            ->whereNotNull('network_router_id')
            ->whereNotNull('pppoe_username')
            ->with([
                'customerService:id,customer_id,service_package_id,service_number,status',
                'customerService.package:id,service_catalog_id,name',
                'customerService.package.catalog:id,service_type',
                'customerService.customer' => fn ($q) => $q->withTrashed()->select('id', 'customer_code', 'name', 'alias', 'village', 'deleted_at'),
                'router',
            ])
            ->get()
            ->map(function (ServiceConnection $c) use ($now) {
                $service = $c->customerService;
                $customer = $service?->customer;
                $state = $c->monitorState();

                return [
                    'type' => 'pppoe',
                    'priority' => $service?->isDedicated() ? self::PRIORITY_HIGH : self::PRIORITY_NORMAL,
                    'service_id' => $c->customer_service_id,
                    'service_number' => $service?->service_number,
                    'package_name' => $service?->package?->name,
                    'customer_id' => $customer?->id,
                    'customer_code' => $customer?->customer_code,
                    'customer_name' => $customer?->name,
                    'customer_alias' => $customer?->alias,
                    'village' => self::villageLabel($customer?->village),
                    'village_key' => self::villageKey($customer?->village),
                    'router_id' => $c->network_router_id,
                    'router_name' => $c->router?->name,
                    'pppoe_username' => $c->pppoe_username,
                    'ip_address' => null,
                    'monitor_method' => null,
                    'monitor_port' => null,
                    'latency_ms' => null,
                    'loss_percent' => null,
                    'checked_at' => $c->router?->last_checked_at,
                    'state' => $state,
                    'ppp_address' => $c->ppp_online ? $c->ppp_address : null,
                    'ppp_uptime' => $c->ppp_online ? \App\Support\RouterOsUptime::days($c->ppp_uptime) : null,
                    'last_seen_at' => $c->ppp_last_seen_at,
                    'down_since' => in_array($state, ['down', 'reconnecting'], true) ? $c->ppp_down_since : null,
                    'down_minutes' => in_array($state, ['down', 'reconnecting'], true) && $c->ppp_down_since
                        ? (int) $c->ppp_down_since->diffInMinutes($now, true) : null,
                ];
            });

        // Dedicated (monitoring IP, tanpa PPPoE) ikut daftar client dengan priority high.
        return $this->memo = $pppoe->concat($this->dedicated->rows())->values();
    }

    /**
     * @param  array{state?: string|null, type?: string|null, priority?: string|null, router_id?: int|string|null, village?: string|null, search?: string|null}  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function clients(array $filters = []): Collection
    {
        $state = $filters['state'] ?? null;
        // "-" = pelanggan tanpa desa.
        $village = match (true) {
            ($filters['village'] ?? null) === '-' => '',
            filled($filters['village'] ?? null) => self::villageKey($filters['village']),
            default => null,
        };
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));

        return $this->rows()
            ->when($state === 'monitored', fn ($c) => $c->where('state', '!=', 'not_monitored'))
            ->when($state && $state !== 'monitored' && $state !== 'all', fn ($c) => $c->where('state', $state))
            ->when(filled($filters['type'] ?? null), fn ($c) => $c->where('type', $filters['type']))
            ->when(filled($filters['priority'] ?? null), fn ($c) => $c->where('priority', $filters['priority']))
            ->when(filled($filters['router_id'] ?? null), fn ($c) => $c->where('router_id', (int) $filters['router_id']))
            ->when($village !== null, fn ($c) => $c->where('village_key', $village))
            ->when($search !== '', fn ($c) => $c->filter(fn ($r) => str_contains(mb_strtolower(implode(' ', [
                $r['customer_name'], $r['customer_alias'], $r['service_number'], $r['pppoe_username'], $r['customer_code'], $r['ip_address'],
            ])), $search)))
            ->sortBy([
                fn ($a, $b) => $this->stateOrder($a['state']) <=> $this->stateOrder($b['state']),
                fn ($a, $b) => ($b['priority'] === self::PRIORITY_HIGH) <=> ($a['priority'] === self::PRIORITY_HIGH),
                fn ($a, $b) => ($a['down_since']?->getTimestamp() ?? PHP_INT_MAX) <=> ($b['down_since']?->getTimestamp() ?? PHP_INT_MAX),
                fn ($a, $b) => strcasecmp((string) $a['customer_name'], (string) $b['customer_name']),
            ])
            ->values();
    }

    /** @return array<string, mixed> */
    public function summary(): array
    {
        $rows = $this->rows();
        $routers = NetworkRouter::query()->where('is_active', true)->get();
        $counts = array_fill_keys(array_keys(self::STATES), 0);
        foreach ($rows as $row) {
            $counts[$row['state']]++;
        }

        $dedicated = array_fill_keys(array_keys(self::STATES), 0);
        foreach ($rows->where('type', 'dedicated') as $row) {
            $dedicated[$row['state']]++;
        }

        return [
            'clients' => ['monitored' => $rows->where('state', '!=', 'not_monitored')->count()] + $counts,
            'dedicated' => ['monitored' => $rows->where('type', 'dedicated')->where('state', '!=', 'not_monitored')->count()] + $dedicated,
            'routers' => [
                'total' => $routers->count(),
                'online' => $routers->where('last_status', NetworkRouter::STATUS_ONLINE)->count(),
                'offline' => $routers->where('last_status', NetworkRouter::STATUS_OFFLINE)->count(),
            ],
            'open_outages' => NetworkMonitorEvent::query()->open()->whereIn('kind', [NetworkMonitorEvent::KIND_ROUTER, NetworkMonitorEvent::KIND_AREA])->count(),
            'stale' => $this->isStale($routers),
            'last_checked_at' => $routers->max('last_checked_at'),
            'down_grace_minutes' => ServiceConnection::downGraceMinutes(),
            'dedicated_down_grace_minutes' => ServiceConnection::ipDownGraceMinutes(),
            'generated_at' => now(),
        ];
    }

    /**
     * Ringkasan per desa atau per router (hanya client terpantau).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function groups(string $by): Collection
    {
        $open = NetworkMonitorEvent::query()->open()->where('kind', NetworkMonitorEvent::KIND_AREA)
            ->where('group_type', $by)->get()->keyBy('group_key');

        $groups = $this->groupRows($this->rows(), $by)->map(fn ($g) => $g + [
            'outage_since' => $open->get((string) $g['key'])?->started_at,
        ]);

        if ($by === 'router') {
            // Router tanpa client terpantau tetap tampil (status router-nya penting).
            $known = $groups->pluck('key')->map(fn ($k) => (int) $k)->all();
            NetworkRouter::query()->where('is_active', true)->whereNotIn('id', $known)->get()
                ->each(function (NetworkRouter $r) use (&$groups) {
                    $groups->push(['key' => $r->id, 'label' => $r->name, 'total' => 0, 'online' => 0, 'down' => 0,
                        'reconnecting' => 0, 'never_online' => 0, 'unknown' => 0, 'down_percent' => 0, 'down_since' => null, 'outage_since' => null]);
                });
        }

        $routers = NetworkRouter::query()->get()->keyBy('id');

        return $groups->map(function ($g) use ($by, $routers) {
            if ($by === 'router') {
                $router = $routers->get((int) $g['key']);
                $g['router_status'] = $router?->last_status;
                $g['router_last_seen_at'] = $router?->last_seen_at;
                $g['router_last_checked_at'] = $router?->last_checked_at;
            }

            return $g;
        })->sortBy([
            fn ($a, $b) => $b['down'] <=> $a['down'],
            fn ($a, $b) => $b['unknown'] <=> $a['unknown'],
            fn ($a, $b) => strcasecmp((string) $a['label'], (string) $b['label']),
        ])->values();
    }

    /** @param  Collection<int, NetworkRouter>|null  $routers */
    public function isStale(?Collection $routers = null): bool
    {
        $routers ??= NetworkRouter::query()->where('is_active', true)->get();

        return $routers->contains(fn (NetworkRouter $r) => $r->last_checked_at === null
            || $r->last_checked_at->lt(now()->subMinutes(self::STALE_MINUTES)));
    }

    public static function villageKey(?string $village): string
    {
        return CollectionVillagePic::keyFor($village) ?? '';
    }

    public static function villageLabel(?string $village): ?string
    {
        $label = trim((string) preg_replace('/\s+/u', ' ', (string) $village));

        return $label === '' ? null : $label;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function groupRows(Collection $rows, string $by): Collection
    {
        // Gangguan area hanya dari client PPPoE; dedicated dipantau per IP dari server.
        return $rows->where('state', '!=', 'not_monitored')
            ->where('type', 'pppoe')
            ->groupBy($by === 'router' ? 'router_id' : 'village_key')
            ->map(function (Collection $items, $key) use ($by) {
                $count = fn (string $state) => $items->where('state', $state)->count();
                $down = $count('down');
                $base = $down + $count('online') + $count('reconnecting');

                return [
                    'key' => $by === 'router' ? (int) $key : (string) $key,
                    'label' => $by === 'router'
                        ? ($items->first()['router_name'] ?? 'Router #'.$key)
                        : ($items->pluck('village')->filter()->countBy()->sortDesc()->keys()->first() ?? 'Tanpa desa'),
                    'total' => $items->count(),
                    'online' => $count('online'),
                    'down' => $down,
                    'reconnecting' => $count('reconnecting'),
                    'never_online' => $count('never_online'),
                    'unknown' => $count('unknown'),
                    'down_percent' => $base > 0 ? (int) round($down * 100 / $base) : 0,
                    'down_since' => $items->where('state', 'down')->pluck('down_since')->filter()->min(),
                ];
            })
            ->values();
    }

    private function stateOrder(string $state): int
    {
        return array_search($state, ['down', 'reconnecting', 'unknown', 'never_online', 'online', 'not_monitored'], true);
    }
}
