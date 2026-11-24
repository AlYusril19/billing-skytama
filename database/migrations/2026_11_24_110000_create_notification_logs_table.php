<?php

use App\Services\Notification\NotificationSettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8 — Notifikasi WhatsApp / Telegram.
 *
 * Setiap pesan dicatat dulu di notification_logs (status pending), lalu
 * dikirim oleh scheduler `notifications:dispatch`. dedupe_key unik mencegah
 * pesan otomatis yang sama terkirim dua kali.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();

            $table->string('channel', 20);              // whatsapp | telegram
            $table->string('type', 50);                 // invoice_issued, due_reminder, ...
            $table->string('recipient', 100);           // nomor WA (62xxx) / chat id Telegram
            $table->string('recipient_name')->nullable();
            $table->text('message');

            $table->string('status', 20)->default('pending'); // pending | sending | sent | failed
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->string('driver', 30)->nullable();
            $table->string('provider_message_id')->nullable();
            $table->timestamp('sent_at')->nullable();

            $table->string('dedupe_key', 150)->nullable()->unique();

            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('billing_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['channel', 'type']);
        });

        // Konfigurasi notifikasi (default nonaktif). Nilai yang sudah ada tidak ditimpa.
        $now = now();

        DB::table('configurations')->insertOrIgnore(array_map(fn (array $c) => $c + [
            'group' => 'notification',
            'created_at' => $now,
            'updated_at' => $now,
        ], NotificationSettings::defaults()));
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_logs');

        DB::table('configurations')->where('group', 'notification')->delete();
    }
};
