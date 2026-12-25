<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Appearance\ThemeService;
use App\Services\Chat\ChatService;
use App\Services\Network\RouterOs\RouterOsApiClient;
use App\Services\Network\RouterOs\RouterOsClient;
use App\Services\Notification\NotificationService;
use App\Services\NotificationCenter\ApprovalSources;
use App\Services\PaymentGateway\DuitkuClient;
use App\Services\PaymentGateway\PaymentGatewayClient;
use Carbon\Carbon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Phase 12: payment gateway di balik kontrak; ganti provider cukup ubah binding ini.
        $this->app->bind(PaymentGatewayClient::class, DuitkuClient::class);

        // Satu instance per proses agar driver notifikasi dipakai bersama.
        $this->app->singleton(NotificationService::class);

        // Notification Center: daftar sumber approval cukup dibangun sekali per proses.
        $this->app->singleton(ApprovalSources::class);
        // Chat: cache ringkasan data tertaut per request (di-reset antar request / job).
        $this->app->scoped(ChatService::class);
        // Tema tampilan: pilihan pengguna cukup dibaca sekali per request.
        $this->app->scoped(ThemeService::class);

        // Phase 11: client RouterOS dipakai bersama dalam satu request / job
        // (scoped = di-reset antar job pada queue worker).
        $this->app->scoped(
            RouterOsClient::class,
            fn () => new RouterOsApiClient((bool) config('services.routeros.verify_tls'))
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Nama hari/bulan Indonesia di tampilan (translatedFormat), tanpa
        // mengubah bahasa pesan validasi aplikasi.
        Carbon::setLocale('id');

        // Phase 12: rate limit portal pelanggan. Limiter bernama punya kunci sendiri-sendiri,
        // jadi batas ketat (bayar, login) tidak ikut terpakai oleh request biasa.
        $portalKey = fn (Request $request) => 'c'.(auth('customer')->id() ?? '').'|'.$request->ip();
        RateLimiter::for('portal', fn (Request $request) => Limit::perMinute(120)->by($portalKey($request)));
        RateLimiter::for('portal-sensitive', fn (Request $request) => Limit::perMinute(10)->by($portalKey($request)));
        RateLimiter::for('portal-status', fn (Request $request) => Limit::perMinute(30)->by($portalKey($request)));
        RateLimiter::for('portal-auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('portal-request', fn (Request $request) => Limit::perMinutes(10, 5)->by($request->ip()));

        // Rate limit admin & publik. `throttle:N,1` bawaan memakai SATU kunci (user/IP) untuk
        // semua route, sehingga batas ketat ikut terpakai request lain. Limiter di bawah
        // berkunci per route + pelaku, jadi tiap batas berdiri sendiri.
        $actor = fn (Request $request) => $request->user() ? 'u'.$request->user()->getAuthIdentifier() : 'ip'.$request->ip();
        $perRoute = fn (Request $request) => ($request->route()?->getName() ?? $request->path()).'|'.$actor($request);
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(10)->by(($request->route()?->getName() ?? $request->path()).'|'.$request->ip()));
        RateLimiter::for('sensitive', fn (Request $request) => Limit::perMinute(10)->by($perRoute($request)));
        RateLimiter::for('notify', fn (Request $request) => Limit::perMinute(20)->by($perRoute($request)));
        RateLimiter::for('action', fn (Request $request) => Limit::perMinute(30)->by($perRoute($request)));
        // Tema tampilan: menggeser pemilih warna menyimpan beberapa kali berturut-turut.
        RateLimiter::for('theme', fn (Request $request) => Limit::perMinute(120)->by($perRoute($request)));
        // Pencarian di bar atas: satu permintaan setiap jeda mengetik.
        RateLimiter::for('search', fn (Request $request) => Limit::perMinute(120)->by($perRoute($request)));
        // Panduan: pencarian & indeks (indeks diambil sekali per halaman, hasil dicari di browser).
        RateLimiter::for('guide', fn (Request $request) => Limit::perMinute(120)->by($perRoute($request)));
        // Sinkronisasi PWA petugas kolektif: satu request per transaksi, antrean bisa puluhan item.
        RateLimiter::for('collection-sync', fn (Request $request) => Limit::perMinute(180)->by($perRoute($request)));
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by($actor($request)));
        // API finance: kunci sendiri per klien API, tidak berbagi jatah dengan endpoint lain.
        RateLimiter::for('finance-api', fn (Request $request) => Limit::perMinute((int) config('services.finance_api.per_minute', 120))
            ->by('finance|'.($request->attributes->get('api_client')?->id ?? $actor($request))));
        RateLimiter::for('public-pay', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
        // Phase 13: API publik baca-saja & landing page.
        RateLimiter::for('public-api', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('gateway-callback', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));

        // Pagination bawaan memakai markup Bootstrap 5 (tema Sneat).
        Paginator::useBootstrapFive();

        // Superadmin (role billing "superadmin" atau role Gudang "superadmin")
        // selalu lolos semua pengecekan hak akses — mencegah terkunci di luar.
        Gate::before(
            fn (User $user) => $user->isSuperAdmin() ? true : null
        );

        // @rupiah($nilai) → "Rp 150.000"
        Blade::directive('rupiah', fn (string $expression) => "<?php echo 'Rp '.number_format((float) ({$expression}), 0, ',', '.'); ?>");
    }
}
