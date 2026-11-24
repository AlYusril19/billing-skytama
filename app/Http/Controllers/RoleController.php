<?php

namespace App\Http\Controllers;

use App\Http\Requests\RoleRequest;
use App\Services\Access\AccessControlService;
use App\Support\Permissions;
use DomainException;
use Spatie\Permission\Models\Role;

/**
 * Manajemen role & permission (Phase 10). Route: perm:access.roles.
 */
class RoleController extends Controller
{
    public function __construct(
        private AccessControlService $access
    ) {}

    public function index()
    {
        $roles = Role::query()
            ->where('guard_name', 'web')
            ->withCount(['users', 'permissions'])
            ->orderByRaw("CASE name WHEN 'superadmin' THEN 0 WHEN 'admin' THEN 1 WHEN 'operator' THEN 2 ELSE 3 END")
            ->orderBy('name')
            ->get();

        return view('roles.index', [
            'roles' => $roles,
            'totalPermissions' => count(Permissions::all()),
        ]);
    }

    public function create()
    {
        return view('roles.create', [
            'role' => new Role,
            'selected' => [],
            'groups' => Permissions::GROUPS,
            'isSystem' => false,
        ]);
    }

    public function store(RoleRequest $request)
    {
        $role = $this->access->createRole($request->validated('name'), $request->validated('permissions', []));

        return redirect()->route('roles.index')->with('success', "Role \"{$role->name}\" berhasil dibuat.");
    }

    public function edit(Role $role)
    {
        if ($role->name === Permissions::SUPERADMIN) {
            return redirect()->route('roles.index')
                ->with('error', 'Role superadmin selalu memiliki semua akses dan tidak dapat diubah.');
        }

        return view('roles.edit', [
            'role' => $role,
            'selected' => $role->permissions->pluck('name')->all(),
            'groups' => Permissions::GROUPS,
            'isSystem' => $this->access->isSystemRole($role),
        ]);
    }

    public function update(RoleRequest $request, Role $role)
    {
        try {
            $this->access->updateRole($role, $request->validated('name'), $request->validated('permissions', []));
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('roles.index')->with('success', "Role \"{$role->name}\" berhasil diperbarui.");
    }

    public function destroy(Role $role)
    {
        try {
            $this->access->deleteRole($role);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('roles.index')->with('success', "Role \"{$role->name}\" berhasil dihapus.");
    }
}
