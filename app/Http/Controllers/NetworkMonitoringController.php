<?php

namespace App\Http\Controllers;

use App\Models\NetworkMonitorEvent;
use App\Models\NetworkRouter;
use App\Services\Network\ClientMonitoringService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

/**
 * Monitoring client PPPoE & router: siapa yang down, per router dan per desa.
 * Route: perm network.view atau network.monitoring.view. Hanya membaca database
 * (data diperbarui oleh network:monitor tiap 2 menit / tombol Cek sekarang).
 */
class NetworkMonitoringController extends Controller
{
    public const PER_PAGE = 50;

    public function index(Request $request, ClientMonitoringService $monitor)
    {
        $filters = $request->validate(self::rules());
        $filters['state'] ??= 'down';
        $group = $filters['group'] ?? 'router';

        $clients = $monitor->clients($filters);
        $page = LengthAwarePaginator::resolveCurrentPage();

        return view('network.monitoring.index', [
            'filters' => $filters,
            'group' => $group,
            'summary' => $monitor->summary(),
            'groups' => $monitor->groups($group),
            'clients' => new LengthAwarePaginator(
                $clients->forPage($page, self::PER_PAGE)->values(),
                $clients->count(),
                self::PER_PAGE,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            ),
            'routers' => NetworkRouter::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'outages' => NetworkMonitorEvent::query()->open()
                ->whereIn('kind', [NetworkMonitorEvent::KIND_ROUTER, NetworkMonitorEvent::KIND_AREA])
                ->orderBy('started_at')->get(),
        ]);
    }

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'state' => ['nullable', Rule::in(array_merge(['all', 'monitored'], array_keys(ClientMonitoringService::STATES)))],
            'group' => ['nullable', Rule::in(['router', 'village'])],
            'type' => ['nullable', Rule::in(array_keys(ClientMonitoringService::TYPES))],
            'priority' => ['nullable', Rule::in([ClientMonitoringService::PRIORITY_HIGH, ClientMonitoringService::PRIORITY_NORMAL])],
            'router_id' => ['nullable', 'integer'],
            'village' => ['nullable', 'string', 'max:100'],
            'search' => ['nullable', 'string', 'max:100'],
        ];
    }
}
