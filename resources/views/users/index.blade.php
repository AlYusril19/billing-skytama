@extends('layouts.app')

@section('title', 'Akses User')

@section('content')

<x-page-header title="Akses User" subtitle="Akun user dikelola di Gudang dan muncul di sini setelah login pertama. Di sini Anda hanya menetapkan role Billing." />

<x-filter :action="route('users.index')">
    <x-form.search label="Cari" placeholder="Nama atau email" col="col-md-4" />
    <div class="col-md-3">
        <label for="filter-role" class="form-label">Role</label>
        <select id="filter-role" name="role" class="form-select">
            <option value="">Semua</option>
            <option value="_none" @selected(request('role') === '_none')>Belum ada akses</option>
            <option value="_mitra" @selected(request('role') === '_mitra')>Akun mitra</option>
            @foreach($roles as $role)
                <option value="{{ $role }}" @selected(request('role') === $role)>{{ $role }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2">
        <label for="filter-status" class="form-label">Status</label>
        <select id="filter-status" name="status" class="form-select">
            <option value="aktif">Aktif</option>
            <option value="nonaktif" @selected(request('status') === 'nonaktif')>Nonaktif</option>
            <option value="semua" @selected(request('status') === 'semua')>Semua</option>
        </select>
    </div>
</x-filter>

<x-table>
    <caption class="visually-hidden">Daftar user dan role Billing</caption>
    <thead>
        <tr>
            <th scope="col">User</th>
            <th scope="col">Role Gudang</th>
            <th scope="col">Role Billing</th>
            <th scope="col">Status</th>
            <th scope="col">Sinkron Terakhir</th>
            <th scope="col" class="text-end">Aksi</th>
        </tr>
    </thead>
    <tbody>
        @forelse($users as $user)
            <tr>
                <td>
                    <div class="d-flex align-items-center gap-2">
                        <x-user-avatar :user="$user" size="sm" />
                        <div>
                            <span class="fw-semibold">{{ $user->name }}</span>
                            <small class="text-muted d-block">{{ $user->email }}</small>
                        </div>
                    </div>
                </td>
                <td class="text-capitalize">{{ $user->role ?: '-' }}</td>
                <td>
                    @if($user->isMitraAccount())
                        @php($linked = $user->mitraProfile?->services->first())
                        <span class="badge bg-label-info">Mitra</span>
                        @if($linked)
                            <small class="d-block">@can('mitras.view')<a href="{{ route('mitras.show', $linked) }}">{{ $user->mitraProfile->name }}</a>@else{{ $user->mitraProfile->name }}@endcan</small>
                        @else
                            <small class="text-muted d-block">Belum ditautkan ke mitra</small>
                        @endif
                    @else
                    @forelse($user->billingRoleNames() as $name)
                        <span class="badge bg-label-primary text-capitalize">{{ $name }}</span>
                    @empty
                        <span class="badge bg-label-warning">Belum ada akses</span>
                    @endforelse
                    @endif
                </td>
                <td>
                    <span class="badge bg-label-{{ strtolower((string) $user->status) === 'aktif' ? 'success' : 'secondary' }} text-capitalize">{{ $user->status ?: '-' }}</span>
                </td>
                <td class="small text-nowrap">{{ $user->last_sync_at ? \Illuminate\Support\Carbon::parse($user->last_sync_at)->format('d/m/Y H:i') : '-' }}</td>
                <td class="text-end">
                    @if($user->is(auth()->user()))
                        <small class="text-muted">Akun Anda</small>
                    @elseif($user->isMitraAccount())
                        @can('mitras.manage')
                            @unless($user->mitraProfile)
                                <a href="{{ route('mitras.create', ['mitra_user_id' => $user->id]) }}" class="btn btn-sm btn-outline-info">Daftarkan sebagai Mitra</a>
                            @endunless
                        @endcan
                    @else
                        <x-button.edit :href="route('users.edit', $user)" class="btn-sm">
                            Atur Role<span class="visually-hidden"> {{ $user->name }}</span>
                        </x-button.edit>
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6"><x-empty text="User tidak ditemukan." /></td>
            </tr>
        @endforelse
    </tbody>
</x-table>

<div class="mt-3">
    {{ $users->links() }}
</div>

@endsection
