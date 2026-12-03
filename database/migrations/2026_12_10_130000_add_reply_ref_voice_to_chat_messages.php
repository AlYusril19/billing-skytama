<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chat privat untuk pembahasan kerja yang terarah:
 * - reply_to_id: membalas pesan tertentu (kutipan tampil di atas balasan).
 * - ref_type + ref_id: pesan menautkan data yang sedang dievaluasi (tagihan, pembayaran,
 *   setoran, penugasan, kunjungan — kunci yang sama dengan CommentSubjects::TYPES).
 * - voice_*: pesan suara (Opus/AAC bitrate rendah dari browser, terenkripsi di disk privat).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->foreignId('reply_to_id')->nullable()->after('sender_id')->constrained('chat_messages')->nullOnDelete();
            $table->string('ref_type', 20)->nullable()->after('reply_to_id');
            $table->unsignedBigInteger('ref_id')->nullable()->after('ref_type');
            $table->string('voice_path')->nullable()->after('image_height');
            $table->string('voice_mime', 20)->nullable()->after('voice_path');
            $table->unsignedInteger('voice_size')->nullable()->after('voice_mime');      // byte
            $table->unsignedSmallInteger('voice_duration')->nullable()->after('voice_size'); // detik

            $table->index(['ref_type', 'ref_id']);
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropIndex(['ref_type', 'ref_id']);
            $table->dropConstrainedForeignId('reply_to_id');
            $table->dropColumn(['ref_type', 'ref_id', 'voice_path', 'voice_mime', 'voice_size', 'voice_duration']);
        });
    }
};
