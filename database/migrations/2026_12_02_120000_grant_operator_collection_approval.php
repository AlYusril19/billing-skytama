<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Setoran petugas kolektif boleh disahkan admin ATAU operator (keputusan user 2026-11-28).
 * Hanya menambah izin ke role operator bawaan; pengaturan role lain tidak diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permission = Permission::findOrCreate('collection.approve-payment', 'web');
        Role::where('name', Permissions::OPERATOR)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Role::where('name', Permissions::OPERATOR)->where('guard_name', 'web')->first()?->revokePermissionTo('collection.approve-payment');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
