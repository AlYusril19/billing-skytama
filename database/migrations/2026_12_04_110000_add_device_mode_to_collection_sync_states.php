<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mode perangkat PWA petugas (laporan heartbeat): aplikasi terpasang vs tab browser, dan apakah
 * penyimpanan browser permanen. Tab Penyamaran / penyimpanan sementara terlihat oleh admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collection_sync_states', function (Blueprint $table) {
            $table->string('display_mode', 20)->nullable()->after('failed_count'); // standalone | browser
            $table->boolean('storage_persisted')->nullable()->after('display_mode');
        });
    }

    public function down(): void
    {
        Schema::table('collection_sync_states', function (Blueprint $table) {
            $table->dropColumn(['display_mode', 'storage_persisted']);
        });
    }
};
