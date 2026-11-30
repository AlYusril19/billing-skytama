<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * NIK, nomor HP, dan link Google Maps wajib diisi untuk setiap customer.
 *
 * Data yang belum lengkap tidak diisi otomatis (tidak mengarang data pelanggan):
 * migrasi berhenti dengan pesan jelas sampai datanya dilengkapi.
 */
return new class extends Migration
{
    private const COLUMNS = ['nik', 'phone', 'google_maps_url'];

    public function up(): void
    {
        $incomplete = DB::table('customers')->where(function ($q) {
            foreach (self::COLUMNS as $column) {
                $q->orWhereNull($column)->orWhere($column, '');
            }
        })->pluck('customer_code');

        if ($incomplete->isNotEmpty()) {
            throw new RuntimeException(sprintf(
                '%d customer belum memiliki NIK / nomor HP / link Google Maps (mis. %s). Lengkapi dulu sebelum migrasi.',
                $incomplete->count(), $incomplete->take(10)->implode(', ')
            ));
        }

        Schema::table('customers', function (Blueprint $table) {
            $table->string('nik', 20)->nullable(false)->change();
            $table->string('phone')->nullable(false)->change();
            $table->text('google_maps_url')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('nik', 20)->nullable()->change();
            $table->string('phone')->nullable()->change();
            $table->text('google_maps_url')->nullable()->change();
        });
    }
};
