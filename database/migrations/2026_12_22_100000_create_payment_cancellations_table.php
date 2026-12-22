<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Pembatalan pembayaran yang salah input (permintaan owner 2026-12-22): hanya pembayaran input manual,
 * diajukan admin (payments.manage), dijalankan setelah disetujui superadmin / owner (payments.cancel-approve).
 * Saat disetujui baris payments dihapus dan salinannya disimpan di sini (payment_snapshot), sehingga semua total,
 * laporan, dan status tagihan otomatis benar tanpa filter "batal" di setiap query.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_cancellations', function (Blueprint $table) {
            $table->id();
            // Bukan foreign key: baris payments dihapus saat disetujui, id aslinya tetap dicatat.
            $table->unsignedBigInteger('payment_id')->index();
            $table->foreignId('billing_id')->nullable()->constrained('billings')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('invoice_number', 50)->nullable();
            $table->decimal('amount', 12, 2);
            $table->date('payment_date');
            $table->string('payment_method', 50)->nullable();
            $table->json('payment_snapshot');                   // isi lengkap baris payments saat diajukan / disetujui
            $table->string('reason', 500);
            $table->string('status', 20)->default('pending');   // pending | approved | rejected
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        // Hanya superadmin (semua izin) atau role yang diberi khusus (owner); tidak diberikan ke admin.
        Permission::findOrCreate('payments.cancel-approve', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_cancellations');
        Permission::query()->where('name', 'payments.cancel-approve')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
