<?php

namespace Landing\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Landing\Http\Requests\PromoRequest;
use Landing\Models\PackageDisplay;
use Landing\Models\Promo;
use Landing\Services\BillingData;
use Landing\Services\ContentService;

class PromoController extends Controller
{
    public function __construct(private ContentService $content) {}

    public function index(): View
    {
        return view('landing::admin.promos.index', [
            'promos' => Promo::with('packages:id,name')->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'draft' THEN 1 ELSE 2 END")->orderByDesc('starts_at')->get(),
        ]);
    }

    public function create(BillingData $billing): View
    {
        return view('landing::admin.promos.form', [
            'promo' => new Promo(['status' => Promo::STATUS_DRAFT, 'starts_at' => now()->startOfDay()]),
            'packages' => $this->selectablePackages($billing),
            'selected' => [],
        ]);
    }

    public function store(PromoRequest $request): RedirectResponse
    {
        $this->content->savePromo(new Promo, $request->validated(), $request->file('image'));

        return redirect()->route('landing.admin.promos.index')->with('success', 'Promo disimpan.');
    }

    public function edit(Promo $landingPromo, BillingData $billing): View
    {
        return view('landing::admin.promos.form', [
            'promo' => $landingPromo,
            'packages' => $this->selectablePackages($billing),
            'selected' => $landingPromo->packages()->pluck('service_packages.id')->all(),
        ]);
    }

    public function update(PromoRequest $request, Promo $landingPromo): RedirectResponse
    {
        $this->content->savePromo($landingPromo, $request->validated(), $request->file('image'));

        return redirect()->route('landing.admin.promos.index')->with('success', 'Promo diperbarui.');
    }

    public function destroy(Promo $landingPromo): RedirectResponse
    {
        $this->content->delete($landingPromo);

        return redirect()->route('landing.admin.promos.index')->with('success', 'Promo dihapus.');
    }

    /**
     * Paket yang boleh dipilih: aktif di Billing & berstatus Aktif di landing.
     *
     * @return list<array<string, mixed>>
     */
    private function selectablePackages(BillingData $billing): array
    {
        $billingPackages = $billing->packages();

        return PackageDisplay::where('status', PackageDisplay::STATUS_ACTIVE)->get()
            ->filter(fn ($d) => isset($billingPackages[$d->service_package_id]))
            ->map(fn ($d) => $billingPackages[$d->service_package_id])
            ->sortBy('monthly_price')->values()->all();
    }
}
