@extends('layouts.app')

@section('title', 'Isi Nama Alias')

@section('content')

<x-page-header title="Isi Nama Alias" subtitle="Nama yang dikenal di lapangan, untuk banyak pelanggan sekaligus dari Excel">
    <x-slot:actions>
        <x-button.back-to-customers />
        <a href="{{ route('customers.alias.template') }}" class="btn btn-outline-primary">
            <i class="bx bx-download me-1" aria-hidden="true"></i>Unduh Daftar Pelanggan (Excel)
        </a>
    </x-slot:actions>
</x-page-header>

@unless($preview)
<div class="row g-4">
    <div class="col-lg-6">
        <x-card title="Cara mengisi">
            <ol class="mb-0">
                <li>Klik <strong>Unduh Daftar Pelanggan</strong>. File sudah berisi semua pelanggan: kode, NIK, nama KTP, desa, dan alias saat ini.</li>
                <li>Isi kolom kuning <strong>Nama Alias</strong> dengan nama yang dikenal di lapangan, mis. nama saat daftar dulu (<em>Ica</em>, <em>B. Lin sekolahan</em>, <em>Ferdi / P. Sulis</em>).</li>
                <li>Biarkan kosong bila tidak perlu diubah. Isi <strong>-</strong> (strip) untuk menghapus alias.</li>
                <li>Unggah file di samping. Anda akan melihat daftar perubahan dulu sebelum disimpan.</li>
            </ol>
            <p class="small text-muted mt-3 mb-0">Hanya nama alias yang diubah. Nama KTP, tagihan, dan data lain tidak tersentuh. Setiap perubahan tercatat di riwayat aktivitas.</p>
        </x-card>
    </div>
    <div class="col-lg-6">
        <x-card title="Unggah file">
            <form action="{{ route('customers.alias.preview') }}" method="POST" enctype="multipart/form-data" novalidate>
                @csrf
                <label for="alias-file" class="form-label">File Excel (.xlsx)</label>
                <input type="file" id="alias-file" name="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                       class="form-control @error('file') is-invalid @enderror" required>
                @error('file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <button type="submit" class="btn btn-primary mt-3">
                    <i class="bx bx-search-alt me-1" aria-hidden="true"></i>Periksa File
                </button>
            </form>
        </x-card>
    </div>
</div>
@else
@php($errorCount = count($preview['errors']))
@php($changeCount = count($preview['changes']))
<x-card class="mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h2 class="h6 mb-1">{{ $preview['file'] }}</h2>
            <p class="mb-0 small text-muted">
                <span class="text-primary fw-semibold">{{ $changeCount }} diubah</span> ·
                {{ $preview['unchanged'] }} sudah sama ·
                <span class="{{ $errorCount ? 'text-danger fw-semibold' : '' }}">{{ $errorCount }} bermasalah</span>
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('customers.alias') }}" class="btn btn-outline-secondary">
                <i class="bx bx-upload me-1" aria-hidden="true"></i>Unggah File Lain
            </a>
            @if($errorCount === 0 && $changeCount > 0)
            <form action="{{ route('customers.alias.store') }}" method="POST"
                  onsubmit="return confirm('Simpan nama alias {{ $changeCount }} pelanggan?');">
                @csrf
                <input type="hidden" name="token" value="{{ $preview['token'] }}">
                <button type="submit" class="btn btn-primary">
                    <i class="bx bx-save me-1" aria-hidden="true"></i>Simpan {{ $changeCount }} Perubahan
                </button>
            </form>
            @endif
        </div>
    </div>

    @if($errorCount)
        <div class="alert alert-danger mt-3 mb-0" role="alert">
            Ada {{ $errorCount }} baris bermasalah. Perbaiki di file Excel, lalu unggah ulang. Belum ada yang disimpan.
            <ul class="mb-0 mt-2">
                @foreach($preview['errors'] as $line => $message)<li>Baris {{ $line }}: {{ $message }}</li>@endforeach
            </ul>
        </div>
    @elseif($changeCount === 0)
        <div class="alert alert-info mt-3 mb-0" role="alert">Tidak ada perubahan. Isi kolom <strong>Nama Alias</strong> lalu unggah ulang.</div>
    @endif
</x-card>

@if($changeCount)
<x-table>
    <caption class="visually-hidden">Pratinjau perubahan nama alias</caption>
    <thead>
        <tr>
            <th scope="col">Baris</th>
            <th scope="col">Kode</th>
            <th scope="col">Nama (KTP)</th>
            <th scope="col">Desa</th>
            <th scope="col">Alias sekarang</th>
            <th scope="col">Alias baru</th>
        </tr>
    </thead>
    <tbody>
        @foreach($preview['changes'] as $change)
            <tr>
                <td>{{ $change['line'] }}</td>
                <td>{{ $change['customer_code'] }}</td>
                <td>{{ $change['name'] }}</td>
                <td>{{ $change['village'] ?: '-' }}</td>
                <td class="text-muted">{{ $change['old'] ?: '-' }}</td>
                <td class="fw-semibold">{!! $change['new'] !== null ? e($change['new']) : '<span class="text-danger">(dihapus)</span>' !!}</td>
            </tr>
        @endforeach
    </tbody>
</x-table>
@endif
@endunless

@endsection
