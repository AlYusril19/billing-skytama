<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Jatuh tempo terpisah dari tanggal tagihan: jatuh tempo = tanggal tagihan + due_after_days hari.
 * Bawaan 0 (sama seperti sebelumnya: jatuh tempo = tanggal tagihan). Nominal tagihan tidak terpengaruh.
 */
return new class extends Migration
{
    public function up(): void
    {
        // insertOrIgnore: nilai yang sudah diatur admin tidak ditimpa
        DB::table('configurations')->insertOrIgnore([
            'key' => 'due_after_days',
            'value' => '0',
            'type' => 'integer',
            'group' => 'billing',
            'description' => 'Jatuh tempo (hari setelah tanggal tagihan)',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('configurations')->where('key', 'due_after_days')->delete();
    }
};
