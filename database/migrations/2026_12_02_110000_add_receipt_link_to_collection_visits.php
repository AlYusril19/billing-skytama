<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Laporan penagihan satu langkah: setoran dikaitkan ke kunjungan, dan kunjungan
 * yang menerima uang punya nomor kwitansi (dicetak petugas untuk pelanggan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collection_visits', function (Blueprint $table) {
            $table->string('receipt_number', 40)->nullable()->unique()->after('promised_date');
        });

        Schema::table('collection_receipts', function (Blueprint $table) {
            $table->foreignId('visit_id')->nullable()->after('assignment_id')->constrained('collection_visits')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('collection_receipts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('visit_id');
        });
        Schema::table('collection_visits', function (Blueprint $table) {
            $table->dropUnique(['receipt_number']);
            $table->dropColumn('receipt_number');
        });
    }
};
