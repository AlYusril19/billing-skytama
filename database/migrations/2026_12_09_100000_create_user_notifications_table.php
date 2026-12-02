<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notification Center (notifikasi in-app untuk user Billing).
 *
 * Bukan tabel `notifications` bawaan Laravel: filter server-side (kategori, modul, pelaku,
 * status approval, prioritas, no. referensi) butuh kolom nyata ber-index, bukan JSON `data`.
 * Arsip = `archived_at` (tidak ada hapus); data approval & audit tetap di tabel sumbernya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('category', 20);          // approval | comment | mention | activity | system
            $table->string('type', 60);              // mis. collection_receipt.requested
            $table->string('module', 30);            // collection | network | payments | compensations | portal
            $table->string('priority', 10)->default('normal'); // low | normal | high
            $table->string('title', 160);
            $table->text('body')->nullable();
            $table->string('reference', 80)->nullable(); // no. invoice / kwitansi / KMP… untuk pencarian
            $table->string('url', 500)->nullable();      // path internal objek sumber
            $table->nullableMorphs('subject');
            $table->string('approval_status', 20)->nullable(); // pending | approved | rejected | cancelled | resolved
            $table->string('action_permission', 60)->nullable(); // permission untuk menindak approval
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name', 120)->nullable();
            $table->string('dedupe_key', 150)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'dedupe_key']);
            $table->index(['user_id', 'archived_at', 'read_at']);
            $table->index(['user_id', 'category', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index('reference');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_notifications');
    }
};
