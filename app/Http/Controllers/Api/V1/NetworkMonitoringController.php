<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\NetworkMonitoringController as WebMonitoringController;
use App\Models\CustomerService;
use App\Models\NetworkMonitorEvent;
use App\Services\Network\ClientMonitoringService;
use App\Services\Network\DedicatedMonitoringService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * API monitoring jaringan (hanya baca) untuk web monitoring / bot Telegram.
 * Permission: network.monitoring.view atau network.view (X-API-Key ikut hak *.view).
 * Data pelanggan dibatasi seperlunya: tanpa No. HP, NIK, alamat, atau kredensial router.
 */
class NetworkMonitoringController extends Controller
{
    public function __construct(private ClientMonitoringService $monitor) {}

    /** GET /network/monitoring/summary */
    public function summary()
    {
        return response()->json(['data' => $this->monitor->summary() + [
            'outages' => NetworkMonitorEvent::query()->open()
                ->whereIn('kind', [NetworkMonitorEvent::KIND_ROUTER, NetworkMonitorEvent::KIND_AREA])
                ->orderBy('started_at')->get()->map(fn ($e) => $this->event($e))->values(),
        ]]);
    }

    /** GET /network/monitoring/routers */
    public function routers()
    {
        $open = NetworkMonitorEvent::query()->open()->where('kind', NetworkMonitorEvent::KIND_ROUTER)->get()->keyBy('network_router_id');

        return response()->json(['data' => $this->monitor->groups('router')->map(fn ($g) => [
            'id' => $g['key'],
            'name' => $g['label'],
            'status' => $g['router_status'] ?? null,
            'last_seen_at' => $g['router_last_seen_at'] ?? null,
            'last_checked_at' => $g['router_last_checked_at'] ?? null,
            'down_since' => $open->get($g['key'])?->started_at,
            'clients' => $this->counts($g),
        ])->values()]);
    }

    /** GET /network/monitoring/groups?by=village|router */
    public function groups(Request $request)
    {
        $by = $request->validate(['by' => ['nullable', Rule::in(['village', 'router'])]])['by'] ?? 'village';

        return response()->json(['data' => $this->monitor->groups($by)->map(fn ($g) => [
            'by' => $by,
            'key' => $g['key'],
            'label' => $g['label'],
            'clients' => $this->counts($g),
            'down_percent' => $g['down_percent'],
            'outage_since' => $g['outage_since'],
        ])->values()]);
    }

