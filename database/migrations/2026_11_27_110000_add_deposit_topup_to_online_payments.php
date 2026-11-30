<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Isi deposit lewat Duitku: transaksi online boleh tanpa tagihan.
 * purpose = billing (perilaku lama) | deposit (top-up saldo pelanggan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_payments', function (Blueprint $table) {
            $table->unsignedBigInteger('billing_id')->nullable()->change();
            $table->string('purpose', 20)->default('billing')->after('gateway');
            // Top-up khusus layanan ini (null = saldo umum customer).
            $table->foreignId('customer_service_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
            $table->index(['customer_id', 'purpose']);
        });
    }

    public function down(): void
    {
        DB::table('online_payments')->whereNull('billing_id')->delete();

        Schema::table('online_payments', function (Blueprint $table) {
            $table->dropIndex(['customer_id', 'purpose']);
            $table->dropConstrainedForeignId('customer_service_id');
            $table->dropColumn('purpose');
            $table->unsignedBigInteger('billing_id')->nullable(false)->change();
        });
    }
};
