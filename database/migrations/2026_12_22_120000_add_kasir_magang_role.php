<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Role "kasir-magang": hak sama dengan kasir, tetapi hanya lewat APK di area kantor.
 * Pembatasannya melekat pada role (User::isMobileOnly), bukan pada permission.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (Permissions::defaultsFor(Permissions::CASHIER_INTERN) as $name) {
            Permission::findOrCreate($name, 'web');
        }
        Role::findOrCreate(Permissions::CASHIER_INTERN, 'web')->givePermissionTo(Permissions::defaultsFor(Permissions::CASHIER_INTERN));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Role::where('name', Permissions::CASHIER_INTERN)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
