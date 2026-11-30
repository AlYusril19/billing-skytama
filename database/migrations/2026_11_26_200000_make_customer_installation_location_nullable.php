<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Keterangan Lokasi Pemasangan" opsional di form, tapi kolomnya NOT NULL
 * (default 'Rumah'). Input kosong dikirim sebagai NULL sehingga simpan
 * customer gagal. Data lama tidak diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('installation_location')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        DB::table('customers')->whereNull('installation_location')->update(['installation_location' => 'Rumah']);

        Schema::table('customers', function (Blueprint $table) {
            $table->string('installation_location')->default('Rumah')->change();
        });
    }
};
