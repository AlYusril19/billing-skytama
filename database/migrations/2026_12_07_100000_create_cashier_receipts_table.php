<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Kasir loket (pembayaran tunai di kantor).
 *
 * Satu transaksi loket = satu kwitansi (KWK-yymmdd-nnnn) yang bisa melunasi beberapa
 * tagihan sekaligus. Setiap tagihan tetap punya baris `payments` sendiri (metode
 * tunai) yang menunjuk ke kwitansi ini; kwitansi menyimpan uang diterima & kembalian.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['cashier.operate', 'cashier.report'];

    public function up(): void
    {
        Schema::create('cashier_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_number', 30)->unique();
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('cashier_user_id')->constrained('users');
            $table->dateTime('received_at');
            $table->decimal('total_paid', 15, 2)->default(0);      // masuk ke tagihan
            $table->decimal('deposit_amount', 15, 2)->default(0);  // dititipkan sebagai deposit
            $table->decimal('cash_received', 15, 2);               // uang diserahkan pelanggan
            $table->decimal('change_amount', 15, 2)->default(0);   // kembalian
            $table->foreignId('customer_deposit_id')->nullable()->constrained('customer_deposits')->nullOnDelete();
            $table->json('items');                                 // snapshot rincian untuk cetak
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['cashier_user_id', 'received_at']);
            $table->index('received_at');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('cashier_receipt_id')->nullable()->after('billing_id')
                ->constrained('cashier_receipts')->nullOnDelete();
        });

        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }
        foreach ([Permissions::ADMIN, Permissions::OPERATOR] as $roleName) {
            Role::where('name', $roleName)->where('guard_name', 'web')->first()
                ?->givePermissionTo(array_values(array_intersect(self::PERMISSIONS, Permissions::defaultsFor($roleName))));
        }
        Role::findOrCreate(Permissions::CASHIER, 'web')->givePermissionTo(Permissions::defaultsFor(Permissions::CASHIER));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cashier_receipt_id');
        });
        Schema::dropIfExists('cashier_receipts');

        Role::where('name', Permissions::CASHIER)->where('guard_name', 'web')->delete();
        Permission::whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
