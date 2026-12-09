<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Menu Mitra Reseller: mitra dikelola terpisah dari layanan pelanggan biasa
 * (satu paket sistem "Mitra Reseller", invoice dihitung per mitra tiap bulan).
 * Paket & katalog sistemnya dibuat otomatis oleh MitraService saat mitra pertama didaftarkan.
 * - customers.is_mitra: data mitra diisi langsung di menu Mitra (bukan pelanggan SKYTAMA), disimpan
 *   sebagai baris customers agar invoice & pembayaran tetap berjalan, tetapi tidak tampil di menu Pelanggan.
 * - customers.mitra_user_id: akun Gudang ber-role "mitra" yang ditautkan ke mitra ini (1 akun = 1 mitra);
 *   akun itu login ke Billing dan hanya melihat halaman mitranya sendiri.
 * - customer_services.price_per_mbps + mitra_bandwidth_changes: harga internet per Mbps & riwayat
 *   bandwidth (tanggal berlaku) → tagihan internet mitra dihitung per segmen, prorata per hari.
 * - Invoice mitra = satu baris billings per bulan pemakaian (pokok + admin + BHP USO); rincian tagihan
 *   internet (informasi) & cashback disimpan di billings.price_breakdown (tanpa kolom baru).
 * - mitra_invoice_takedowns: permintaan take down (batalkan) invoice mitra satu bulan yang belum dibayar;
 *   diajukan admin, dijalankan setelah disetujui pemegang mitras.invoices.takedown (superadmin / owner).
 */
return new class extends Migration
{
    private const PERMISSIONS = ['mitras.view', 'mitras.manage'];

    /** Hanya superadmin (semua izin) atau role yang diberi khusus (mis. owner); tidak diberikan ke admin. */
    private const APPROVER_PERMISSIONS = ['mitras.invoices.takedown'];

    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('is_mitra')->default(false)->after('status')->index();
            $table->foreignId('mitra_user_id')->nullable()->unique()->after('is_mitra')
                ->constrained('users')->nullOnDelete();
        });

        Schema::table('customer_services', function (Blueprint $table) {
            $table->decimal('price_per_mbps', 15, 2)->nullable()->after('bandwidth_up');
        });

        Schema::create('mitra_bandwidth_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_service_id')->constrained('customer_services')->cascadeOnDelete();
            $table->date('effective_date');
            $table->unsignedInteger('bandwidth_down');   // Mbps yang diambil mitra (dasar hitung)
            $table->unsignedInteger('bandwidth_up')->nullable();
            $table->decimal('price_per_mbps', 15, 2);
            $table->string('notes', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['customer_service_id', 'effective_date'], 'mitra_bw_service_date_unique');
        });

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

        DB::table('configurations')->insertOrIgnore([
            [
                'key' => 'mitra_price_per_mbps',
                'value' => '0',
                'type' => 'number',
                'group' => 'service',
                'description' => 'Harga internet mitra per Mbps per bulan (bawaan; bisa beda per mitra)',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'key' => 'mitra_prorate_days',
                'value' => '30',
                'type' => 'integer',
                'group' => 'service',
                'description' => 'Pembagi hari prorata tagihan internet mitra (30 = harga bulanan / 30 per hari; 0 = jumlah hari bulan itu)',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (self::PERMISSIONS as $name) {
            $permission = Permission::findOrCreate($name, 'web');
            Role::where('name', Permissions::ADMIN)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
        }
        foreach (self::APPROVER_PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('mitra_invoice_takedowns');
        Schema::dropIfExists('mitra_bandwidth_changes');
        Schema::table('customer_services', fn (Blueprint $table) => $table->dropColumn('price_per_mbps'));

        Schema::table('customers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('mitra_user_id');
            $table->dropIndex(['is_mitra']);
            $table->dropColumn('is_mitra');
        });

        DB::table('configurations')->whereIn('key', ['mitra_price_per_mbps', 'mitra_prorate_days'])->delete();
        Permission::whereIn('name', [...self::PERMISSIONS, ...self::APPROVER_PERMISSIONS])->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
