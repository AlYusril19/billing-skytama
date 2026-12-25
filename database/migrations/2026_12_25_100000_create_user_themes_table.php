<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tema tampilan per pengguna (App\Services\Appearance\ThemeService). Tabel baru, tidak menyentuh tabel lain. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_themes', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->json('settings');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_themes');
    }
};
