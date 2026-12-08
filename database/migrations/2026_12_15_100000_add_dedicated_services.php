<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Support\Permissions;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Layanan dedicated internet & mitra (reseller):
 * - service_catalogs.service_type: broadband (PPPoE, harga paket) | dedicated (harga kesepakatan)
 *   | mitra (reseller: seperti dedicated + cashback / revenue share);
 * - customer_services.bandwidth_*: bandwidth kesepakatan per layanan (dedicated / mitra);
 * - customer_services.cashback_*: cashback mitra per bulan (manual) & tanggal cair;
 * - revenue_shares: dokumen revenue share mitra (terpisah dari invoice tagihan), dibuat saat tagihan lunas;
 * - customer_services.base_price + price_components: harga pokok kesepakatan & komponen
 *   (biaya admin %, BHP USO %, custom). monthly_price tetap total yang ditagih;
 * - service_package_changes: rincian & kecepatan sebelum/sesudah (riwayat upgrade dedicated);
 * - billings.price_breakdown: rincian harga bulanan saat tagihan dibuat;
 * - service_connections.ip_*: monitoring IP client (ping ICMP / TCP connect), tanpa PPPoE;
 * - tarif bawaan biaya admin & BHP USO di pengaturan grup "service".
 */
return new class extends Migration
{
    private const PERMISSIONS = ['revenue-shares.view', 'revenue-shares.manage'];

    private const SETTINGS = [
        ['key' => 'dedicated_admin_fee_percent', 'value' => '0', 'type' => 'number',
            'description' => 'Biaya admin dedicated bawaan (%)'],
        ['key' => 'dedicated_bhp_uso_percent', 'value' => '1.75', 'type' => 'number',
            'description' => 'BHP USO dedicated bawaan (%)'],
    ];

    public function up(): void
    {
        Schema::table('service_catalogs', function (Blueprint $table) {
            $table->string('service_type', 20)->default('broadband')->after('name');
        });

        Schema::table('customer_services', function (Blueprint $table) {
            $table->decimal('base_price', 15, 2)->nullable()->after('monthly_price');
            $table->json('price_components')->nullable()->after('base_price');
            $table->unsignedInteger('bandwidth_down')->nullable()->after('price_components'); // Mbps
            $table->unsignedInteger('bandwidth_up')->nullable()->after('bandwidth_down');
            $table->decimal('cashback_amount', 15, 2)->nullable()->after('bandwidth_up');
            $table->unsignedTinyInteger('cashback_payout_day')->nullable()->after('cashback_amount');
        });

        Schema::create('revenue_shares', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('customer_service_id')->constrained('customer_services');
            $table->foreignId('billing_id')->unique()->constrained('billings');
            $table->string('customer_name');
            $table->string('service_number', 50);
            $table->string('invoice_number', 50);
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->decimal('billing_total', 15, 2);
            $table->decimal('amount', 15, 2);
            $table->string('status', 20)->default('pending');   // pending | paid | cancelled
            $table->date('payout_date');
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('payout_method', 30)->nullable();
            $table->string('payout_reference', 100)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'payout_date']);
            $table->index(['customer_id', 'status']);
        });

        Schema::table('service_package_changes', function (Blueprint $table) {
            $table->string('from_speed', 50)->nullable()->after('to_package_name');
            $table->string('to_speed', 50)->nullable()->after('from_speed');
            $table->json('from_breakdown')->nullable()->after('to_price');
            $table->json('to_breakdown')->nullable()->after('from_breakdown');
        });

        Schema::table('billings', function (Blueprint $table) {
            $table->json('price_breakdown')->nullable()->after('prorate_snapshot');
        });

        Schema::table('service_connections', function (Blueprint $table) {
            $table->string('monitor_method', 10)->nullable()->after('ip_address');   // null = tidak dipantau | icmp | tcp
            $table->unsignedSmallInteger('monitor_port')->nullable()->after('monitor_method');
            $table->boolean('ip_online')->nullable()->after('ppp_down_event_id');
            $table->decimal('ip_latency_ms', 8, 2)->nullable()->after('ip_online');
            $table->unsignedTinyInteger('ip_loss_percent')->nullable()->after('ip_latency_ms');
            $table->timestamp('ip_checked_at')->nullable()->after('ip_loss_percent');
            $table->timestamp('ip_last_seen_at')->nullable()->after('ip_checked_at');
            $table->timestamp('ip_down_since')->nullable()->after('ip_last_seen_at');
            $table->foreignId('ip_down_event_id')->nullable()->after('ip_down_since')
                ->constrained('network_monitor_events')->nullOnDelete();
        });

        foreach (self::SETTINGS as $row) {
            DB::table('configurations')->insertOrIgnore($row + ['group' => 'service', 'created_at' => now(), 'updated_at' => now()]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (self::PERMISSIONS as $name) {
            $permission = Permission::findOrCreate($name, 'web');
            Role::where('name', Permissions::ADMIN)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('service_connections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ip_down_event_id');
            $table->dropColumn(['monitor_method', 'monitor_port', 'ip_online', 'ip_latency_ms', 'ip_loss_percent',
                'ip_checked_at', 'ip_last_seen_at', 'ip_down_since']);
        });

        Schema::dropIfExists('revenue_shares');
        Schema::table('billings', fn (Blueprint $table) => $table->dropColumn('price_breakdown'));
        Schema::table('service_package_changes', fn (Blueprint $table) => $table->dropColumn(['from_speed', 'to_speed', 'from_breakdown', 'to_breakdown']));
        Schema::table('customer_services', fn (Blueprint $table) => $table->dropColumn(['base_price', 'price_components',
            'bandwidth_down', 'bandwidth_up', 'cashback_amount', 'cashback_payout_day']));
        Schema::table('service_catalogs', fn (Blueprint $table) => $table->dropColumn('service_type'));

        DB::table('configurations')->whereIn('key', array_column(self::SETTINGS, 'key'))->delete();
        Permission::whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
