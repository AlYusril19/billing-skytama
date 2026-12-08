<?php

namespace App\Http\Controllers;

use App\Models\Billing;
use App\Models\CustomerService;
use App\Services\CustomerService\DedicatedPricing;
use App\Services\Mitra\MitraService;
use Illuminate\Http\Request;

/**
 * Halaman mitra untuk akun Gudang ber-role "mitra" (hanya baca, data mitranya sendiri):
 * tarif, bandwidth, invoice bulanan & status bayar, cashback, status koneksi IP.
 * Akun mitra tidak punya role Billing; middleware billing.access mengarahkannya ke sini.
 */
class MitraPortalController extends Controller
{
    public function __construct(private MitraService $mitras) {}

    public function index(Request $request)
    {
        $service = $this->service($request);

        if (! $service) {
            return view('mitra-portal.unlinked', ['user' => $request->user()]);
        }

        return view('mitra-portal.index', [
            'service' => $service,
            'components' => app(DedicatedPricing::class)->normalize($service->price_components === null ? null : (array) $service->price_components),
            'invoices' => $this->mitras->invoices($service),
            'shares' => $service->revenueShares()->latest('id')->limit(12)->get(),
        ]);
    }

    /** Invoice mitra siap cetak (hanya invoice milik mitra ini). */
    public function invoice(Request $request, Billing $billing)
    {
        $service = $this->service($request);
        abort_unless($service && $billing->customer_service_id === $service->id, 404);

        return app(BillingController::class)->invoice($billing);
    }

    /** Layanan mitra yang ditautkan ke akun login; 403 untuk akun yang bukan mitra. */
    public static function serviceFor(?\App\Models\User $user): ?CustomerService
    {
        abort_unless($user?->isMitraAccount(), 403, 'Halaman ini khusus akun mitra.');

        return $user->mitraProfile?->services()->mitra()->with(['customer', 'connection'])->first();
    }

    private function service(Request $request): ?CustomerService
    {
        return self::serviceFor($request->user());
    }
}
