<?php

use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Isi permission & role bawaan (superadmin, admin, operator) agar
 * `php artisan migrate` saja sudah cukup saat deploy.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new RolePermissionSeeder)->run();
    }

    public function down(): void
    {
        // Tabel permission dihapus oleh migration create_permission_tables.
    }
};
