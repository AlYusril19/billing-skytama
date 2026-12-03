<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * APK mode kasir: kunci idempotency per transaksi. Bila sinyal putus setelah server
 * menyimpan pembayaran lalu kasir menekan "Bayar" lagi, kiriman ulang dengan UUID yang
 * sama mengembalikan kwitansi yang sama — pelanggan tidak tercatat bayar dua kali.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cashier_receipts', function (Blueprint $table) {
            $table->uuid('client_uuid')->nullable()->unique()->after('receipt_number');
        });
    }

    public function down(): void
    {
        Schema::table('cashier_receipts', function (Blueprint $table) {
            $table->dropUnique(['client_uuid']);
            $table->dropColumn('client_uuid');
        });
    }
};
