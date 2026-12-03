<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gambar di chat privat: satu gambar per pesan (sudah dikompres ≤ 250 KB, disimpan di disk
 * privat `local`, hanya bisa diunduh dua peserta). Isi teks jadi opsional (gambar tanpa keterangan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->text('body')->nullable()->change();
            $table->string('image_path')->nullable()->after('body');
            $table->unsignedInteger('image_size')->nullable()->after('image_path'); // byte, ≤ 250 KB
            $table->unsignedSmallInteger('image_width')->nullable()->after('image_size');
            $table->unsignedSmallInteger('image_height')->nullable()->after('image_width');
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropColumn(['image_path', 'image_size', 'image_width', 'image_height']);
        });
    }
};
