<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Melengkapi migration 2026_12_16_100000_add_mitra_reseller_menu.
 *
 * Isi migration itu ditambah di v0.1.13 (tabel mitra_invoice_takedowns, konfigurasi mitra_prorate_days,
 * izin mitras.invoices.takedown) SETELAH versi v0.1.12-nya sudah dijalankan di server. Laravel menganggap
 * migration itu sudah jalan, jadi tambahannya tidak pernah dibuat dan halaman Mitra Reseller error 500
 * (tabel mitra_invoice_takedowns tidak ada).
 *
 * Idempoten: di DB yang sudah lengkap (instalasi baru, dev) tidak mengubah apa pun.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mitra_invoice_takedowns')) {
            Schema::create('mitra_invoice_takedowns', function (Blueprint $table) {
                $table->id();
                $table->foreignId('customer_service_id')->constrained('customer_services')->cascadeOnDelete();
                $table->foreignId('billing_period_id')->constrained('billing_periods')->cascadeOnDelete();
                $table->json('billing_ids');                      // invoice bulan itu saat diajukan
                $table->string('invoice_numbers', 255);
                $table->decimal('total_amount', 15, 2);
                $table->string('reason', 500);
                $table->string('status', 20)->default('pending'); // pending | approved | rejected
                $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->string('decision_note', 500)->nullable();
                $table->timestamps();

                $table->index(['status', 'created_at']);
            });
        }

        // insertOrIgnore: nilai yang sudah diatur admin tidak ditimpa
        DB::table('configurations')->insertOrIgnore([
            'key' => 'mitra_prorate_days',
            'value' => '30',
            'type' => 'integer',
            'group' => 'service',
            'description' => 'Pembagi hari prorata tagihan internet mitra (30 = harga bulanan / 30 per hari; 0 = jumlah hari bulan itu)',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        // hanya superadmin (semua izin) atau role yang diberi khusus; tidak diberikan ke admin
        Permission::findOrCreate('mitras.invoices.takedown', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Sengaja kosong: tabel, konfigurasi, dan izin ini milik migration 2026_12_16_100000;
        // menghapusnya di sini akan merusak DB yang sudah lengkap.
    }
};
