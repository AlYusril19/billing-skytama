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
        //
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
    }
}
