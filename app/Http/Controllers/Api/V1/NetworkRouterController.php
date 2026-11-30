<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\NetworkRouterRequest;
use App\Http\Requests\PppoeMappingRequest;
use App\Http\Resources\NetworkMappingResource;
use App\Http\Resources\NetworkRouterResource;
use App\Models\CustomerService;
use App\Models\NetworkRouter;
use App\Services\Network\NetworkQueryService;
use App\Services\Network\NetworkSyncService;
use App\Services\Network\PppoeMappingService;
use App\Services\Network\RouterManagementService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * API jaringan: dashboard, router, sinkronisasi, pemetaan PPPoE (Phase 11).
 */
class NetworkRouterController extends Controller
{
    public function __construct(
        private RouterManagementService $routers,
        private NetworkSyncService $sync,
        private NetworkQueryService $query,
        private PppoeMappingService $mapping,
    ) {}

    /** GET /network/dashboard */
    public function dashboard()
    {
        return response()->json(['data' => [
            'stats' => $this->query->dashboardStats(),
            'routers' => NetworkRouterResource::collection(NetworkRouter::withCount('connections')->orderBy('name')->get()),
        ]]);
    }

    /** GET /network/routers */
    public function index()
    {
        return NetworkRouterResource::collection(NetworkRouter::withCount('connections')->orderBy('name')->get());
    }

    /** GET /network/routers/{router} */
    public function show(NetworkRouter $router)
    {
        return (new NetworkRouterResource($router->loadCount('connections')))->additional(['meta' => [
            'unmatched_secrets' => $this->sync->unmatchedSecrets($router),
            'sync_logs' => $router->syncLogs()->latest('id')->limit(20)->get()
                ->map->only(['id', 'type', 'status', 'secrets_count', 'active_count', 'matched_count',
                    'unmatched_secrets_count', 'missing_secrets_count', 'error', 'created_at']),
        ]]);
    }

    /** POST /network/routers */
    public function store(NetworkRouterRequest $request)
    {
        return (new NetworkRouterResource($this->routers->create($request->validated())))
            ->response()->setStatusCode(201);
    }

    /** PUT /network/routers/{router} */
    public function update(NetworkRouterRequest $request, NetworkRouter $router)
    {
        return new NetworkRouterResource($this->routers->update($router, $request->validated()));
    }

    /** DELETE /network/routers/{router} */
    public function destroy(NetworkRouter $router)
    {
        try {
            $this->routers->delete($router);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->noContent();
    }

    /** POST /network/routers/{router}/test */
    public function test(NetworkRouter $router)
    {
        $result = $this->routers->test($router);

        return response()->json(['data' => $result + [
            'isolation_profile_found' => ! filled($router->isolation_profile)
                || in_array($router->isolation_profile, $result['profiles'] ?? [], true),
        ]], $result['ok'] ? 200 : 502);
    }

    /** POST /network/routers/{router}/sync */
    public function sync(NetworkRouter $router)
    {
        $log = $this->sync->sync($router, Auth::id());

        return response()->json(['data' => $log->only([
            'id', 'status', 'secrets_count', 'active_count', 'matched_count',
            'unmatched_secrets_count', 'missing_secrets_count', 'details', 'error', 'created_at',
        ])], $log->status === 'succeeded' ? 200 : 502);
    }

    /** GET /network/mappings */
    public function mappings(Request $request)
    {
        $filters = $request->validate(NetworkQueryService::mappingRules());

        return NetworkMappingResource::collection($this->query->mappings($filters, (int) ($filters['per_page'] ?? 25)));
    }

    /** PUT /services/{service}/network-mapping */
    public function map(PppoeMappingRequest $request, CustomerService $service)
    {
        $data = $request->validated();

        $this->mapping->map($service, NetworkRouter::findOrFail($data['network_router_id']), $data['pppoe_username'], $data['notes'] ?? null);

        return new NetworkMappingResource($service->fresh(['customer', 'package', 'connection.router']));
    }

    /** DELETE /services/{service}/network-mapping */
    public function unmap(CustomerService $service)
    {
        $this->mapping->unmap($service);

        return new NetworkMappingResource($service->fresh(['customer', 'package', 'connection.router']));
    }
}
