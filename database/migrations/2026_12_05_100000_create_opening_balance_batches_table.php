<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Migrasi saldo awal (cut-over dari pembukuan lama): satu baris per batch impor.
 * Tagihan saldo awal disimpan di `billings` (billing_type = opening), saldo di muka
 * di `customer_deposits` (source = opening); ID-nya dicatat di kolom `items` agar
 * batch dapat dibatalkan. Lihat docs/modules/OPENING-BALANCE.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opening_balance_batches', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->date('cutover_date');
            $table->string('status', 20)->default('posted'); // posted | reverted
            $table->string('file_name', 191)->nullable();
            $table->string('file_hash', 64)->nullable()->index();
            $table->unsignedInteger('rows_total')->default(0);
            $table->unsignedInteger('billing_count')->default(0);
            $table->decimal('billing_amount', 15, 2)->default(0);
            $table->unsignedInteger('deposit_count')->default(0);
            $table->decimal('deposit_amount', 15, 2)->default(0);
            $table->decimal('control_receivable', 15, 2)->default(0);
            $table->decimal('control_deposit', 15, 2)->default(0);
            $table->json('items')->nullable(); // billing_ids, deposit_ids, period_ids (periode yang dibuat batch)
            $table->text('notes')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('reverted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reverted_at')->nullable();
            $table->string('revert_reason', 500)->nullable();
            $table->timestamps();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permission = Permission::findOrCreate('billing.opening-balance', 'web');
        Role::where('name', Permissions::ADMIN)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('opening_balance_batches');
        Permission::where('name', 'billing.opening-balance')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
