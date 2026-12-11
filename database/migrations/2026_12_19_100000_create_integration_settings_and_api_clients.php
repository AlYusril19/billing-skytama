<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengaturan koneksi ke sistem lain dari web (menimpa .env) dan klien API per
 * project (API key sendiri per web/aplikasi yang mengambil data Billing).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Satu baris per field koneksi yang diisi dari web. Tidak ada baris = pakai .env.
        Schema::create('integration_settings', function (Blueprint $table) {
            $table->id();
            $table->string('service', 40);           // gudang | whatsapp | telegram | duitku
            $table->string('key', 60);               // nama field (mis. url, api_key)
            $table->text('value')->nullable();       // rahasia: terenkripsi APP_KEY (Crypt)
            $table->boolean('is_secret')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['service', 'key']);
        });

        Schema::create('api_clients', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();    // kode project, mis. web-teknisi
            $table->string('name', 100);
            $table->string('description', 255)->nullable();
            $table->string('key_prefix', 16);        // awal key untuk dikenali (bukan rahasia)
            $table->char('key_hash', 64)->unique();  // sha256 API key; key utuh tidak disimpan
            $table->json('permissions');             // permission yang diizinkan
            $table->json('allowed_ips')->nullable(); // kosong = semua IP
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_used_ip', 45)->nullable();
            $table->timestamp('key_rotated_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_clients');
        Schema::dropIfExists('integration_settings');
    }
};
