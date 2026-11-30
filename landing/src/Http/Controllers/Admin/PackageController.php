<?php

namespace Landing\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServicePackage;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Landing\Http\Requests\PackageDisplayRequest;
use Landing\Models\PackageDisplay;
use Landing\Services\ContentService;
use Landing\Services\SiteContent;

/**
 * Tampilan paket di landing. Daftar paket, nama, kecepatan & harga dibaca
 * dari Billing; di sini hanya info pemasaran & status publikasi website.
 */
class PackageController extends Controller
{
    public function index(SiteContent $content): View
    {
        $displays = PackageDisplay::all()->keyBy('service_package_id');
        $promoBySlug = $content->packages()->keyBy('id');

        return view('landing::admin.packages.index', [
            'packages' => ServicePackage::with('catalog:id,name,is_active')->orderBy('monthly_price')->orderBy('name')->get(),
            'displays' => $displays,
            'offered' => $promoBySlug,
        ]);
    }

    public function edit(ServicePackage $servicePackage): View
    {
        return view('landing::admin.packages.form', [
            'package' => $servicePackage->load('catalog:id,name,is_active'),
            'display' => PackageDisplay::firstWhere('service_package_id', $servicePackage->id)
                ?? new PackageDisplay(['status' => PackageDisplay::STATUS_HIDDEN, 'highlights' => ['Internet Unlimited', 'Tanpa FUP', 'Support 24/7']]),
        ]);
    }

    public function update(PackageDisplayRequest $request, ServicePackage $servicePackage, ContentService $content): RedirectResponse
    {
        $content->savePackageDisplay($servicePackage, $request->validated());

        return redirect()->route('landing.admin.packages.index')->with('success', 'Tampilan paket '.$servicePackage->name.' disimpan.');
    }
}
