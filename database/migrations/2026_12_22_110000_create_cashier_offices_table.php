<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kantor kasir (geofence loket tunai).
 *
 * Kasir (APK mode kasir & loket web) hanya bisa menyimpan pembayaran bila berada dalam radius
 * salah satu kantor aktif. Selama belum ada kantor aktif, kunci lokasi tidak berlaku.
 * Superadmin dikecualikan. Lokasi tiap transaksi dicatat di log audit (tabel kwitansi tidak diubah).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cashier_offices', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedInteger('radius_m'); // meter
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cashier_offices');
    }
};
