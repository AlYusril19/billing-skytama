@extends('layouts.app')

@section('title', 'Saldo Awal (Migrasi)')

@section('content')

<x-page-header title="Saldo Awal (Migrasi)" subtitle="Masukkan tunggakan, bayar sebagian, dan saldo dari pembukuan lama saat mulai memakai Billing">
    <x-slot:actions>
        <a href="{{ route('opening-balances.template') }}" class="btn btn-outline-primary">
            <i class="bx bx-download me-1" aria-hidden="true"></i>Unduh Template Excel
        </a>
    </x-slot:actions>
</x-page-header>

@unless($preview)
<div class="row g-4">
    <div class="col-lg-6">
        <x-card title="1. Unggah & periksa">
            <form action="{{ route('opening-balances.preview') }}" method="POST" enctype="multipart/form-data" novalidate>
                @csrf
                <div class="mb-3">
                    <label for="cutover_date" class="form-label">Tanggal cut-over <span class="text-danger">*</span></label>
                    <input type="date" id="cutover_date" name="cutover_date" value="{{ old('cutover_date', $defaultCutover) }}"
                           class="form-control @error('cutover_date') is-invalid @enderror" required aria-describedby="cutover-help">
                    @error('cutover_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div id="cutover-help" class="form-text">Hari pertama Billing dipakai. Tunggakan harus dari bulan <strong>sebelum</strong> bulan ini; tagihan bulan cut-over dibuat oleh generate.</div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <label for="control_receivable" class="form-label">Total kontrol piutang <span class="text-danger">*</span></label>
                        <input type="number" min="0" step="1" id="control_receivable" name="control_receivable" value="{{ old('control_receivable') }}"
                               class="form-control @error('control_receivable') is-invalid @enderror" required aria-describedby="control-help">
                        @error('control_receivable')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-6">
                        <label for="control_deposit" class="form-label">Total kontrol saldo</label>
                        <input type="number" min="0" step="1" id="control_deposit" name="control_deposit" value="{{ old('control_deposit', 0) }}"
                               class="form-control @error('control_deposit') is-invalid @enderror" aria-describedby="control-help">
                        @error('control_deposit')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 form-text mt-1" id="control-help">
                        Angka dari rekap pembukuan lama: total <strong>sisa</strong> tunggakan semua pelanggan, dan total saldo / bayar di muka.
                        Posting hanya bisa bila total file sama persis.
                    </div>
                </div>
                <div class="mb-3">
                    <label for="ob-file" class="form-label">File Excel (.xlsx) <span class="text-danger">*</span></label>
                    <input type="file" id="ob-file" name="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                           class="form-control @error('file') is-invalid @enderror" required>
                    @error('file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label for="notes" class="form-label">Catatan batch</label>
                    <textarea id="notes" name="notes" rows="2" class="form-control" maxlength="1000">{{ old('notes') }}</textarea>
                </div>
                <button type="submit" class="btn btn-primary">
                    <i class="bx bx-search-alt me-1" aria-hidden="true"></i>Periksa File
                </button>
                <p class="small text-muted mt-2 mb-0">Belum ada yang disimpan: Anda melihat pratinjau dulu.</p>
            </form>
        </x-card>
    </div>
    <div class="col-lg-6">
        <x-card title="Aturan">
            <ul class="small mb-0">
                <li>Satu baris = satu bulan tunggakan (<strong>tagihan</strong>) atau satu <strong>saldo</strong> pelanggan. Bulan yang sudah lunas tidak ditulis.</li>
                <li><strong>Bayar sebagian:</strong> isi nominal asli dan yang sudah dibayar. Tagihan dibuat sebesar sisanya; rinciannya tampil di invoice.</li>
                <li>Tagihan saldo awal bernomor <code>MIG…</code>, memakai jatuh tempo asli, dan <strong>tidak pernah dihitung ulang</strong> oleh prorata, kompensasi, atau ubah paket.</li>
                <li>Saldo di muka menjadi deposit (bukan kas bulan ini) dan otomatis memotong tagihan pertama hasil generate.</li>
                <li>Tidak ada WhatsApp yang terkirim saat posting. Tunggakan langsung masuk penagihan kolektif dan portal pelanggan.</li>
                <li>Customer & layanan harus sudah ada. Semua baris harus valid; satu error = tidak ada yang disimpan.</li>
                <li>Batch bisa dibatalkan selama belum ada pembayaran, setoran, atau penugasan pada tagihannya.</li>
            </ul>
        </x-card>
    </div>
</div>

<x-card title="Kolom template" class="mt-4">
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <caption class="visually-hidden">Kolom template saldo awal</caption>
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

<h2 class="h5 mt-4 mb-3">Riwayat batch</h2>
<x-table>
    <caption class="visually-hidden">Riwayat batch saldo awal</caption>
    <thead>
        <tr>
            <th scope="col">Batch</th>
            <th scope="col">Cut-over</th>
            <th scope="col" class="text-end">Tagihan</th>
            <th scope="col" class="text-end">Saldo</th>
            <th scope="col">Status</th>
            <th scope="col">Diposting</th>
        </tr>
    </thead>
    <tbody>
        @forelse($batches as $batch)
            <tr>
                <td><a href="{{ route('opening-balances.show', $batch) }}" class="fw-semibold">{{ $batch->code }}</a>
                    <small class="d-block text-muted">{{ $batch->file_name }}</small></td>
                <td>{{ $batch->cutover_date->format('d/m/Y') }}</td>
                <td class="text-end text-nowrap">{{ $batch->billing_count }} · @rupiah($batch->billing_amount)</td>
                <td class="text-end text-nowrap">{{ $batch->deposit_count }} · @rupiah($batch->deposit_amount)</td>
                <td><span class="badge bg-label-{{ $batch->isPosted() ? 'success' : 'secondary' }}">{{ \App\Models\OpeningBalanceBatch::STATUSES[$batch->status] ?? $batch->status }}</span></td>
                <td class="small">{{ $batch->posted_at?->format('d/m/Y H:i') }}<span class="d-block text-muted">{{ $batch->poster?->name }}</span></td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-center text-muted py-4">Belum ada batch saldo awal.</td></tr>
        @endforelse
    </tbody>
</x-table>
<div class="mt-3">{{ $batches->links() }}</div>

@else
@php
    $s = $preview['summary'];
    $errorCount = count($preview['errors']);
    $warnCount = count($preview['warnings']);
@endphp
<x-card class="mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h2 class="h6 mb-1">{{ $preview['file'] }}</h2>
            <p class="mb-0 small text-muted">
                Cut-over {{ \Carbon\Carbon::parse($preview['meta']['cutover_date'])->translatedFormat('d F Y') }} ·
                {{ $s['rows'] }} baris · {{ $s['customers'] }} pelanggan ·
                <span class="{{ $errorCount ? 'text-danger fw-semibold' : 'text-muted' }}">{{ $errorCount }} error</span> ·
                <span class="{{ $warnCount ? 'text-warning fw-semibold' : 'text-muted' }}">{{ $warnCount }} peringatan</span>
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('opening-balances.index') }}" class="btn btn-outline-secondary">
                <i class="bx bx-upload me-1" aria-hidden="true"></i>Unggah File Lain
            </a>
            @if($preview['valid'])
            <form action="{{ route('opening-balances.store') }}" method="POST"
                  onsubmit="this.querySelector('button').disabled = true; return confirm('Posting saldo awal: {{ $s['billing_count'] }} tagihan dan {{ $s['deposit_count'] }} saldo? Tidak ada WhatsApp yang dikirim.');">
                @csrf
                <input type="hidden" name="token" value="{{ $preview['token'] }}">
                <button type="submit" class="btn btn-primary">
                    <i class="bx bx-check-double me-1" aria-hidden="true"></i>Posting Saldo Awal
                </button>
            </form>
            @endif
        </div>
    </div>

    @if($preview['blockers'])
        <div class="alert alert-danger mt-3 mb-0" role="alert">
            <strong>Belum bisa diposting.</strong>
            <ul class="mb-0 ps-3">@foreach($preview['blockers'] as $b)<li>{{ $b }}</li>@endforeach</ul>
        </div>
    @else
        <div class="alert alert-success mt-3 mb-0" role="alert">
            Semua baris valid dan total cocok dengan total kontrol. Pratinjau berlaku {{ \App\Services\Billing\OpeningBalanceService::PREVIEW_TTL_MINUTES }} menit.
        </div>
    @endif
