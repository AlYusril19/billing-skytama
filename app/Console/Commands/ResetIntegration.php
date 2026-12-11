<?php

namespace App\Console\Commands;

use App\Services\Integration\IntegrationSettingsService;
use App\Support\Integrations;
use Illuminate\Console\Command;

/** Darurat: hapus pengaturan koneksi dari web sehingga kembali memakai .env. */
class ResetIntegration extends Command
{
    protected $signature = 'integrations:reset {service : '.'whatsapp | telegram | duitku | all} {--force : Tanpa konfirmasi}';

    protected $description = 'Kembalikan pengaturan koneksi API (dari web) ke nilai .env';

    public function handle(IntegrationSettingsService $settings): int
    {
        $service = (string) $this->argument('service');
        $services = $service === 'all' ? Integrations::services() : [$service];

        foreach ($services as $name) {
            if (! Integrations::exists($name)) {
                $this->error("Koneksi '{$name}' tidak dikenal. Pilihan: ".implode(', ', Integrations::services()).', all.');

                return self::FAILURE;
            }
        }

        if (! $this->option('force') && ! $this->confirm('Hapus pengaturan web untuk '.implode(', ', $services).' dan kembali ke .env?', true)) {
            return self::SUCCESS;
        }

        foreach ($services as $name) {
            $count = $settings->reset($name, via: 'artisan');
            $this->info(Integrations::label($name).": {$count} pengaturan web dihapus, kembali ke .env.");
        }

        return self::SUCCESS;
    }
}
