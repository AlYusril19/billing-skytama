<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * No. HP customer boleh kosong dan boleh sama dengan customer lain
 * (mis. satu keluarga / satu pengelola memakai satu nomor WhatsApp).
 * Membatalkan aturan wajib (2026_11_28) dan unik (2026_11_30) untuk kolom phone.
 * Nilai "DUMMY-<id>" dari pembersihan data ganda sebelumnya tidak diubah otomatis.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique(['phone']);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->string('phone')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Tidak dikembalikan otomatis: data sekarang bisa berisi No. HP kosong / ganda.
        // Bersihkan datanya dulu bila aturan wajib & unik ingin dipasang lagi.
    }
};
