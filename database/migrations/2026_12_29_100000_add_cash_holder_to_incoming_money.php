<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Terima tunai (rancangan 2026-12-29): uang tunai menjadi tanggungan penerimanya sampai dicentang admin.
 * Data lama tidak diisi: cash_holder_id kosong = tidak perlu dicentang.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['payments', 'customer_deposits'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                // Akun yang memegang uangnya. Belum diterima = kolom ini terisi & verified_at kosong.
                $table->foreignId('cash_holder_id')->nullable()->constrained('users')->restrictOnDelete();
                // Tanggal uang diterima kas finance (WIB), diisi saat dicentang.
                $table->date('cash_received_date')->nullable();
            });
        }
        Schema::table('customer_deposits', function (Blueprint $table) {
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('verification_note', 500)->nullable();
        });

        // Semua tunai masuk ke satu kas finance; pemindahan ke brankas owner dicatat di web finance.
        DB::table('cash_accounts')->where('name', 'Kas Brankas')->where('is_default', false)->update(['is_active' => false, 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('cash_accounts')->where('name', 'Kas Brankas')->update(['is_active' => true, 'updated_at' => now()]);
        Schema::table('customer_deposits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verified_by');
            $table->dropColumn(['verified_at', 'verification_note']);
        });
        foreach (['payments', 'customer_deposits'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('cash_holder_id');
                $table->dropColumn('cash_received_date');
            });
        }
    }
};
