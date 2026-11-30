@extends('layouts.app')

@section('title', 'Import Customer')

@section('content')

<x-page-header title="Import Customer" subtitle="Tambah banyak customer sekaligus dari file Excel">
    <x-slot:actions>
        <x-button.back-to-customers />
        <a href="{{ route('customers.import.template') }}" class="btn btn-outline-primary">
            <i class="bx bx-download me-1" aria-hidden="true"></i>Unduh Template Excel
        </a>
    </x-slot:actions>
</x-page-header>

@unless($preview)
<div class="row g-4">
    <div class="col-lg-6">
        <x-card title="1. Unggah file">
            <form action="{{ route('customers.import.preview') }}" method="POST" enctype="multipart/form-data" novalidate>
                @csrf
                <label for="import-file" class="form-label">File Excel (.xlsx)</label>
                <input type="file" id="import-file" name="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                       class="form-control @error('file') is-invalid @enderror" required aria-describedby="import-file-help">
                @error('file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div id="import-file-help" class="form-text">
                    Maksimal {{ \App\Services\Customer\CustomerImportService::MAX_ROWS }} baris, ukuran 5 MB.
                    Data belum disimpan: Anda akan melihat pratinjau dan daftar error terlebih dahulu.
                </div>
                <button type="submit" class="btn btn-primary mt-3">
                    <i class="bx bx-search-alt me-1" aria-hidden="true"></i>Periksa File
                </button>
            </form>
        </x-card>
    </div>
    <div class="col-lg-6">
        <x-card title="Cara import">
            <ol class="mb-0 small">
                <li>Unduh template Excel, lalu isi lembar <strong>Data Customer</strong> mulai baris 2.</li>
                <li>Kolom bertanda <strong>*</strong> wajib diisi. Kode customer dibuat otomatis.</li>
                <li>NIK, No. HP, dan NPWP tidak boleh sama dengan customer lain (termasuk arsip) atau baris lain di file.</li>
                <li>Unggah file, periksa pratinjau, lalu klik <strong>Simpan</strong>. Bila ada satu baris error, tidak ada data yang disimpan.</li>
                <li>Layanan / paket ditambahkan dari menu Customer setelah import.</li>
            </ol>
        </x-card>
    </div>
</div>

<x-card title="Kolom template" class="mt-4">
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <caption class="visually-hidden">Kolom template import customer</caption>
            <thead><tr><th scope="col">Kolom</th><th scope="col">Wajib</th><th scope="col">Keterangan</th><th scope="col">Contoh</th></tr></thead>
            <tbody>
                @foreach($columns as [$label, $required, $description, $example])
                    <tr>
                        <td class="fw-semibold text-nowrap">{{ $label }}</td>
                        <td>{!! $required ? '<span class="badge bg-label-danger">Wajib</span>' : '<span class="text-muted">-</span>' !!}</td>
                        <td class="small">{{ $description }}</td>
                        <td class="small text-muted">{{ $example }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-card>
@else
@php($errorCount = count($preview['errors']))
<x-card class="mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h2 class="h6 mb-1">{{ $preview['file'] }}</h2>
            <p class="mb-0 small text-muted">
                {{ $preview['total'] }} baris data ·
                <span class="text-success">{{ $preview['total'] - $errorCount }} valid</span> ·
                <span class="{{ $errorCount ? 'text-danger fw-semibold' : 'text-muted' }}">{{ $errorCount }} error</span>
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('customers.import') }}" class="btn btn-outline-secondary">
                <i class="bx bx-upload me-1" aria-hidden="true"></i>Unggah File Lain
            </a>
            @if($preview['valid'] && $preview['total'] > 0)
            <form action="{{ route('customers.import.store') }}" method="POST"
                  onsubmit="this.querySelector('button').disabled = true; return confirm('Simpan {{ $preview['total'] }} customer baru?');">
                @csrf
                <input type="hidden" name="token" value="{{ $preview['token'] }}">
                <button type="submit" class="btn btn-primary">
                    <i class="bx bx-save me-1" aria-hidden="true"></i>Simpan {{ $preview['total'] }} Customer
                </button>
            </form>
            @endif
        </div>
    </div>

    @if($preview['total'] === 0)
        <div class="alert alert-warning mt-3 mb-0" role="alert">File tidak berisi data. Isi lembar <strong>Data Customer</strong> mulai baris 2.</div>
    @elseif(! $preview['valid'])
        <div class="alert alert-danger mt-3 mb-0" role="alert">
            Ada {{ $errorCount }} baris bermasalah. Perbaiki di file Excel (lihat nomor baris di bawah), lalu unggah ulang.
            Tidak ada data yang disimpan.
        </div>
    @else
        <div class="alert alert-success mt-3 mb-0" role="alert">
            Semua baris valid. Pratinjau berlaku {{ \App\Services\Customer\CustomerImportService::PREVIEW_TTL_MINUTES }} menit.
        </div>
    @endif
</x-card>

<x-table>
    <caption class="visually-hidden">Pratinjau import customer</caption>
    <thead>
        <tr>
            <th scope="col">Baris</th>
            <th scope="col">Nama</th>
            <th scope="col">No. HP</th>
            <th scope="col">Desa / Alamat</th>
            <th scope="col">Status</th>
            <th scope="col">Hasil</th>
        </tr>
    </thead>
    <tbody>
        @foreach(collect($preview['rows'])->sortBy(fn ($r, $line) => [isset($preview['errors'][$line]) ? 0 : 1, $line]) as $line => $row)
            @php($rowErrors = $preview['errors'][$line] ?? [])
            <tr class="{{ $rowErrors ? 'table-danger' : '' }}">
                <td>{{ $line }}</td>
                <td class="fw-semibold">{{ is_scalar($row['name'] ?? null) ? $row['name'] : '-' }}</td>
                <td>{{ is_scalar($row['phone'] ?? null) ? $row['phone'] : '-' }}</td>
                <td class="small">
                    {{ is_scalar($row['village'] ?? null) ? $row['village'] : '' }}
                    <span class="d-block text-muted">{{ is_scalar($row['address'] ?? null) ? \Illuminate\Support\Str::limit((string) $row['address'], 60) : '' }}</span>
                </td>
                <td>{{ is_scalar($row['status'] ?? null) ? $row['status'] : '-' }}</td>
                <td class="small">
                    @if($rowErrors)
                        <ul class="mb-0 ps-3 text-danger">
                            @foreach($rowErrors as $message)<li>{{ $message }}</li>@endforeach
                        </ul>
                    @else
                        <span class="badge bg-label-success">Valid</span>
                    @endif
                </td>
            </tr>
        @endforeach
    </tbody>
</x-table>
@endunless

@endsection
