<?php

namespace Landing;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Landing\Models\AddonService;
use Landing\Models\Banner;
use Landing\Models\GalleryItem;
use Landing\Models\PackageDisplay;
use Landing\Models\Post;
use Landing\Models\Promo;

/**
 * Phase 13 — modul Landing Page SKYTAMA.
 *
 * Semua kode landing ada di folder landing/ (namespace Landing\). Billing
 * hanya disentuh lewat titik sambung: provider ini, grup permission
 * `landing` di App\Support\Permissions, menu sidebar, dan API publik
 * App\Services\PublicCatalog\PublicCatalogService.
 *
 * Route publik:
 * - LANDING_DOMAIN terisi (produksi, mis. skytama.com) → dilayani di domain itu.
 * - LANDING_DOMAIN kosong (dev) → dilayani di prefix /site.
 * Route publik didaftarkan di boot() — sebelum routes/web.php — agar "/" di
 * domain landing tidak tertangkap redirect "/" → "/dashboard" milik Billing.
 */
class LandingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/landing.php', 'landing');
    }

    public function boot(): void
    {
        $base = dirname(__DIR__);

        $this->loadViewsFrom($base.'/resources/views', 'landing');
        $this->loadMigrationsFrom($base.'/database/migrations');

        Route::model('landingBanner', Banner::class);
        Route::model('landingService', AddonService::class);
        Route::model('landingPost', Post::class);
        Route::model('landingGalleryItem', GalleryItem::class);
        Route::model('landingPromo', Promo::class);
        Route::model('landingPackage', PackageDisplay::class);

        // Rate limit situs publik & form daftar (kunci per IP).
        RateLimiter::for('landing-site', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('landing-register', fn (Request $request) => [
            Limit::perMinutes(10, 3)->by('reg-10m|'.$request->ip()),
            Limit::perDay(10)->by('reg-day|'.$request->ip()),
        ]);

        if ($this->app->routesAreCached()) {
            return;
        }

        // Situs publik.
        $site = Route::middleware('web')->name('landing.site.');
        $domain = trim((string) config('landing.domain'));
        $domain !== '' ? $site->domain($domain) : $site->prefix(config('landing.dev_prefix', 'site'));
        $site->group($base.'/routes/site.php');

        // Dashboard Billing: Konfigurasi Landing Page.
        Route::middleware(['web', 'auth', 'billing.access'])
            ->prefix('landing-page')
            ->name('landing.admin.')
            ->group($base.'/routes/admin.php');

        // API: konten publik (tanpa login) + pengelolaan (token admin / API key).
        Route::middleware('api')
            ->prefix('api/v1/landing')
            ->name('api.v1.landing.')
            ->group($base.'/routes/api.php');
    }
}
