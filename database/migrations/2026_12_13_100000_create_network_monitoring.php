<?php

use App\Services\Notification\NotificationSettings;
use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Monitoring jaringan pelanggan:
 * - service_connections: kapan terakhir terlihat online & sejak kapan terputus;
 * - network_monitor_events: riwayat gangguan client / router / area (desa atau router);
 * - pengaturan chat Telegram khusus jaringan;
 * - permission network.monitoring.view (halaman & API monitoring).
 */
return new class extends Migration
{
    private const PERMISSION = 'network.monitoring.view';

    public function up(): void
    {
        Schema::create('network_monitor_events', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);                     // client | router | area
            $table->foreignId('network_router_id')->nullable()->constrained('network_routers')->nullOnDelete();
            $table->foreignId('customer_service_id')->nullable()->constrained('customer_services')->nullOnDelete();
            $table->string('pppoe_username')->nullable();
            $table->string('group_type', 10)->nullable();   // area: router | village
            $table->string('group_key')->nullable();
            $table->string('label')->nullable();            // nama router / desa / pelanggan saat kejadian
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->string('end_reason', 20)->nullable();   // up | excluded | unmapped | cleared
            $table->json('details')->nullable();
            $table->timestamps();

            $table->index(['kind', 'ended_at']);
            $table->index('updated_at');
            $table->index(['kind', 'group_type', 'group_key', 'ended_at']);
        });

        Schema::table('service_connections', function (Blueprint $table) {
            $table->timestamp('ppp_last_seen_at')->nullable()->after('ppp_uptime');
            $table->timestamp('ppp_down_since')->nullable()->after('ppp_last_seen_at');
            $table->foreignId('ppp_down_event_id')->nullable()->after('ppp_down_since')
                ->constrained('network_monitor_events')->nullOnDelete();
        });

        // Status online yang sudah tercatat dianggap "terakhir terlihat" saat migrasi.
        DB::table('service_connections')->where('ppp_online', true)->update(['ppp_last_seen_at' => now()]);

        foreach (NotificationSettings::defaults() as $row) {
            if ($row['key'] === 'telegram_network_chat_ids'
                && ! DB::table('configurations')->where('key', $row['key'])->exists()) {
                DB::table('configurations')->insert($row + ['group' => 'notification', 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permission = Permission::findOrCreate(self::PERMISSION, 'web');
        foreach ([Permissions::ADMIN, Permissions::OPERATOR] as $role) {
            Role::where('name', $role)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('service_connections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ppp_down_event_id');
            $table->dropColumn(['ppp_last_seen_at', 'ppp_down_since']);
        });

        Schema::dropIfExists('network_monitor_events');
        DB::table('configurations')->where('key', 'telegram_network_chat_ids')->delete();
        Permission::where('name', self::PERMISSION)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