</x-card>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><x-stat label="Sisa tagihan (diimpor)" :value="$s['billing_amount']" money icon="bx-receipt" color="warning" :hint="$s['billing_count'].' tagihan'" /></div>
    <div class="col-sm-6 col-xl-3"><x-stat label="Total kontrol piutang" :value="$s['control_receivable']" money icon="bx-calculator"
        :color="abs($s['billing_amount'] - $s['control_receivable']) < 0.005 ? 'success' : 'danger'" /></div>
    <div class="col-sm-6 col-xl-3"><x-stat label="Saldo / bayar di muka" :value="$s['deposit_amount']" money icon="bx-wallet" color="info" :hint="$s['deposit_count'].' pelanggan'" /></div>
    <div class="col-sm-6 col-xl-3"><x-stat label="Total kontrol saldo" :value="$s['control_deposit']" money icon="bx-calculator"
        :color="abs($s['deposit_amount'] - $s['control_deposit']) < 0.005 ? 'success' : 'danger'" /></div>
</div>

@if($s['by_month'])
<x-card title="Rekap per bulan (baris valid)" class="mb-4">
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <caption class="visually-hidden">Rekap tunggakan per bulan</caption>
            <thead><tr><th scope="col">Bulan</th><th scope="col" class="text-end">Tagihan</th><th scope="col" class="text-end">Sisa</th></tr></thead>
            <tbody>
                @foreach($s['by_month'] as $m)
                    <tr><td>{{ \Carbon\Carbon::createFromFormat('!Y-m', $m['month'])->translatedFormat('F Y') }}</td>
                        <td class="text-end">{{ $m['count'] }}</td><td class="text-end">@rupiah($m['amount'])</td></tr>
                @endforeach
            </tbody>
            <tfoot><tr class="fw-semibold"><td>Total</td><td class="text-end">{{ $s['billing_count'] }}</td><td class="text-end">@rupiah($s['billing_amount'])</td></tr></tfoot>
        </table>
    </div>
    @if($s['billing_paid_before'] > 0)
        <p class="small text-muted mt-2 mb-0">Nominal asli @rupiah($s['billing_original']), sudah dibayar sebelum cut-over @rupiah($s['billing_paid_before']).</p>
    @endif
