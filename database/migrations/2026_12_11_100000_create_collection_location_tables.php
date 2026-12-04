<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Geotag & lokasi petugas kolektif (APK).
 *
 * - collection_visits: koordinat saat kunjungan/setoran dicatat di HP (bukti hadir; disimpan
 *   bersama transaksinya).
 * - collection_duty_sessions: sesi "bertugas" yang dimulai/diakhiri petugas sendiri. Lokasi
 *   berkala HANYA dicatat di dalam sesi ini (transparan, sesuai UU PDP: tujuan & batas jelas).
 * - collection_locations: titik lokasi berkala (tiap ±10 menit) selama bertugas. Dihapus
 *   otomatis setelah COLLECTION_LOCATION_RETENTION_DAYS (bawaan 90 hari).
 * - Izin baru `collection.location` (bawaan: admin; superadmin otomatis) untuk melihat Peta Petugas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collection_visits', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable()->after('channel');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->unsignedInteger('location_accuracy')->nullable()->after('longitude'); // meter
            $table->dateTime('location_at')->nullable()->after('location_accuracy');
        });

        Schema::create('collection_duty_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('client_uuid')->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->dateTime('started_at');           // waktu HP
            $table->dateTime('ended_at')->nullable(); // waktu HP
            $table->string('end_reason', 20)->nullable(); // manual | logout | auto
            $table->timestamps();
            $table->index(['user_id', 'started_at']);
        });

        Schema::create('collection_locations', function (Blueprint $table) {
            $table->id();
            $table->uuid('client_uuid')->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('duty_session_id')->nullable()->constrained('collection_duty_sessions')->cascadeOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedInteger('accuracy')->nullable(); // meter
            $table->dateTime('recorded_at'); // waktu HP
            $table->dateTime('received_at');
            $table->index(['user_id', 'recorded_at']);
            $table->index('recorded_at');
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permission = Permission::findOrCreate('collection.location', 'web');
        Role::where('name', Permissions::ADMIN)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_locations');
        Schema::dropIfExists('collection_duty_sessions');
        Schema::table('collection_visits', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude', 'location_accuracy', 'location_at']);
        });
        Permission::where('name', 'collection.location')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
