@extends('layouts.app')

@section('title', 'Petugas & Tim Kolektif')

@section('content')

<x-page-header title="Petugas & Tim Kolektif" subtitle="Petugas memakai akun yang sudah ada (termasuk user Gudang). User harus pernah login ke Billing agar muncul di daftar. Admin & operator tidak bisa ditunjuk karena mencatat pembayaran langsung; setoran petugas disahkan oleh admin / operator." />

@can('collection.collectors')
    <div class="row g-3 mb-3">
        <div class="col-lg-7">
            <form action="{{ route('collection.collectors.store') }}" method="POST" class="card h-100">
                @csrf
                <div class="card-body">
                    <h2 class="h6">Tunjuk petugas kolektif</h2>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <x-form.select class="js-select2" name="user_id" label="User" required
                                :options="$candidates->mapWithKeys(fn ($u) => [$u->id => $u->name.' ('.($u->email ?: $u->role).')'])->all()" />
                        </div>
                        <div class="col-md-6">
                            <x-form.select class="js-select2" name="team_id" label="Tim" placeholder="— Tanpa tim —" :options="$teams->where('is_active', true)->pluck('name', 'id')->all()" />
                        </div>
                        <div class="col-12"><x-form.input name="notes" label="Catatan" maxlength="255" /></div>
                    </div>
                    <p class="small text-muted">User yang belum punya akses dashboard petugas otomatis diberi role <strong>kolektif</strong> (akses terbatas: tugas sendiri, kunjungan, setoran). Role lain tidak berubah.</p>
                    <button class="btn btn-primary">Tunjuk</button>
                </div>
            </form>
        </div>
        <div class="col-lg-5">
            <form action="{{ route('collection.teams.store') }}" method="POST" class="card h-100">
                @csrf
                <div class="card-body">
                    <h2 class="h6">Tambah tim</h2>
                    <x-form.input name="name" label="Nama tim" required maxlength="100" />
                    <x-form.input name="description" label="Keterangan" maxlength="255" />
                    <button class="btn btn-outline-primary">Tambah Tim</button>
                </div>
            </form>
        </div>
    </div>
@endcan

<x-table>
    <caption class="visually-hidden">Petugas kolektif</caption>
    <thead>
        <tr><th>Petugas</th><th>Tim</th><th class="text-end">Penugasan aktif</th><th>Status</th>@can('collection.collectors')<th class="text-end">Aksi</th>@endcan</tr>
    </thead>
    <tbody>
        @forelse($collectors as $c)
            <tr>
                <td><span class="fw-semibold">{{ $c->user?->name }}</span><small class="d-block text-muted">{{ $c->user?->email }} · role Gudang: {{ $c->user?->role }}</small></td>
                <td>
                    @can('collection.collectors')
                        <form action="{{ route('collection.collectors.update', $c) }}" method="POST" class="d-flex gap-1">
                            @csrf @method('PUT')
                            <select name="team_id" class="form-select js-select2 form-select-sm" aria-label="Tim {{ $c->user?->name }}" onchange="this.form.submit()">
                                <option value="">— Tanpa tim —</option>
                                @foreach($teams as $t)<option value="{{ $t->id }}" @selected($c->team_id === $t->id)>{{ $t->name }}</option>@endforeach
                            </select>
                            <input type="hidden" name="notes" value="{{ $c->notes }}">
                        </form>
                    @else
                        {{ $c->team?->name ?? '-' }}
                    @endcan
                </td>
                <td class="text-end">{{ $activeCounts[$c->user_id] ?? 0 }}</td>
                <td>
                    <span class="badge bg-label-{{ $c->is_active ? 'success' : 'secondary' }}">{{ $c->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                    @if($c->is_active && $c->user && \App\Services\Collection\CollectorService::ineligibleReason($c->user))
                        <span class="badge bg-label-danger d-block mt-1" title="Admin / operator mencatat pembayaran langsung dan tidak boleh menjadi petugas kolektif">Admin / operator: tidak boleh kolektif</span>
                    @endif
                    <small class="d-block text-muted">{{ $c->is_active ? 'sejak '.$c->activated_at?->format('d/m/Y') : 'sejak '.$c->deactivated_at?->format('d/m/Y') }}</small>
                </td>
                @can('collection.collectors')
                    <td class="text-end">
                        @if($c->is_active)
                            <form action="{{ route('collection.collectors.deactivate', $c) }}" method="POST" onsubmit="return confirm('Nonaktifkan petugas ini?')">
                                @csrf
                                <button class="btn btn-sm btn-outline-danger">Nonaktifkan</button>
                            </form>
                        @endif
                    </td>
                @endcan
            </tr>
        @empty
            <tr><td colspan="5"><x-empty text="Belum ada petugas kolektif." /></td></tr>
        @endforelse
    </tbody>
</x-table>

<h2 class="h5 mt-4">Tim</h2>
<x-table>
    <thead><tr><th>Tim</th><th>Keterangan</th><th class="text-end">Petugas aktif</th><th>Status</th></tr></thead>
    <tbody>
        @forelse($teams as $t)
            <tr>
                <td class="fw-semibold">{{ $t->name }}</td>
                <td class="small">{{ $t->description }}</td>
                <td class="text-end">{{ $t->collectors_count }}</td>
                <td><span class="badge bg-label-{{ $t->is_active ? 'success' : 'secondary' }}">{{ $t->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
            </tr>
        @empty
            <tr><td colspan="4" class="text-muted small">Belum ada tim.</td></tr>
        @endforelse
    </tbody>
</x-table>

@include('collection.partials.select2')

@endsection
