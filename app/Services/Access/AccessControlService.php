<?php

namespace App\Services\Access;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Permissions;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Kelola role, permission, dan penetapan role ke user (Phase 10).
 *
 * Aturan:
 * - superadmin: tidak dapat diubah / dihapus, hanya superadmin yang boleh
 *   memberi atau mencabut role superadmin.
 * - admin & operator (role bawaan): permission boleh diubah, nama tidak,
 *   dan tidak dapat dihapus.
 * - role yang masih dipakai user tidak dapat dihapus.
 * - user tidak dapat mengubah role-nya sendiri (mencegah naik hak / terkunci).
 */
class AccessControlService
{
    public function __construct(
        private AuditLogger $audit
    ) {}

    /** @param  list<string>  $permissions */
    public function createRole(string $name, array $permissions): Role
    {
        $name = $this->normalizeName($name);

        return DB::transaction(function () use ($name, $permissions) {
            $role = Role::create(['name' => $name, 'guard_name' => 'web']);
            $role->syncPermissions($this->validPermissions($permissions));

            $this->audit->record('role.created', 'access', $role, null, [
                'name' => $role->name,
                'permissions' => $role->permissions->pluck('name')->sort()->values()->all(),
            ], $role->name);

            return $role;
        });
    }

    /** @param  list<string>  $permissions */
    public function updateRole(Role $role, ?string $name, array $permissions): Role
    {
        if ($role->name === Permissions::SUPERADMIN) {
            throw new DomainException('Role superadmin selalu memiliki semua akses dan tidak dapat diubah.');
        }

        $name = $name === null ? $role->name : $this->normalizeName($name);

        if ($this->isSystemRole($role) && $name !== $role->name) {
            throw new DomainException('Nama role bawaan tidak dapat diganti.');
        }

        return DB::transaction(function () use ($role, $name, $permissions) {
            $old = [
                'name' => $role->name,
                'permissions' => $role->permissions->pluck('name')->sort()->values()->all(),
            ];

            $role->update(['name' => $name]);
            $role->syncPermissions($this->validPermissions($permissions));
            $role->load('permissions');

            $new = [
                'name' => $role->name,
                'permissions' => $role->permissions->pluck('name')->sort()->values()->all(),
            ];

            if ($old !== $new) {
                $this->audit->record('role.updated', 'access', $role, $old, $new, $role->name, [
                    'added' => array_values(array_diff($new['permissions'], $old['permissions'])),
                    'removed' => array_values(array_diff($old['permissions'], $new['permissions'])),
                ]);
            }

            return $role;
        });
    }

    public function deleteRole(Role $role): void
    {
        if ($this->isSystemRole($role)) {
            throw new DomainException('Role bawaan tidak dapat dihapus.');
        }

        $usersCount = $role->users()->count();

        if ($usersCount > 0) {
            throw new DomainException("Role masih dipakai {$usersCount} user. Lepaskan role dari user tersebut terlebih dahulu.");
        }

        DB::transaction(function () use ($role) {
            $this->audit->record('role.deleted', 'access', $role, [
                'name' => $role->name,
                'permissions' => $role->permissions->pluck('name')->sort()->values()->all(),
            ], null, $role->name);

            $role->delete();
        });
    }

    /**
     * @param  list<string>  $roleNames
     */
    public function updateUserRoles(User $user, array $roleNames, User $actor): User
    {
        if ($user->is($actor)) {
            throw new DomainException('Anda tidak dapat mengubah role akun sendiri.');
        }

        $roleNames = array_values(array_unique($roleNames));
        $old = $user->getRoleNames()->sort()->values()->all();

        if ($user->isMitraAccount() && $roleNames !== []) {
            throw new DomainException('Akun '.$user->name.' adalah mitra di Gudang, bukan staf: tidak diberi role Billing. Tautkan akun ini ke mitra di menu Mitra Reseller.');
        }

        // Akun nonaktif hanya boleh dicabut role-nya, tidak diberi role baru.
        if (! $user->isActive() && array_diff($roleNames, $old) !== []) {
            throw new DomainException('Akun '.$user->name.' nonaktif, sehingga tidak bisa diberi role baru (role lama hanya bisa dicabut).');
        }
        $touchesSuperadmin = in_array(Permissions::SUPERADMIN, $roleNames, true) !== in_array(Permissions::SUPERADMIN, $old, true);

        if ($touchesSuperadmin && ! $actor->isSuperAdmin()) {
            throw new DomainException('Hanya superadmin yang dapat memberi atau mencabut role superadmin.');
        }

        // Gabungan role satu user juga tidak boleh melanggar larangan kombinasi
        // (mis. role kolektif + role yang bisa mengesahkan pembayaran).
        $combined = Role::whereIn('name', $roleNames)->where('guard_name', 'web')->with('permissions')->get()
            ->flatMap(fn (Role $r) => $r->name === Permissions::SUPERADMIN ? Permissions::all() : $r->permissions->pluck('name'))
            ->unique()->values()->all();
        $field = array_intersect(Permissions::FIELD_COLLECTOR, $combined);
        $authority = array_intersect(Permissions::PAYMENT_AUTHORITY, $combined);
        if ($field !== [] && $authority !== []) {
            throw ValidationException::withMessages(['roles' => 'Role petugas kolektif tidak boleh digabung dengan role yang bisa mencatat / mengesahkan pembayaran. Petugas kolektif setorannya wajib disahkan orang lain.']);
        }

        return DB::transaction(function () use ($user, $roleNames, $old) {
            $user->syncRoles($roleNames);
            $new = $user->getRoleNames()->sort()->values()->all();

            if ($old !== $new) {
                $this->audit->record('user.roles_updated', 'access', $user, ['roles' => $old], ['roles' => $new], $user->name);
            }

            return $user->load('roles');
        });
    }

    public function isSystemRole(Role $role): bool
    {
        return in_array($role->name, Permissions::SYSTEM_ROLES, true);
    }

    /**
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function validPermissions(array $permissions): array
    {
        $permissions = array_values(array_intersect(Permissions::all(), $permissions));

        // Aturan relasi (ketergantungan & larangan kombinasi): role yang tidak konsisten ditolak.
        if ($errors = Permissions::violations($permissions)) {
            throw ValidationException::withMessages(['permissions' => $errors]);
        }

        return $permissions;
    }

    private function normalizeName(string $name): string
    {
        return strtolower(trim(preg_replace('/\s+/', ' ', $name)));
    }
}