    /** GET /network/monitoring/clients?state=down&type=pppoe|dedicated&priority=high|normal&router_id=&village=&search=&per_page= */
    public function clients(Request $request)
    {
        $filters = $request->validate(WebMonitoringController::rules() + [
            'per_page' => ['nullable', 'integer', 'min:1', 'max:500'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $filters['state'] ??= 'down';
        $perPage = (int) ($filters['per_page'] ?? 100);
        $page = (int) ($filters['page'] ?? 1);

        $rows = $this->monitor->clients($filters);

        return response()->json([
            'data' => $rows->forPage($page, $perPage)->map(fn ($r) => [
                'type' => $r['type'],
                'priority' => $r['priority'],
                'service_id' => $r['service_id'],
                'service_number' => $r['service_number'],
                'package_name' => $r['package_name'],
                'customer' => ['id' => $r['customer_id'], 'code' => $r['customer_code'], 'name' => $r['customer_name'], 'alias' => $r['customer_alias']],
                'village' => $r['village'],
                'router' => ['id' => $r['router_id'], 'name' => $r['router_name']],
                'pppoe_username' => $r['pppoe_username'],
                'state' => $r['state'],
                'state_label' => ClientMonitoringService::STATES[$r['state']] ?? $r['state'],
                'ppp_address' => $r['ppp_address'],
                'ppp_uptime' => $r['ppp_uptime'],
                'ip_address' => $r['ip_address'],
                'monitor_method' => $r['monitor_method'],
                'monitor_port' => $r['monitor_port'],
                'latency_ms' => $r['latency_ms'],
                'loss_percent' => $r['loss_percent'],
                'checked_at' => $r['checked_at'],
                'last_seen_at' => $r['last_seen_at'],
                'down_since' => $r['down_since'],
                'down_minutes' => $r['down_minutes'],
            ])->values(),
            'meta' => [
                'total' => $rows->count(),
                'page' => $page,
                'per_page' => $perPage,
                'last_page' => max(1, (int) ceil($rows->count() / $perPage)),
                'state' => $filters['state'],
                'type' => $filters['type'] ?? null,
                'priority' => $filters['priority'] ?? null,
                'stale' => $this->monitor->isStale(),
            ],
        ]);
    }

    /**
     * GET /network/monitoring/events?since=ISO8601&kind=client|router|area&open=1
     * Riwayat gangguan yang dibuat/diubah sejak `since` (untuk polling inkremental).
     */
    public function events(Request $request)
    {
        $data = $request->validate([
            'since' => ['nullable', 'date'],
            'kind' => ['nullable', Rule::in(NetworkMonitorEvent::KINDS)],
            'priority' => ['nullable', Rule::in([ClientMonitoringService::PRIORITY_HIGH, ClientMonitoringService::PRIORITY_NORMAL])],
            'open' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $events = NetworkMonitorEvent::query()
            ->when($data['since'] ?? null, fn ($q, $since) => $q->where('updated_at', '>', Carbon::parse($since)))
            ->when($data['kind'] ?? null, fn ($q, $kind) => $q->where('kind', $kind))
            ->when(($data['priority'] ?? null) === ClientMonitoringService::PRIORITY_HIGH, fn ($q) => $q->where('group_type', 'dedicated'))
            ->when(($data['priority'] ?? null) === ClientMonitoringService::PRIORITY_NORMAL, fn ($q) => $q->where(fn ($q) => $q->whereNull('group_type')->orWhere('group_type', '!=', 'dedicated')))
            ->when($request->boolean('open'), fn ($q) => $q->whereNull('ended_at'))
            ->orderBy('updated_at')->orderBy('id')
            ->limit((int) ($data['limit'] ?? 200))
            ->get();

        return response()->json([
            'data' => $events->map(fn ($e) => $this->event($e))->values(),
            'meta' => ['next_since' => $events->max('updated_at') ?? ($data['since'] ?? null), 'server_time' => now()],
        ]);
    }

    /**
     * PUT /services/{service}/ip-monitoring {ip_address, monitor_method: icmp|tcp, monitor_port}
     * Atur monitoring IP layanan dedicated / mitra lalu cek sekali. ip_address kosong = berhenti dipantau.
     */
    public function configureIp(Request $request, CustomerService $service, DedicatedMonitoringService $dedicated)
    {
        $service->load('package.catalog');
        $connection = $dedicated->configure($service, $request->validate(DedicatedMonitoringService::rules()));
        $result = $connection->hasIpMonitor() ? rescue(fn () => $dedicated->checkNow($service), null, report: false) : null;
        $connection = $connection->fresh(['customerService.customer', 'customerService.package.catalog']);

        return response()->json(['data' => [
            'service_id' => $service->id,
            'service_number' => $service->service_number,
            'type' => 'dedicated',
            'priority' => ClientMonitoringService::PRIORITY_HIGH,
            'ip_address' => $connection->ip_address,
            'monitor_method' => $connection->monitor_method,
            'monitor_port' => $connection->monitor_port,
            'state' => $connection->ipMonitorState(),
            'check' => $result,
        ]]);
    }

    /** @return array<string, mixed> */
    private function event(NetworkMonitorEvent $e): array
    {
        return [
            'id' => $e->id,
            'kind' => $e->kind,
            'type' => $e->details['type'] ?? ($e->kind === NetworkMonitorEvent::KIND_CLIENT ? 'pppoe' : null),
            // Tiket teknisi: gangguan client dedicated = high, lainnya normal.
            'priority' => $e->details['priority'] ?? ClientMonitoringService::PRIORITY_NORMAL,
            'status' => $e->ended_at ? 'resolved' : 'open',
            'label' => $e->label,
            'router_id' => $e->network_router_id,
            'service_id' => $e->customer_service_id,
            'pppoe_username' => $e->pppoe_username,
            'group_type' => $e->group_type,
            'group_key' => $e->group_key,
            'started_at' => $e->started_at,
            'ended_at' => $e->ended_at,
            'duration_seconds' => $e->ended_at ? $e->duration_seconds : (int) $e->started_at->diffInSeconds(now(), true),
            'end_reason' => $e->end_reason,
            'details' => $e->details,
            'updated_at' => $e->updated_at,
        ];
    }

    /** @return array<string, int> */
    private function counts(array $g): array
    {
        return array_intersect_key($g, array_flip(['total', 'online', 'down', 'reconnecting', 'never_online', 'unknown']));
    }
}
