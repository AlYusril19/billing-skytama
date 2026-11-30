<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Offline-first penagihan kolektif (PWA petugas).
 *
 * - Kunjungan dari perangkat membawa client_uuid (idempotency: kirim ulang tidak
 *   menggandakan), waktu pencatatan perangkat, dan waktu diterima server.
 * - collection_sync_items: log setiap transaksi yang dikirim perangkat, termasuk
 *   yang masuk daftar konflik (tidak pernah menimpa data; diperiksa admin/finance).
 * - collection_sync_states: status sinkronisasi terakhir per petugas.
 *
 * Tabel Billing & Payment tidak diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collection_visits', function (Blueprint $table) {
            $table->uuid('client_uuid')->nullable()->unique()->after('receipt_number');
            $table->dateTime('device_recorded_at')->nullable()->after('client_uuid');
            $table->dateTime('server_received_at')->nullable()->after('device_recorded_at');
            $table->string('channel', 10)->default('web')->after('server_received_at'); // web | offline
        });

        Schema::table('collection_receipts', function (Blueprint $table) {
            $table->dateTime('device_recorded_at')->nullable()->after('received_at');
        });

        Schema::create('collection_sync_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('client_uuid')->unique();
            $table->foreignId('user_id')->constrained('users');
            $table->unsignedBigInteger('assignment_id')->nullable(); // bisa merujuk penugasan yang sudah ditutup
            $table->string('outcome', 20); // paid | not_paid
            $table->decimal('amount', 15, 2)->nullable();
            $table->json('payload');
            $table->string('proof_path')->nullable(); // hanya untuk item konflik (yang diterima → di setoran)
            $table->dateTime('device_recorded_at');
            $table->dateTime('received_at');
            $table->string('status', 20); // accepted | conflict
            $table->string('conflict_code', 40)->nullable();
            $table->string('message', 500)->nullable();
            $table->foreignId('visit_id')->nullable()->constrained('collection_visits')->nullOnDelete();
            $table->string('app_version', 30)->nullable();
            $table->string('resolution', 20)->nullable(); // handled | dismissed
            $table->string('resolution_note', 500)->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'resolved_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('collection_sync_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->dateTime('last_snapshot_at')->nullable();
            $table->dateTime('last_sync_at')->nullable();      // item terakhir diterima server
            $table->dateTime('last_success_at')->nullable();   // sync penuh terakhir tanpa sisa (laporan perangkat)
            $table->dateTime('last_heartbeat_at')->nullable();
            $table->unsignedInteger('pending_count')->default(0);  // laporan perangkat
            $table->unsignedInteger('failed_count')->default(0);   // laporan perangkat
            $table->string('app_version', 30)->nullable();
            $table->string('user_agent', 250)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_sync_states');
        Schema::dropIfExists('collection_sync_items');
        Schema::table('collection_receipts', function (Blueprint $table) {
            $table->dropColumn('device_recorded_at');
        });
        Schema::table('collection_visits', function (Blueprint $table) {
            $table->dropUnique(['client_uuid']);
            $table->dropColumn(['client_uuid', 'device_recorded_at', 'server_received_at', 'channel']);
        });
    }
};
