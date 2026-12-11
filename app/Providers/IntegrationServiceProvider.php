<?php

namespace App\Providers;

use App\Services\Integration\IntegrationSettingsService;
use Illuminate\Support\ServiceProvider;

/**
 * Menimpa config koneksi (Gudang, WhatsApp, Telegram, Duitku) dengan nilai yang
 * diatur dari web (menu Sistem → Koneksi API). Kosong / tabel belum ada = .env.
 * Didaftarkan paling awal agar provider & service lain membaca nilai efektif.
 */
class IntegrationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(IntegrationSettingsService::class);
    }

    public function boot(): void
    {
        // config:cache / optimize membekukan config ke file: jangan ikut membekukan nilai web
        // (termasuk rahasia yang sudah didekripsi). Nilai web tetap diterapkan saat runtime.
        if ($this->app->runningConsoleCommand('config:cache', 'optimize')) {
            return;
        }

        $this->app->make(IntegrationSettingsService::class)->applyToConfig();
    }
}
