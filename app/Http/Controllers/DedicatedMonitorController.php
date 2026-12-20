<?php

namespace App\Http\Controllers;

use App\Models\CustomerService;
use App\Services\Network\DedicatedMonitoringService;
use App\Services\Network\IpProbe;
use App\Services\Network\NetworkQueryService;
use Illuminate\Http\Request;

/**
 * Pengaturan monitoring IP client layanan dedicated (tanpa PPPoE).
 * Route: perm network.mapping.
 */
class DedicatedMonitorController extends Controller
{
    public function __construct(private DedicatedMonitoringService $monitoring) {}

    public function edit(CustomerService $service)
    {
        $service->load(['customer', 'package.catalog', 'connection.ipDownEvent']);
        abort_unless($service->isDedicated(), 404);

        return view('network.dedicated.edit', [
            'service' => $service,
            'connection' => $service->connection,
            'methods' => IpProbe::METHODS,
        ]);
    }

    public function update(Request $request, CustomerService $service)
    {
        $service->load('package.catalog');
        abort_unless($service->isDedicated(), 404);

        $connection = $this->monitoring->configure($service, $request->validate(DedicatedMonitoringService::rules()));
        // Filter daftar Pemetaan PPPoE asal tetap dibawa supaya tombol Kembali kembali ke daftar yang sama.
        $edit = ['service' => $service] + NetworkQueryService::mappingReturnQuery($request->input('back'));

        if (! $connection->hasIpMonitor()) {
            return redirect()->route('network.dedicated.edit', $edit)->with('success', "Monitoring IP layanan {$service->service_number} dihentikan.");
        }

        $result = rescue(fn () => $this->monitoring->checkNow($service), null, report: false);
        $status = match (true) {
            $result === null => 'Layanan belum aktif: IP mulai dicek setelah layanan aktif.',
            $result['ok'] => 'Cek pertama: IP merespons ('.($result['latency_ms'] ?? '-').' ms, loss '.$result['loss_percent'].'%).',
            default => 'Cek pertama: IP belum merespons'.($result['error'] ? " ({$result['error']})" : '').'.',
        };

        return redirect()->route('network.dedicated.edit', $edit)
            ->with('success', "Monitoring IP {$connection->ip_address} disimpan. {$status}");
    }
}
