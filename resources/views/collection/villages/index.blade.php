@extends('layouts.app')

@section('title', 'PIC Desa')

@section('content')

<x-page-header title="PIC Penagihan per Desa" subtitle="Pelanggan di desa ber-PIC otomatis masuk tugas petugas tersebut, kecuali ada penugasan darurat untuk periode berjalan.">
    <x-slot:actions>
        <a href="{{ route('collection.assignments.index') }}" class="btn btn-outline-secondary"><i class="bx bx-list-ul me-1" aria-hidden="true"></i>Penugasan</a>
    </x-slot:actions>
</x-page-header>

<div class="alert alert-info small">
    Desa diambil dari data customer dan dicocokkan tanpa membedakan huruf besar/kecil. Ejaan yang berbeda (mis. "kalikatir" dan "kalikatir cihuy") dianggap desa yang berbeda — rapikan data desa customer bila perlu.
</div>

@can('collection.assign')
    <form action="{{ route('collection.villages.store') }}" method="POST" class="card mb-3">
        @csrf
        <div class="card-header pb-0">
            <h2 class="h6 mb-1">Tetapkan PIC desa</h2>
            <p class="small text-muted mb-0">Semua pelanggan desa yang punya tagihan di periode berjalan langsung menjadi tanggung jawab PIC.
                Penugasan darurat yang sedang berjalan tidak diubah.</p>
        </div>
        <div class="card-body row g-3 align-items-end pt-3">
            <div class="col-lg-5">
                <label class="form-label small" for="villages">Desa</label>
                <select id="villages" name="villages[]" class="form-select js-select2 @error('villages') is-invalid @enderror" multiple required data-placeholder="Pilih satu atau beberapa desa">
                    @foreach($villages as $v)
                        <option value="{{ $v['name'] }}" @selected(in_array($v['name'], old('villages', []), true))>{{ $v['name'] }} ({{ $v['customers'] }} pelanggan){{ $v['pic'] ? ' · PIC: '.$v['pic']->collector?->name : '' }}</option>
                    @endforeach
                </select>
                @error('villages')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6 col-lg-3">
                <label class="form-label small" for="collector_user_id">Petugas PIC</label>
                <select id="collector_user_id" name="collector_user_id" class="form-select js-select2" required data-placeholder="Pilih petugas">
                    <option value=""></option>
                    @foreach($collectors as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-6 col-lg-2">
                <label class="form-label small" for="notes">Catatan</label>
                <input id="notes" name="notes" class="form-control" maxlength="255">
            </div>
            <div class="col-lg-2"><button class="btn btn-primary w-100">Tetapkan PIC</button></div>
        </div>
    </form>
@endcan

<x-table>
    <caption class="visually-hidden">Desa dan PIC penagihan</caption>
    <thead>
        <tr>
            <th>Desa</th>
            <th class="text-end">Customer</th>
            <th>PIC aktif</th>
            <th>Sejak</th>
            @can('collection.assign')<th class="text-end">Aksi</th>@endcan
        </tr>
    </thead>
    <tbody>
        @forelse($villages as $v)
            <tr>
                <td class="fw-semibold">{{ $v['name'] }}</td>
                <td class="text-end">{{ $v['customers'] }}</td>
                <td>{!! $v['pic'] ? e($v['pic']->collector?->name) : '<span class="badge bg-label-danger">Belum ada PIC</span>' !!}</td>
                <td class="small">{{ $v['pic']?->started_at?->format('d/m/Y') ?? '-' }}</td>
                @can('collection.assign')
                    <td class="text-end">
                        @if($v['pic'])
                            <button type="submit" form="end-{{ $v['pic']->id }}" class="btn btn-sm btn-outline-danger">Akhiri PIC</button>
                        @endif
                    </td>
                @endcan
            </tr>
        @empty
            <tr><td colspan="5"><x-empty text="Belum ada data desa pada customer." /></td></tr>
        @endforelse
    </tbody>
</x-table>

@foreach($villages->pluck('pic')->filter() as $pic)
    <form id="end-{{ $pic->id }}" action="{{ route('collection.villages.end', $pic) }}" method="POST" class="d-none" onsubmit="return confirm('Akhiri PIC desa {{ addslashes($pic->village_name) }}? Penugasan desa yang aktif menjadi belum ada petugas.')">@csrf</form>
@endforeach

<x-card title="Riwayat PIC desa" class="mt-4">
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead><tr><th>Desa</th><th>Petugas</th><th>Mulai</th><th>Selesai</th><th>Oleh</th><th>Catatan</th></tr></thead>
            <tbody>
                @forelse($history as $h)
                    <tr>
                        <td>{{ $h->village_name }}</td>
                        <td>{{ $h->collector?->name }}</td>
                        <td class="text-nowrap">{{ $h->started_at->format('d/m/Y H:i') }}</td>
                        <td class="text-nowrap">{{ $h->ended_at?->format('d/m/Y H:i') ?? 'aktif' }}</td>
                        <td>{{ $h->assigner?->name }}</td>
                        <td class="small">{{ $h->notes }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-muted small">Belum ada riwayat.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-card>

@include('collection.partials.select2')

@endsection
