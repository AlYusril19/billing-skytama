<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateUserRolesRequest;
use App\Models\User;
use App\Services\Access\AccessControlService;
use DomainException;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;

/**
 * Akses user: user disinkronkan dari Gudang saat login, di sini admin hanya
 * menetapkan role Billing. Route: perm:access.users.
 */
class UserAccessController extends Controller
{
    public function __construct(
        private AccessControlService $access
    ) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'in:aktif,nonaktif,semua'],
        ]);

        // akun mitra Gudang yang belum pernah login ikut tampil (filter "Akun mitra")
        app(\App\Services\Auth\ApiAuthService::class)->syncMitraAccounts(session('api_token'));

        $users = User::query()
            ->with(['roles', 'mitraProfile.services'])
            // Bawaan hanya akun aktif; akun nonaktif tampil bila difilter.
            ->when(($filters['status'] ?? 'aktif') === 'aktif', fn ($q) => $q->active())
            ->when(($filters['status'] ?? null) === 'nonaktif', fn ($q) => $q->whereRaw('LOWER(TRIM(COALESCE(status, \'\'))) <> ?', [User::STATUS_ACTIVE]))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->when($filters['role'] ?? null, function ($q, $role) {
                $role === '_mitra'
                    ? $q->mitraAccounts()
                    : ($role === '_none'
                    ? $q->whereDoesntHave('roles')->whereRaw('LOWER(role) <> ?', ['superadmin'])->whereRaw("LOWER(TRIM(COALESCE(role, ''))) <> ?", [\App\Support\Permissions::GUDANG_MITRA])
                    : $q->whereHas('roles', fn ($q) => $q->where('name', $role)));
            })
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('users.index', [
            'users' => $users,
            'roles' => Role::where('guard_name', 'web')->orderBy('name')->pluck('name'),
        ]);
    }

    public function edit(User $user)
    {
        if ($user->isMitraAccount()) {
            return redirect()->route('users.index')
                ->with('error', "{$user->name} adalah akun mitra (role Gudang \"mitra\"), tidak diberi role Billing. Tautkan di menu Mitra Reseller.");
        }

        return view('users.edit', [
            'user' => $user->load('roles'),
            'roles' => Role::where('guard_name', 'web')->withCount('permissions')->orderBy('name')->get(),
            'isSelf' => $user->is(auth()->user()),
        ]);
    }

    public function update(UpdateUserRolesRequest $request, User $user)
    {
        try {
            $this->access->updateUserRoles($user, $request->validated('roles', []), $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('users.index')->with('success', "Role {$user->name} berhasil diperbarui.");
    }
}
