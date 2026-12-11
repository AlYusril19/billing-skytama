<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Konfirmasi pembayaran manual dari portal mitra: mitra mengirim bukti transfer
 * (bank asal, rekening tujuan, nominal, tanggal). Admin pemegang payments.create
 * menyetujui → dicatat sebagai pembayaran transfer biasa (payment_id), atau menolak.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mitra_payment_confirmations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_id')->constrained('billings')->cascadeOnDelete();
            $table->foreignId('customer_service_id')->constrained('customer_services')->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->date('transfer_date');
            $table->string('sender_bank', 20);
            $table->string('sender_bank_name', 100)->nullable();
            $table->string('sender_account_number', 50)->nullable();
            $table->string('sender_account_name', 100)->nullable();
            $table->foreignId('destination_account_id')->nullable()->constrained('company_bank_accounts')->nullOnDelete();
            $table->string('reference_number', 100)->nullable();
            $table->text('notes')->nullable();
            $table->string('proof_path');
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->timestamps();

            $table->index(['billing_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mitra_payment_confirmations');
    }
};
