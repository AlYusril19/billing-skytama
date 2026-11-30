<?php

namespace Landing\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Landing\Http\Requests\SettingsRequest;
use Landing\Models\AddonService;
use Landing\Models\Banner;
use Landing\Models\GalleryItem;
use Landing\Models\PackageDisplay;
use Landing\Models\Post;
use Landing\Models\Promo;
use Landing\Services\BillingData;
use Landing\Services\SiteContent;
use Landing\Support\LandingSettings;

/** Ringkasan konten + pengaturan landing (WA admin/sales, profil, SEO, area). */
class OverviewController extends Controller
{
    public function index(SiteContent $content, BillingData $billing, LandingSettings $settings): View
    {
        $stats = [
            ['label' => 'Banner tayang', 'value' => $content->banners()->count(), 'route' => 'landing.admin.banners.index', 'icon' => 'bx-images'],
            ['label' => 'Paket ditawarkan', 'value' => $content->packages()->count(), 'route' => 'landing.admin.packages.index', 'icon' => 'bx-wifi'],
            ['label' => 'Promo berjalan', 'value' => $content->promos()->count(), 'route' => 'landing.admin.promos.index', 'icon' => 'bx-purchase-tag'],
            ['label' => 'Layanan tambahan', 'value' => AddonService::where('is_active', true)->count(), 'route' => 'landing.admin.services.index', 'icon' => 'bx-briefcase'],
            ['label' => 'Berita terbit', 'value' => Post::visible()->count(), 'route' => 'landing.admin.posts.index', 'icon' => 'bx-news'],
            ['label' => 'Foto galeri', 'value' => GalleryItem::where('is_active', true)->count(), 'route' => 'landing.admin.gallery.index', 'icon' => 'bx-photo-album'],
        ];

        $unpublished = count($billing->packages()) - PackageDisplay::where('status', '!=', PackageDisplay::STATUS_HIDDEN)->whereIn('service_package_id', array_keys($billing->packages()))->count();

        return view('landing::admin.overview', [
            'stats' => $stats,
            'values' => $settings->all(),
            'company' => $content->company(),
            'gatewayAvailable' => $billing->whatsappGatewayAvailable(),
            'siteUrl' => route('landing.site.home'),
            'unpublished' => max(0, $unpublished),
            'draftPromos' => Promo::where('status', Promo::STATUS_DRAFT)->count(),
            'liveBannerCount' => Banner::where('is_active', true)->count(),
        ]);
    }

    public function update(SettingsRequest $request, LandingSettings $settings): RedirectResponse
    {
        $settings->update($request->validated());

        return redirect()->route('landing.admin.index')->with('success', 'Pengaturan landing page disimpan.');
    }
}
