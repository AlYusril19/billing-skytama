<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Info transfer bank & verifikasi pembayaran (revisi Payment Authorization).
 *
 * - Hanya menambah kolom (nullable); pembayaran lama tetap utuh tanpa data bank.
 * - Verifikasi = tanda pembayaran sudah dicek dengan mutasi/bukti bank; TIDAK
 *   mengubah status tagihan (keputusan user 2026-11-28).
 * - Permission baru payments.view / verify / manage / reconcile.
 */
return new class extends Migration
{
    private const NEW_PERMISSIONS = ['payments.view', 'payments.verify', 'payments.manage', 'payments.reconcile'];

    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('sender_bank', 20)->nullable()->after('payment_method');
            $table->string('sender_bank_name', 100)->nullable()->after('sender_bank'); // bila "Lainnya"
            $table->string('sender_account_number', 50)->nullable()->after('sender_bank_name');
            $table->string('sender_account_name', 150)->nullable()->after('sender_account_number');
            $table->date('transfer_date')->nullable()->after('sender_account_name');
            $table->timestamp('verified_at')->nullable()->after('created_by');
            $table->foreignId('verified_by')->nullable()->after('verified_at')->constrained('users')->nullOnDelete();
            $table->string('verification_note', 500)->nullable()->after('verified_by');
            $table->index(['payment_method', 'sender_bank', 'payment_date'], 'payments_bank_filter_idx');
            $table->index('verified_at');
        });

        Schema::table('collection_receipts', function (Blueprint $table) {
            $table->string('sender_bank', 20)->nullable()->after('payment_method');
            $table->string('sender_bank_name', 100)->nullable()->after('sender_bank');
            $table->string('sender_account_number', 50)->nullable()->after('sender_bank_name');
            $table->string('sender_account_name', 150)->nullable()->after('sender_account_number');
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (self::NEW_PERMISSIONS as $name) {
            $permission = Permission::findOrCreate($name, 'web');
            foreach ([Permissions::SUPERADMIN, Permissions::ADMIN, Permissions::OPERATOR] as $role) {
                if (in_array($name, Permissions::defaultsFor($role), true)) {
                    Role::where('name', $role)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
                }
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('collection_receipts', function (Blueprint $table) {
            $table->dropColumn(['sender_bank', 'sender_bank_name', 'sender_account_number', 'sender_account_name']);
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex('payments_bank_filter_idx');
            $table->dropIndex(['verified_at']);
            $table->dropConstrainedForeignId('verified_by');
            $table->dropColumn(['sender_bank', 'sender_bank_name', 'sender_account_number', 'sender_account_name', 'transfer_date', 'verified_at', 'verification_note']);
        });

        Permission::whereIn('name', self::NEW_PERMISSIONS)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
