<?php

namespace App\Http\Controllers;

use App\Models\CashierOffice;
use App\Services\Cashier\CashierGeofenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Konfigurasi → Kantor Kasir: titik & radius tempat kasir boleh melayani pembayaran tunai. */
class CashierOfficeController extends Controller
{
    public function __construct(private CashierGeofenceService $geofence) {}

    public function index(Request $request): View
    {
        $offices = CashierOffice::query()->orderByDesc('is_active')->orderBy('name')->get();

        return view('configurations.cashier-offices', [
            'offices' => $offices,
            'mapOffices' => $offices->map(fn (CashierOffice $o) => [
                'id' => $o->id, 'name' => $o->name, 'lat' => $o->latitude, 'lng' => $o->longitude, 'r' => $o->radius_m, 'active' => $o->is_active,
            ])->values(),
            'editing' => $request->filled('ubah') ? $offices->firstWhere('id', $request->integer('ubah')) : null,
            'maxAccuracy' => CashierGeofenceService::MAX_ACCURACY,
            'radiusMin' => CashierGeofenceService::RADIUS_MIN,
            'radiusMax' => CashierGeofenceService::RADIUS_MAX,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $office = $this->geofence->saveOffice(null, $request->validate(CashierGeofenceService::officeRules(), $this->messages()));

        return redirect()->route('configurations.cashier-offices')->with('success', "Kantor {$office->name} ditambahkan.");
    }

    public function update(Request $request, CashierOffice $office): RedirectResponse
    {
        $this->geofence->saveOffice($office, $request->validate(CashierGeofenceService::officeRules(), $this->messages()));

        return redirect()->route('configurations.cashier-offices')->with('success', "Kantor {$office->name} diperbarui.");
    }

    public function destroy(CashierOffice $office): RedirectResponse
    {
        $name = $office->name;
        $this->geofence->deleteOffice($office);

        return redirect()->route('configurations.cashier-offices')->with('success', "Kantor {$name} dihapus.");
    }

    private function messages(): array
    {
        return [
            'latitude.required' => 'Tentukan titik kantor: klik peta atau isi koordinat.',
            'longitude.required' => 'Tentukan titik kantor: klik peta atau isi koordinat.',
            'radius_m.min' => 'Radius minimal :min meter.',
            'radius_m.max' => 'Radius maksimal :max meter.',
        ];
    }
}
