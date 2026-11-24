<?php

namespace Database\Seeders;

use App\Support\Permissions;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission & role bawaan (Phase 10). Aman dijalankan berulang:
 * - permission baru ditambahkan, yang sudah ada tidak diubah;
 * - role bawaan hanya diberi permission default saat PERTAMA dibuat,
 *   sehingga pengaturan dari UI tidak tertimpa;
 * - superadmin selalu memegang semua permission.
 */
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Permissions::all() as $name) {
            Permission::findOrCreate($name, 'web');
        }

        foreach (Permissions::SYSTEM_ROLES as $name) {
            $role = Role::where('name', $name)->where('guard_name', 'web')->first();

            if (! $role) {
                $role = Role::create(['name' => $name, 'guard_name' => 'web']);
                $role->syncPermissions(Permissions::defaultsFor($name));
            }

            if ($name === Permissions::SUPERADMIN) {
                $role->syncPermissions(Permissions::all());
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
