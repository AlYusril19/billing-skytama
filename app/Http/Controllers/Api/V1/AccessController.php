<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\RoleRequest;
use App\Http\Requests\UpdateUserRolesRequest;
use App\Http\Resources\RoleResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Access\AccessControlService;
use App\Support\Permissions;
use DomainException;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;

/**
 * Hak akses lewat API (Phase 10). Aturan bisnis sama dengan web
 * (AccessControlService). Aksi tulis membutuhkan login user, bukan API key.
 */
class AccessController extends Controller
{
    public function __construct(
        private AccessControlService $access
    ) {}

    /** GET /api/v1/permissions — daftar permission per modul. */
    public function permissions()
    {
        return response()->json([
            'data' => collect(Permissions::GROUPS)->map(fn (array $group, string $key) => [
                'module' => $key,
                'label' => $group['label'],
                'permissions' => collect($group['permissions'])
                    ->map(fn (string $label, string $name) => ['name' => $name, 'label' => $label])
                    ->values(),
            ])->values(),
        ]);
    }

    /** GET /api/v1/roles */
    public function roles()
    {
        return RoleResource::collection(
            Role::where('guard_name', 'web')->with('permissions')->withCount('users')->orderBy('name')->get()
        );
    }

    /** POST /api/v1/roles */
    public function storeRole(RoleRequest $request)
    {
        $role = $this->access->createRole($request->validated('name'), $request->validated('permissions', []));

        return (new RoleResource($role->load('permissions')))->response()->setStatusCode(201);
    }

    /** PUT /api/v1/roles/{role} */
    public function updateRole(RoleRequest $request, Role $role)
    {
        try {
            $role = $this->access->updateRole($role, $request->validated('name'), $request->validated('permissions', []));
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return new RoleResource($role->load('permissions'));
    }

    /** DELETE /api/v1/roles/{role} */
    public function destroyRole(Role $role)
    {
        try {
            $this->access->deleteRole($role);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Role berhasil dihapus.']);
    }

    /** GET /api/v1/users?search=&role= */
    public function users(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'string', 'max:50'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'status' => ['nullable', 'in:aktif,nonaktif,semua'],
        ]);

        $users = User::query()
            ->with('roles')
            // Bawaan hanya akun aktif; akun nonaktif tampil bila difilter.
            ->when(($filters['status'] ?? 'aktif') === 'aktif', fn ($q) => $q->active())
            ->when(($filters['status'] ?? null) === 'nonaktif', fn ($q) => $q->whereRaw('LOWER(TRIM(COALESCE(status, \'\'))) <> ?', [User::STATUS_ACTIVE]))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->when($filters['role'] ?? null, fn ($q, $role) => $q->whereHas('roles', fn ($q) => $q->where('name', $role)))
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 25)
            ->withQueryString();

        return UserResource::collection($users);
    }

    /** PUT /api/v1/users/{user}/roles  body: { roles: ["operator"] } */
    public function updateUserRoles(UpdateUserRolesRequest $request, User $user)
    {
        if (! $request->user()) {
            return response()->json(['message' => 'Endpoint ini membutuhkan login user (Bearer token), bukan API key.'], 403);
        }

        try {
            $user = $this->access->updateUserRoles($user, $request->validated('roles', []), $request->user());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return new UserResource($user);
    }
}
