<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Satu instance per proses agar driver notifikasi dipakai bersama.
        $this->app->singleton(\App\Services\Notification\NotificationService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Nama hari/bulan Indonesia di tampilan (translatedFormat), tanpa
        // mengubah bahasa pesan validasi aplikasi.
        \Carbon\Carbon::setLocale('id');

        // Pagination bawaan memakai markup Bootstrap 5 (tema Sneat).
        \Illuminate\Pagination\Paginator::useBootstrapFive();

        // Superadmin (role billing "superadmin" atau role Gudang "superadmin")
        // selalu lolos semua pengecekan hak akses — mencegah terkunci di luar.
        \Illuminate\Support\Facades\Gate::before(
            fn (\App\Models\User $user) => $user->isSuperAdmin() ? true : null
        );

        // @rupiah($nilai) → "Rp 150.000"
        \Illuminate\Support\Facades\Blade::directive('rupiah', fn (string $expression) => "<?php echo 'Rp '.number_format((float) ({$expression}), 0, ',', '.'); ?>");
    }
}
