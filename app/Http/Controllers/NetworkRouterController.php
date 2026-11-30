<?php

namespace App\Http\Controllers;

use App\Http\Requests\NetworkRouterRequest;
use App\Models\NetworkAction;
use App\Models\NetworkRouter;
use App\Services\Network\NetworkMonitoringService;
use App\Services\Network\NetworkQueryService;
use App\Services\Network\NetworkSyncService;
use App\Services\Network\RouterManagementService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Dashboard jaringan & router MikroTik (Phase 11).
 * Route: lihat = network.view, kelola = network.routers.manage, sync = network.mapping.
 */
class NetworkRouterController extends Controller
{
    public function __construct(
        private RouterManagementService $routers,
        private NetworkSyncService $sync,
        private NetworkQueryService $query,
    ) {}

    public function dashboard()
    {
        return view('network.dashboard', [
            'stats' => $this->query->dashboardStats(),
            'routers' => NetworkRouter::query()->withCount('connections')->orderBy('name')->get(),
            'recentActions' => NetworkAction::with(['service.customer' => fn ($q) => $q->withTrashed(), 'router'])
                ->latest('id')->limit(10)->get(),
        ]);
    }

    /**
     * Cek kesehatan satu router sekarang (tanpa menunggu jadwal network:health 5 menit).
     * Hanya membaca dari router; tidak mengubah PPPoE secret pelanggan.
     */
    public function poll(Request $request, NetworkRouter $router, NetworkMonitoringService $monitoring)
    {
        abort_unless($router->is_active, 422, 'Router nonaktif.');
        $result = $monitoring->poll($router, Auth::id(), false);
        $message = $result['ok']
            ? "{$router->name} online: {$result['active']} sesi PPPoE aktif."
            : "{$router->name} tidak dapat dihubungi: {$result['error']}";

        if ($request->expectsJson()) {
            return response()->json(['ok' => $result['ok'], 'message' => $message], $result['ok'] ? 200 : 502);
        }

        return back()->with($result['ok'] ? 'success' : 'error', $message);
    }

    public function index()
    {
        return view('network.routers.index', [
            'routers' => NetworkRouter::query()->withCount('connections')->orderBy('name')->get(),
        ]);
    }

    public function show(NetworkRouter $router)
    {
        return view('network.routers.show', [
            'router' => $router->loadCount('connections'),
            'logs' => $router->syncLogs()->with('trigger')->latest('id')->limit(30)->get(),
            'unmatched' => $this->sync->unmatchedSecrets($router),
        ]);
    }

    public function create()
    {
        return view('network.routers.create', ['router' => new NetworkRouter(['port' => 8728, 'timeout' => 10, 'is_active' => true, 'isolation_profile' => 'expired'])]);
    }

    public function store(NetworkRouterRequest $request)
    {
        $router = $this->routers->create($request->validated());

        return redirect()->route('network.routers.show', $router)
            ->with('success', "Router {$router->name} ditambahkan. Jalankan Tes Koneksi untuk memastikan akses API.");
    }

    public function edit(NetworkRouter $router)
    {
        return view('network.routers.edit', ['router' => $router]);
    }

    public function update(NetworkRouterRequest $request, NetworkRouter $router)
    {
        $this->routers->update($router, $request->validated());

        return redirect()->route('network.routers.show', $router)->with('success', 'Router diperbarui.');
    }

    public function destroy(NetworkRouter $router)
    {
        try {
            $this->routers->delete($router);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('network.routers.index')->with('success', "Router {$router->name} dihapus.");
    }

    public function test(NetworkRouter $router)
    {
        $result = $this->routers->test($router);

        if (! $result['ok']) {
            return back()->with('error', 'Tes koneksi gagal: '.$result['error']);
        }

        $message = "Terhubung ke {$result['identity']} (RouterOS {$result['version']}), {$result['active']} sesi PPPoE aktif.";

        if (filled($router->isolation_profile) && ! in_array($router->isolation_profile, $result['profiles'], true)) {
            return back()->with('warning', $message." Namun profile isolir \"{$router->isolation_profile}\" tidak ada di router.");
        }

        return back()->with('success', $message);
    }

    public function sync(NetworkRouter $router)
    {
        $log = $this->sync->sync($router, Auth::id());

        return $log->status === 'succeeded'
            ? back()->with('success', "Sinkronisasi selesai: {$log->secrets_count} secret, {$log->matched_count} cocok, {$log->unmatched_secrets_count} belum dipetakan, {$log->missing_secrets_count} layanan kehilangan secret.")
            : back()->with('error', 'Sinkronisasi gagal: '.$log->error);
    }
}
