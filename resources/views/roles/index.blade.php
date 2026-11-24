@extends('layouts.app')

@section('title', 'Role & Permission')

@section('content')

<x-page-header title="Role & Permission" subtitle="Atur hak akses per tanggung jawab. Role bawaan: superadmin, admin, operator; role lain dapat dibuat sendiri.">
    <x-slot:actions>
        <x-button.create :href="route('roles.create')">Tambah Role</x-button.create>
    </x-slot:actions>
</x-page-header>

<x-table>
    <caption class="visually-hidden">Daftar role</caption>
    <thead>
        <tr>
            <th scope="col">Role</th>
            <th scope="col">Permission</th>
            <th scope="col">User</th>
            <th scope="col" class="text-end">Aksi</th>
        </tr>
    </thead>
    <tbody>
        @foreach($roles as $role)
            @php($isSystem = in_array($role->name, \App\Support\Permissions::SYSTEM_ROLES, true))
            <tr>
                <td>
                    <span class="fw-semibold text-capitalize">{{ $role->name }}</span>
                    @if($isSystem)
                        <span class="badge bg-label-secondary ms-1">Bawaan</span>
                    @endif
                    @if($role->name === 'superadmin')
                        <small class="d-block text-muted">Semua akses. Juga otomatis untuk user dengan role "superadmin" di Gudang.</small>
                    @endif
                </td>
                <td>
                    @if($role->name === 'superadmin')
                        Semua ({{ $totalPermissions }})
                    @else
                        {{ $role->permissions_count }} / {{ $totalPermissions }}
                    @endif
                </td>
                <td>
                    <a href="{{ route('users.index', ['role' => $role->name]) }}">{{ $role->users_count }} user</a>
                </td>
                <td class="text-end">
                    <x-button.action>
                        @if($role->name !== 'superadmin')
                            <x-button.edit :href="route('roles.edit', $role)" class="btn-sm">
                                Ubah<span class="visually-hidden"> role {{ $role->name }}</span>
                            </x-button.edit>
                        @endif
                        @unless($isSystem)
                            <form action="{{ route('roles.destroy', $role) }}" method="POST" class="d-inline"
                                  onsubmit="return confirm('Hapus role {{ $role->name }}?')">
                                @csrf
                                @method('DELETE')
                                <x-button.delete class="btn-sm">
                                    Hapus<span class="visually-hidden"> role {{ $role->name }}</span>
                                </x-button.delete>
                            </form>
                        @endunless
                    </x-button.action>
                </td>
            </tr>
        @endforeach
    </tbody>
</x-table>

@endsection
