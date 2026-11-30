<?php

namespace App\Http\Controllers;

use App\Http\Requests\PppoeMappingRequest;
use App\Models\CustomerService;
use App\Models\NetworkRouter;
use App\Services\Network\NetworkQueryService;
use App\Services\Network\NetworkSyncService;
use App\Services\Network\PppoeMappingService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Pemetaan layanan → router + PPPoE secret (Phase 11).
 * Route: daftar = network.view, ubah = network.mapping.
 */
class PppoeMappingController extends Controller
{
    public function __construct(
        private PppoeMappingService $mapping,
        private NetworkSyncService $sync,
        private NetworkQueryService $query,
    ) {}

    public function index(Request $request)
    {
        $filters = $request->validate(NetworkQueryService::mappingRules());

        return view('network.mappings.index', [
            'services' => $this->query->mappings($filters),
            'routers' => NetworkRouter::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function edit(CustomerService $service)
    {
        $service->load(['customer', 'package', 'connection.router']);
        $routers = NetworkRouter::where('is_active', true)->orderBy('name')->get();

        return view('network.mappings.edit', [
            'service' => $service,
            'routers' => $routers,
            'suggestions' => $routers->mapWithKeys(fn (NetworkRouter $router) => [
                $router->id => array_column($this->sync->unmatchedSecrets($router), 'name'),
            ]),
        ]);
    }

    public function update(PppoeMappingRequest $request, CustomerService $service)
    {
        $data = $request->validated();

        try {
            $connection = $this->mapping->map(
                $service,
                NetworkRouter::findOrFail($data['network_router_id']),
                $data['pppoe_username'],
                $data['notes'] ?? null
            );
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return redirect()->route('network.mappings.index', ['search' => $service->service_number])
            ->with('success', "Layanan {$service->service_number} dipetakan ke secret {$connection->pppoe_username}.");
    }

    public function destroy(CustomerService $service)
    {
        try {
            $this->mapping->unmap($service);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', "Pemetaan PPPoE layanan {$service->service_number} dihapus.");
    }
}
