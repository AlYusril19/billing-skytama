<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Pembayaran online lewat payment gateway (Duitku).
 *
 * Satu baris = satu invoice di gateway (merchant_order_id unik). Pembayaran
 * yang berhasil dicatat ke tabel payments lewat PaymentService (payment_id).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('online_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_id')->constrained('billings')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('gateway', 20)->default('duitku');
            $table->string('merchant_order_id', 50)->unique();
            $table->string('reference', 100)->nullable()->index();
            $table->decimal('amount', 15, 2);
            $table->text('payment_url')->nullable();
            $table->string('status', 20)->default('pending'); // pending | paid | failed | expired
            $table->string('payment_code', 20)->nullable();   // metode bayar dari gateway (BC, SP, OV, ...)
            $table->decimal('fee', 15, 2)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->boolean('needs_review')->default(false);
            $table->string('review_note')->nullable();
            $table->json('callback_payload')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['billing_id', 'status']);
            $table->index(['status', 'expires_at']);
        });

        // Permission baru untuk role yang sudah ada (seeder hanya mengisi role baru).
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permission = Permission::findOrCreate('payments.online', 'web');

        foreach ([Permissions::SUPERADMIN, Permissions::ADMIN, Permissions::OPERATOR] as $name) {
            Role::where('name', $name)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('online_payments');
        Permission::where('name', 'payments.online')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
