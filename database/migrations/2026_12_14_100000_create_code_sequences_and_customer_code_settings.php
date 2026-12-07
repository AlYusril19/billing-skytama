<?php

use App\Services\Customer\CustomerCodeGenerator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Format kode pelanggan diatur admin (Konfigurasi → Kode Pelanggan) + penghitung nomor urut.
 * Nomor urut awal = id customer terbesar, sehingga format bawaan (CUS + 6 digit)
 * melanjutkan nomor seperti sebelumnya. Kode customer yang sudah ada tidak diubah.
 */
return new class extends Migration
{
    private const DESCRIPTIONS = [
        'customer_code_prefix' => ['string', 'Prefix kode pelanggan'],
        'customer_code_format' => ['string', 'Pola kode pelanggan'],
        'customer_code_digits' => ['integer', 'Jumlah digit nomor urut'],
        'customer_code_start' => ['integer', 'Nomor urut dimulai dari'],
        'customer_code_reset' => ['string', 'Nomor urut diulang'],
    ];

    public function up(): void
    {
        Schema::create('code_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50);
            $table->string('scope', 20)->default('');
            $table->unsignedBigInteger('last_value')->default(0);
            $table->timestamps();
            $table->unique(['name', 'scope']);
        });

        DB::table('code_sequences')->insert([
            'name' => CustomerCodeGenerator::SEQUENCE, 'scope' => '',
            'last_value' => (int) DB::table('customers')->max('id'),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (self::DESCRIPTIONS as $key => [$type, $description]) {
            if (! DB::table('configurations')->where('key', $key)->exists()) {
                DB::table('configurations')->insert([
                    'key' => $key, 'value' => CustomerCodeGenerator::DEFAULTS[$key], 'type' => $type,
                    'group' => 'customer', 'description' => $description,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('configurations')->whereIn('key', array_keys(self::DESCRIPTIONS))->delete();
        Schema::dropIfExists('code_sequences');
    }
};
