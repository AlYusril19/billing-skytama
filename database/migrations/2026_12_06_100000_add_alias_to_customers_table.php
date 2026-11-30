<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nama alias pelanggan: nama yang dikenal di lapangan sejak sebelum ada sistem
 * (mis. "Ica", "B. Lin sekolahan", "Ferdi / P. Sulis"). Kolom `name` tetap nama
 * sesuai KTP. Alias ikut dicari dan ditonjolkan di daftar penagihan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('alias', 150)->nullable()->after('name');
            $table->index('alias');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex(['alias']);
            $table->dropColumn('alias');
        });
    }
};
