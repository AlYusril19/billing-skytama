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
 * Phase 12 — Portal pelanggan.
 *
 * - customer_accounts       : akun login pelanggan (guard `customer`), terpisah dari users (admin/Gudang).
 *                             Satu customer = satu akun. Dibuat lewat undangan admin atau permintaan
 *                             aktivasi mandiri yang disetujui admin; password diisi pelanggan sendiri.
 * - customer_account_tokens : token sekali pakai (aktivasi, reset password) & token API portal.
 *                             Hanya hash SHA-256 yang disimpan.
 * - customer_change_requests: permintaan ubah data (No. HP, alamat) yang perlu persetujuan admin.
 * - online_payments.source  : asal transaksi (admin | public | portal) untuk pelacakan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->unique()->constrained('customers')->cascadeOnDelete();
            $table->string('password')->nullable();
            // requested (aktivasi mandiri, menunggu admin) | invited (link aktivasi dikirim) | active | disabled
            $table->string('status', 20)->default('invited');
            $table->string('request_phone', 30)->nullable(); // nomor yang dipakai saat aktivasi mandiri
            $table->timestamp('requested_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('password_changed_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->string('disabled_reason')->nullable();
            $table->foreignId('disabled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('disabled_at')->nullable();
            $table->rememberToken();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('customer_account_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_account_id')->constrained('customer_accounts')->cascadeOnDelete();
            $table->string('type', 20); // activation | reset | api
            $table->string('token_hash', 64)->unique();
            $table->string('name', 100)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->index(['customer_account_id', 'type']);
        });

        Schema::create('customer_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('customer_account_id')->nullable()->constrained('customer_accounts')->nullOnDelete();
            $table->json('old_values');
            $table->json('new_values');
            $table->string('reason')->nullable();
            $table->string('status', 20)->default('pending'); // pending | approved | rejected | cancelled
            $table->string('review_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['customer_id', 'status']);
        });

        Schema::table('online_payments', function (Blueprint $table) {
            $table->string('source', 20)->default('admin')->after('purpose'); // admin | public | portal
            $table->foreignId('customer_account_id')->nullable()->after('customer_service_id')
                ->constrained('customer_accounts')->nullOnDelete();
        });

        // Pengaturan notifikasi baru (DB lama tidak menjalankan ulang seeder).
        foreach (NotificationSettings::defaults() as $row) {
            if (in_array($row['key'], ['notify_portal_transactions', 'notify_service_status'], true)
                && ! DB::table('configurations')->where('key', $row['key'])->exists()) {
                DB::table('configurations')->insert($row + ['group' => 'notification', 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['portal.view', 'portal.manage'] as $name) {
            $permission = Permission::findOrCreate($name, 'web');

            foreach ([Permissions::ADMIN, Permissions::OPERATOR] as $role) {
                if (in_array($name, Permissions::defaultsFor($role), true)) {
                    Role::where('name', $role)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('online_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_account_id');
            $table->dropColumn('source');
        });

        Schema::dropIfExists('customer_change_requests');
        Schema::dropIfExists('customer_account_tokens');
        Schema::dropIfExists('customer_accounts');

        Permission::whereIn('name', ['portal.view', 'portal.manage'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