</x-card>
@endif

<x-table>
    <caption class="visually-hidden">Pratinjau saldo awal per baris</caption>
    <thead>
        <tr>
            <th scope="col">Baris</th>
            <th scope="col">Customer</th>
            <th scope="col">Jenis</th>
            <th scope="col">Bulan</th>
            <th scope="col" class="text-end">Nominal</th>
            <th scope="col" class="text-end">Dibayar</th>
            <th scope="col" class="text-end">Sisa / Saldo</th>
            <th scope="col">Jatuh tempo</th>
            <th scope="col">Hasil</th>
        </tr>
    </thead>
    <tbody>
        @foreach(collect($preview['rows'])->sortBy(fn ($r, $line) => [isset($preview['errors'][$line]) ? 0 : (isset($preview['warnings'][$line]) ? 1 : 2), $line]) as $line => $row)
            @php($rowErrors = $preview['errors'][$line] ?? [])
            @php($rowWarnings = $preview['warnings'][$line] ?? [])
            <tr class="{{ $rowErrors ? 'table-danger' : ($rowWarnings ? 'table-warning' : '') }}">
                <td>{{ $line }}</td>
                <td><span class="fw-semibold">{{ $row['customer_code'] ?: '-' }}</span><small class="d-block text-muted">{{ $row['customer_name'] }}</small></td>
                <td>{{ $row['type'] ?: '-' }}</td>
                <td>{{ $row['month'] ?? '-' }}</td>
                <td class="text-end text-nowrap">{{ $row['amount'] !== null ? 'Rp '.number_format($row['amount'], 0, ',', '.') : '-' }}</td>
                <td class="text-end text-nowrap">{{ $row['paid'] > 0 ? 'Rp '.number_format($row['paid'], 0, ',', '.') : '-' }}</td>
                <td class="text-end text-nowrap fw-semibold">
                    @if($row['type'] === 'saldo' && $row['deposit'] !== null) Rp {{ number_format($row['deposit'], 0, ',', '.') }}
                    @elseif($row['remaining'] !== null) Rp {{ number_format($row['remaining'], 0, ',', '.') }}
                    @else - @endif
                </td>
                <td class="text-nowrap">{{ $row['due_date'] ? \Carbon\Carbon::parse($row['due_date'])->format('d/m/Y') : ($row['type'] === 'tagihan' ? 'tanggal tagih' : '-') }}</td>
                <td class="small">
                    @if($rowErrors)
                        <ul class="mb-0 ps-3 text-danger">@foreach($rowErrors as $m)<li>{{ $m }}</li>@endforeach</ul>
                    @endif
                    @if($rowWarnings)
                        <ul class="mb-0 ps-3 text-warning">@foreach($rowWarnings as $m)<li>{{ $m }}</li>@endforeach</ul>
                    @endif
                    @if(! $rowErrors && ! $rowWarnings)<span class="badge bg-label-success">Valid</span>@endif
                </td>
            </tr>
        @endforeach
    </tbody>
</x-table>
@endunless

@endsection
