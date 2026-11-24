<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7 — Billing Automation.
 *
 * 1. Satu layanan hanya boleh punya satu billing per periode (pengaman
 *    generate ganda; sebelumnya hanya dicek di aplikasi).
 * 2. Konfigurasi auto generate (ditambahkan bila belum ada, nilai yang
 *    sudah diatur user tidak ditimpa).
 */
return new class extends Migration
{
    private array $configurations = [
        [
            'key' => 'auto_generate_enabled',
            'value' => '0',
            'type' => 'boolean',
            'group' => 'billing',
            'description' => 'Generate billing otomatis setiap bulan',
        ],
        [
            'key' => 'auto_generate_day',
            'value' => '1',
            'type' => 'integer',
            'group' => 'billing',
            'description' => 'Tanggal generate billing otomatis (1–28)',
        ],
    ];

    public function up(): void
    {
        Schema::table('billings', function (Blueprint $table) {
            $table->unique(
                ['billing_period_id', 'customer_service_id'],
                'billings_period_service_unique'
            );
        });

        foreach ($this->configurations as $configuration) {
            DB::table('configurations')->insertOrIgnore($configuration + [
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Deskripsi lebih jelas untuk opsi yang sudah ada.
        DB::table('configurations')->where('key', 'billing_mode')
            ->update(['type' => 'select', 'description' => 'Mode penagihan (global / per layanan)']);
    }

    public function down(): void
    {
        Schema::table('billings', function (Blueprint $table) {
            $table->dropUnique('billings_period_service_unique');
        });

        DB::table('configurations')
            ->whereIn('key', array_column($this->configurations, 'key'))
            ->delete();
    }
};
