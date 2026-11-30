<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aturan bayar layanan (keduanya jatuh tempo di tanggal tagih yang sama):
 * - prepaid  (bayar di awal, default): tagihan tgl 5 Nov = pemakaian 5 Nov – 4 Des.
 * - postpaid (bayar di akhir, aturan lama): tagihan tgl 5 Des = pemakaian 5 Nov – 4 Des.
 *
 * service_refunds: antrian refund saat layanan diputus (sisa hari yang sudah dibayar
 * + sisa saldo), dibayar admin → tercatat sebagai refund deposit (kas keluar).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_services', function (Blueprint $table) {
            $table->string('billing_term', 10)->default('prepaid')->after('billing_day');
        });

        Schema::table('billings', function (Blueprint $table) {
            $table->string('billing_term', 10)->default('prepaid')->after('billing_type');
        });

        Schema::create('service_refunds', function (Blueprint $table) {
            $table->id();
            $table->string('refund_number', 30)->unique();
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('customer_service_id')->nullable()->constrained('customer_services')->nullOnDelete();
            $table->decimal('amount', 15, 2);
            $table->string('reason');
            $table->string('status', 20)->default('pending'); // pending | paid | cancelled
            $table->json('details')->nullable();
            $table->date('paid_date')->nullable();
            $table->string('payment_method', 30)->nullable();
            $table->string('reference_number', 100)->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['customer_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_refunds');

        Schema::table('billings', function (Blueprint $table) {
            $table->dropColumn('billing_term');
        });

        Schema::table('customer_services', function (Blueprint $table) {
            $table->dropColumn('billing_term');
        });
    }
};
