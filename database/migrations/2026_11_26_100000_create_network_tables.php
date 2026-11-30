<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Phase 11 — Integrasi MikroTik / PPPoE (multi-router).
 *
 * - network_routers      : router MikroTik + kredensial API (password terenkripsi APP_KEY).
 * - service_connections  : diperluas menjadi pemetaan layanan → router + PPPoE secret,
 *                          plus snapshot status jaringan (terpisah dari status bisnis).
 * - network_actions      : permintaan suspend / restore (persetujuan → job → verifikasi).
 * - network_action_logs  : langkah eksekusi per tindakan (append-only, tanpa kredensial).
 * - network_sync_logs    : riwayat sinkronisasi & health check per router.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'network.view', 'network.routers.manage', 'network.mapping',
        'network.actions.request', 'network.actions.approve',
    ];

    public function up(): void
    {
        Schema::create('network_routers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('host');
            $table->unsignedInteger('port')->default(8728);
            $table->boolean('use_ssl')->default(false);
            $table->string('username', 100);
            $table->text('password'); // terenkripsi (cast encrypted)
            $table->unsignedSmallInteger('timeout')->default(10);
            $table->string('isolation_profile', 100)->nullable(); // kosong = suspend dengan disable secret
            $table->string('location')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);

            // Hasil monitoring terakhir
            $table->string('identity')->nullable();
            $table->string('routeros_version', 50)->nullable();
            $table->string('last_status', 20)->default('unknown'); // unknown | online | offline
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->json('health')->nullable();
            $table->unsignedInteger('active_sessions')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamp('offline_alerted_at')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('service_connections', function (Blueprint $table) {
            // K6: password PPPoE tidak disimpan di Billing (sudah ada di router). Tabel belum pernah dipakai.
            $table->dropColumn('pppoe_password');
        });

        Schema::table('service_connections', function (Blueprint $table) {
            $table->foreignId('network_router_id')->nullable()->after('customer_service_id')
                ->constrained('network_routers')->nullOnDelete();
            $table->string('secret_ref', 50)->nullable();          // .id secret di RouterOS
            $table->string('original_profile', 100)->nullable();   // profile sebelum diisolir
            $table->timestamp('mapped_at')->nullable();
            $table->foreignId('mapped_by')->nullable()->constrained('users')->nullOnDelete();

            // Snapshot jaringan (hasil sync / tindakan) — terpisah dari status layanan.
            $table->boolean('secret_exists')->nullable();
            $table->boolean('secret_disabled')->nullable();
            $table->string('secret_profile', 100)->nullable();
            $table->boolean('ppp_online')->default(false);
            $table->string('ppp_address', 50)->nullable();
            $table->string('ppp_uptime', 50)->nullable();
            $table->timestamp('last_synced_at')->nullable();

            $table->unique('customer_service_id');
            $table->unique(['network_router_id', 'pppoe_username']);
        });

        Schema::create('network_actions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('customer_service_id')->constrained('customer_services')->cascadeOnDelete();
            $table->foreignId('network_router_id')->nullable()->constrained('network_routers')->nullOnDelete();
            $table->string('pppoe_username', 100)->nullable();
            $table->string('type', 20);    // suspend | restore
            $table->string('method', 20)->nullable(); // profile | disable
            $table->string('status', 20);  // pending_approval | approved | running | succeeded | failed | cancelled
            $table->string('source', 30)->default('manual'); // suspension_review | restore_review | archive | manual | retry
            $table->text('reason')->nullable();
            $table->json('billing_snapshot')->nullable();

            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('retry_of_id')->nullable()->constrained('network_actions')->nullOnDelete();

            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->json('before_state')->nullable();
            $table->json('after_state')->nullable();
            $table->string('error', 1000)->nullable();
            $table->timestamps();

            $table->index(['customer_service_id', 'status']);
            $table->index(['status', 'updated_at']);
        });

        Schema::create('network_action_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_action_id')->constrained('network_actions')->cascadeOnDelete();
            $table->string('step', 30);
            $table->string('level', 10)->default('info'); // info | warning | error
            $table->string('message', 1000);
            $table->json('context')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('network_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_router_id')->constrained('network_routers')->cascadeOnDelete();
            $table->string('type', 20);   // sync | health
            $table->string('status', 20); // succeeded | failed
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('secrets_count')->nullable();
            $table->unsignedInteger('active_count')->nullable();
            $table->unsignedInteger('matched_count')->nullable();
            $table->unsignedInteger('unmatched_secrets_count')->nullable();
            $table->unsignedInteger('missing_secrets_count')->nullable();
            $table->json('details')->nullable();
            $table->string('error', 1000)->nullable();
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['network_router_id', 'type', 'id']);
        });

        // Permission baru untuk role yang sudah ada (seeder hanya mengisi role baru).
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }

        foreach ([Permissions::SUPERADMIN, Permissions::ADMIN, Permissions::OPERATOR] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            $role?->givePermissionTo(array_values(array_intersect(self::PERMISSIONS, Permissions::defaultsFor($roleName))));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('network_sync_logs');
        Schema::dropIfExists('network_action_logs');
        Schema::dropIfExists('network_actions');

        Schema::table('service_connections', function (Blueprint $table) {
            $table->dropUnique(['network_router_id', 'pppoe_username']);
            $table->dropUnique(['customer_service_id']);
            $table->dropConstrainedForeignId('network_router_id');
            $table->dropConstrainedForeignId('mapped_by');
            $table->dropColumn([
                'secret_ref', 'original_profile', 'mapped_at', 'secret_exists', 'secret_disabled',
                'secret_profile', 'ppp_online', 'ppp_address', 'ppp_uptime', 'last_synced_at',
            ]);
            $table->string('pppoe_password')->nullable();
        });

        Schema::dropIfExists('network_routers');

        Permission::whereIn('name', self::PERMISSIONS)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
