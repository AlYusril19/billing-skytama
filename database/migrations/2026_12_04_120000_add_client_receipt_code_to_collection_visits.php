<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * APK petugas kolektif mencetak kwitansi saat offline dengan nomor dari HP
 * (mis. KS12-261129-7QX4). Nomor itu ikut tersimpan agar kwitansi fisik di tangan
 * pelanggan bisa dicocokkan dengan kunjungan/setoran di server. Nomor resmi tetap
 * receipt_number (KW-...).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collection_visits', function (Blueprint $table) {
            $table->string('client_receipt_code', 40)->nullable()->unique()->after('receipt_number');
        });
    }

    public function down(): void
    {
        Schema::table('collection_visits', function (Blueprint $table) {
            $table->dropUnique(['client_receipt_code']);
            $table->dropColumn('client_receipt_code');
        });
    }
};
