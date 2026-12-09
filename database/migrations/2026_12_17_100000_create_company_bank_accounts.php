<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Rekening tujuan transfer (rekening milik perusahaan yang menerima dana).
 *
 * - company_bank_accounts: master rekening dikelola admin (bank-accounts.manage).
 *   Tabel sendiri (bukan grup Konfigurasi) agar bisa dirujuk FK dari pembayaran,
 *   punya id stabil untuk pencocokan mutasi bank, dan bisa dinonaktifkan tanpa
 *   memutus riwayat. Bank & nomor rekening terkunci setelah dipakai.
 * - payments / customer_deposits / collection_receipts.destination_account_id:
 *   nullable — pembayaran lama tetap valid tanpa rekening tujuan. Tidak mengubah
 *   nominal tagihan.
 */
return new class extends Migration
{
    private const NEW_PERMISSIONS = ['bank-accounts.manage'];

    public function up(): void
    {
        Schema::create('company_bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('bank_code', 20);                 // kode App\Support\Banks (OTHER = lainnya)
            $table->string('bank_name', 100)->nullable();     // nama bank bila OTHER
            $table->string('account_number', 50);
            $table->string('account_name', 150);              // atas nama
            $table->string('label', 100)->nullable();         // mis. "Rekening operasional"
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['bank_code', 'account_number'], 'company_bank_accounts_bank_number_unique');
            $table->index(['is_active', 'sort_order']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('destination_account_id')->nullable()->after('transfer_date')
                ->constrained('company_bank_accounts')->restrictOnDelete();
            $table->index(['destination_account_id', 'payment_date'], 'payments_destination_date_idx');
        });

        Schema::table('customer_deposits', function (Blueprint $table) {
            $table->foreignId('destination_account_id')->nullable()->after('reference_number')
                ->constrained('company_bank_accounts')->restrictOnDelete();
        });

        Schema::table('collection_receipts', function (Blueprint $table) {
            $table->foreignId('destination_account_id')->nullable()->after('sender_account_name')
                ->constrained('company_bank_accounts')->restrictOnDelete();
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
        Schema::table('collection_receipts', fn (Blueprint $table) => $table->dropConstrainedForeignId('destination_account_id'));
        Schema::table('customer_deposits', fn (Blueprint $table) => $table->dropConstrainedForeignId('destination_account_id'));
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['destination_account_id']);
            $table->dropIndex('payments_destination_date_idx');
            $table->dropColumn('destination_account_id');
        });
        Schema::dropIfExists('company_bank_accounts');

        Permission::whereIn('name', self::NEW_PERMISSIONS)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
