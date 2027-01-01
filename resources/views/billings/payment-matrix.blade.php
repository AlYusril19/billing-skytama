@extends('layouts.app')

@section('title', 'Rekap Bayar Tahunan')

@php
    use App\Services\Billing\PaymentMatrixService as PM;

    $monthNames = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $rows = $matrix['rows'];
    $months = $matrix['months'];
    $grouped = $filters['village'] ? collect([$filters['village'] => $rows]) : $rows->groupBy('village');
    $canOpen = auth()->user()->can('billings.view');
    $query = array_filter(request()->only(['year', 'village', 'package_id', 'service_status', 'status', 'search', 'basis']), fn ($v) => $v !== null && $v !== '');
    $packageName = $filters['package_id'] ? $options['packages']->firstWhere('id', (int) $filters['package_id'])?->name : null;
    $byPayment = $matrix['basis'] === PM::BASIS_PAYMENT;
    $describe = collect([
        'Tahun '.$year,
        PM::BASES[$matrix['basis']],
        $filters['village'] ? 'Desa '.$filters['village'] : 'Semua desa',
        $packageName ? 'Paket '.$packageName : null,
        $filters['status'] ? PM::STATUS_FILTERS[$filters['status']] : null,
        $filters['service_status'] ? 'Layanan '.$filters['service_status'] : null,
        $filters['search'] ? 'Cari "'.$filters['search'].'"' : null,
    ])->filter()->implode(' · ');
@endphp

@section('content')

<x-page-header title="Rekap Bayar Tahunan"
               :subtitle="$scoped ? 'Pelanggan yang ditugaskan kepada Anda, per bulan.' : 'Status bayar setiap pelanggan per bulan. Kosong = belum lunas.'">
    <x-slot:actions>
        <a href="{{ route('billings.payment-matrix.export', $query) }}" class="btn btn-outline-success">
            <i class="bx bx-spreadsheet me-1" aria-hidden="true"></i>Unduh Excel
        </a>
        <button type="button" class="btn btn-primary" onclick="window.print()">
            <i class="bx bx-printer me-1" aria-hidden="true"></i>Cetak
        </button>
    </x-slot:actions>
</x-page-header>

{{-- Dua sudut pandang: bulan uang diterima, atau bulan tagihan. --}}
<div class="d-flex flex-wrap align-items-center gap-2 mb-3 d-print-none">
    <div class="btn-group" role="group" aria-label="Dasar bulan">
        @foreach(PM::BASES as $value => $label)
            <a href="{{ route('billings.payment-matrix', ['basis' => $value] + $query) }}" class="btn btn-sm {{ $matrix['basis'] === $value ? 'btn-primary' : 'btn-outline-primary' }}" @if($matrix['basis'] === $value) aria-current="true" @endif>{{ $label }}</a>
        @endforeach
    </div>
    <span class="small text-muted">{{ $byPayment
        ? 'Angka = uang yang diterima di bulan itu, termasuk untuk tagihan bulan lain. Untuk mencocokkan keuangan.'
        : 'Angka = uang yang membayar tagihan bulan itu, kapan pun diterimanya.' }}</span>
</div>

<x-filter :action="route('billings.payment-matrix')">
    <input type="hidden" name="basis" value="{{ $matrix['basis'] }}">
    <div class="col-6 col-md-2">
        <label for="pm-year" class="form-label">Tahun</label>
        <select id="pm-year" name="year" class="form-select">
            @foreach($options['years'] as $y)
                <option value="{{ $y }}" @selected($y == $year)>{{ $y }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-6 col-md-2">
        <label for="pm-village" class="form-label">Desa</label>
        <select id="pm-village" name="village" class="form-select">
            <option value="">Semua desa</option>
            @foreach($options['villages'] as $village)
                <option value="{{ $village }}" @selected($filters['village'] === $village)>{{ $village }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-6 col-md-2">
        <label for="pm-package" class="form-label">Paket</label>
        <select id="pm-package" name="package_id" class="form-select">
            <option value="">Semua paket</option>
            @foreach($options['packages'] as $package)
                <option value="{{ $package->id }}" @selected((int) $filters['package_id'] === $package->id)>{{ $package->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-6 col-md-2">
        <label for="pm-status" class="form-label">Pembayaran</label>
        <select id="pm-status" name="status" class="form-select">
            <option value="">Semua</option>
            @foreach(PM::STATUS_FILTERS as $value => $label)
                <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-6 col-md-2">
        <label for="pm-service-status" class="form-label">Layanan</label>
        <select id="pm-service-status" name="service_status" class="form-select">
            <option value="">Aktif & lainnya</option>
            @foreach(['active' => 'Aktif', 'suspended' => 'Suspend', 'terminated' => 'Putus'] as $value => $label)
                <option value="{{ $value }}" @selected($filters['service_status'] === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <x-form.search label="Cari" placeholder="Nama / kode" col="col-6 col-md-2" />
</x-filter>

{{-- Judul khusus cetak. --}}
<div class="d-none d-print-block mb-2">
    <h4 class="mb-0">Rekap Bayar Tahunan</h4>
    <div class="small">{{ $describe }} · Nominal dalam ribuan rupiah · Dicetak {{ now()->translatedFormat('d M Y H:i') }} oleh {{ auth()->user()->name }}</div>
</div>

<div class="pm-legend mb-3 small" aria-label="Keterangan warna">
    <span><span class="pm-swatch pm-paid">150</span> {{ $byPayment ? 'uang diterima bulan itu' : 'lunas (nominal dibayar)' }}</span>
    <span><span class="pm-swatch pm-unpaid"></span> belum lunas</span>
    <span><span class="pm-swatch pm-unpaid pm-overdue"></span> lewat jatuh tempo</span>
    <span><span class="pm-swatch pm-partial">50</span> dibayar sebagian</span>
    <span><span class="pm-swatch pm-deposit">lunas</span> {{ $byPayment ? 'uangnya diterima di bulan lain' : 'dari deposit (bayar di muka / kelebihan bulan lalu)' }}</span>
    <span><span class="pm-swatch pm-comp-mark">komp</span> ada kompensasi</span>
    <span><span class="pm-swatch pm-none">–</span> belum ada tagihan</span>
    <span class="text-muted">Nominal dalam ribuan rupiah (150 = Rp150.000).</span>
</div>

<div class="card">
    <div class="card-header d-flex flex-wrap gap-3 justify-content-between align-items-center py-3 d-print-none">
        <span><strong>{{ $rows->count() }}</strong> layanan · {{ $describe }}</span>
        <span>Total belum lunas: <strong class="text-danger">Rp{{ number_format($rows->sum('outstanding'), 0, ',', '.') }}</strong></span>
    </div>

    @if($rows->isEmpty())
        <x-empty text="Tidak ada pelanggan untuk filter ini." />
    @else
    <div class="table-responsive pm-wrap">
        <table class="table table-sm table-bordered pm-table mb-0">
            <caption class="visually-hidden">Status bayar per pelanggan per bulan, tahun {{ $year }}</caption>
            <thead>
                <tr>
                    <th scope="col" class="pm-no">No</th>
                    <th scope="col" class="pm-village">Desa</th>
                    <th scope="col" class="pm-name">Nama</th>
                    @foreach($months as $m)
                        <th scope="col" class="pm-month">{{ $monthNames[$m] }}</th>
                    @endforeach
                    <th scope="col" class="pm-pkg">Paket</th>
                    <th scope="col" class="pm-money">Nominal</th>
                    <th scope="col" class="pm-money">Sisa</th>
                </tr>
            </thead>
            <tbody>
                @php $no = 0; @endphp
                @foreach($grouped as $village => $groupRows)
                    @if(! $filters['village'] && $grouped->count() > 1)
                        <tr class="pm-group">
                            <th scope="rowgroup" colspan="{{ count($months) + 6 }}">
                                {{ $village }} <span class="fw-normal text-muted">· {{ $groupRows->count() }} layanan
                                @if($groupRows->sum('outstanding') > 0) · belum lunas Rp{{ number_format($groupRows->sum('outstanding'), 0, ',', '.') }}@endif</span>
                            </th>
                        </tr>
                    @endif
                    @foreach($groupRows as $row)
                        @php $no++; @endphp
                        <tr>
                            <td class="pm-no">{{ $no }}</td>
                            <td class="pm-village">{{ $row['village'] }}</td>
                            <th scope="row" class="pm-name">
                                {{ $row['customer']?->fieldName() }}
                                <span class="pm-code">@if($row['customer']?->alias)KTP: {{ $row['customer']->name }} · @endif{{ $row['customer']?->customer_code }}@if($row['service']->status !== 'active') · {{ $row['service']->status === 'suspended' ? 'suspend' : ($row['service']->status === 'terminated' ? 'putus' : $row['service']->status) }}@endif</span>
                            </th>
                            @foreach($months as $m)
                                @php
                                    $c = $row['cells'][$m];
                                    $state = $c['state'];
                                    $title = match ($state) {
                                        'none' => 'Belum ada tagihan',
                                        'cancelled' => 'Tagihan dibatalkan',
                                        default => implode(', ', $c['invoices']).' · tagihan Rp'.number_format($c['total'], 0, ',', '.')
                                            .($c['cash'] > 0 ? ' · dibayar Rp'.number_format($c['cash'], 0, ',', '.') : '')
                                            .($c['before'] > 0 ? ' (sebelum migrasi Rp'.number_format($c['before'], 0, ',', '.').')' : '')
                                            .($c['deposit'] > 0 ? ' · dari deposit Rp'.number_format($c['deposit'], 0, ',', '.') : '')
                                            .($c['comp'] > 0 ? ' · kompensasi Rp'.number_format($c['comp'], 0, ',', '.') : '')
                                            .($c['outstanding'] > 0 ? ' · sisa Rp'.number_format($c['outstanding'], 0, ',', '.') : '')
                                            .($c['overdue'] ? ' · lewat jatuh tempo' : '')
                                            .($c['opening'] ? ' · tagihan migrasi' : '')
                                            .($c['paid_on'] ? ' · lunas '.\Carbon\Carbon::parse($c['paid_on'])->translatedFormat('d M Y') : ''),
                                    };
                                    if ($byPayment) {
                                        $title = 'Diterima bulan ini Rp'.number_format($c['received'], 0, ',', '.')
                                            .($c['held'] > 0 ? ' · tunai belum diterima admin Rp'.number_format($c['held'], 0, ',', '.') : '').' · Tagihan bulan ini: '.$title;
                                    }
                                    $classes = 'pm-cell pm-'.($byPayment && $state === 'paid' && $c['received'] == 0 ? 'deposit' : $state).(($c['overdue'] ?? false) ? ' pm-overdue' : '').(($c['comp'] ?? 0) > 0 ? ' pm-has-comp' : '');
                                @endphp
                                <td class="{{ $classes }}" title="{{ $title }}">
                                    @if($canOpen && isset($c['billing_id']))<a href="{{ route('billings.show', $c['billing_id']) }}" class="pm-link" aria-label="{{ $monthNames[$m] }}: {{ $title }}">@endif
                                    @if($byPayment && ($c['received'] != 0 || $c['held'] > 0 || in_array($state, ['paid', 'partial'], true)))
                                        @if($c['received'] != 0)<span class="pm-paid">{{ PM::thousands($c['received']) }}</span>@elseif($state === 'paid') lunas @endif
                                        @if($state === 'partial')<small>sisa {{ PM::thousands($c['outstanding']) }}</small>@elseif($state === 'unpaid')<small class="text-danger">belum lunas</small>@endif
                                        @if($c['held'] > 0)<small class="text-warning">+{{ PM::thousands($c['held']) }} belum diterima</small>@endif
                                    @else
                                    @switch($state)
                                        @case('paid') {{ PM::thousands($c['cash']) }}@if($c['deposit'] > 0)<small>+dep</small>@endif @break
                                        @case('deposit') lunas @break
                                        @case('compensated') komp @break
                                        @case('partial') {{ PM::thousands($c['cash'] + $c['deposit']) }}<small>sisa {{ PM::thousands($c['outstanding']) }}</small> @break
                                        @case('cancelled') <span class="text-muted">batal</span> @break
                                        @case('none') <span class="pm-dash">–</span> @break
                                        @default <span class="visually-hidden">belum lunas</span>
                                    @endswitch
                                    @endif
                                    @if(($c['comp'] ?? 0) > 0 && $state !== 'compensated')<small class="pm-comp">komp</small>@endif
                                    @if($canOpen && isset($c['billing_id']))</a>@endif
                                </td>
                            @endforeach
                            <td class="pm-pkg">{{ $row['package'] }}</td>
                            <td class="pm-money">{{ PM::thousands($row['monthly_price']) }}</td>
                            <td class="pm-money {{ $row['outstanding'] > 0 ? 'text-danger fw-semibold' : 'text-muted' }}">
                                {{ $row['outstanding'] > 0 ? PM::thousands($row['outstanding']) : '0' }}
                            </td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th scope="row" colspan="3" class="text-end">{{ $byPayment ? 'Uang diterima' : 'Terbayar' }}</th>
                    @foreach($months as $m)<td class="pm-month">{{ PM::thousands($matrix['totals'][$m]['received']) }}</td>@endforeach
                    <td colspan="3"></td>
                </tr>
                <tr>
                    <th scope="row" colspan="3" class="text-end">Belum lunas (pelanggan)</th>
                    @foreach($months as $m)<td class="pm-month {{ $matrix['totals'][$m]['unpaid_count'] ? 'text-danger' : '' }}">{{ $matrix['totals'][$m]['unpaid_count'] }}</td>@endforeach
                    <td colspan="2"></td>
                    <td class="pm-money text-danger">{{ PM::thousands($rows->sum('outstanding')) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
    @endif
</div>

@endsection

@push('styles')
<style>
    .pm-wrap { max-height: 75vh; position: relative; } /* relative: teks visually-hidden di sel tidak melebarkan halaman */
    .pm-table { font-size: .8125rem; white-space: nowrap; }
    .pm-table thead th { position: sticky; top: 0; z-index: 2; background: #fff7c2; color: #384551; text-align: center; vertical-align: middle; text-transform: none; font-size: .8125rem; letter-spacing: 0; }
    .pm-table thead th.pm-pkg, .pm-table thead th.pm-money { background: #c7f3ff; }
    .pm-table td, .pm-table th { padding: .3rem .45rem; vertical-align: middle; }
    .pm-no { width: 2.5rem; text-align: center; color: #8592a3; }
    .pm-table .pm-name { font-weight: 500; min-width: 10rem; text-transform: none; letter-spacing: 0; font-size: .8125rem; color: #384551; }
    .pm-name .pm-code { display: block; font-size: .7rem; font-weight: 400; color: #8592a3; }
    .pm-month, .pm-cell { text-align: center; min-width: 3.4rem; }
    .pm-table .pm-pkg { text-align: center; --bs-table-bg: #effbff; font-weight: 600; }
    .pm-table .pm-money { text-align: right; font-weight: 600; --bs-table-bg: #effbff; }
    .pm-table .pm-group th { --bs-table-bg: #f5f5f9; font-weight: 600; text-align: left; text-transform: none; letter-spacing: 0; font-size: .8125rem; }
    .pm-cell small { display: block; font-size: .65rem; line-height: 1.1; }
    .pm-link { color: inherit; text-decoration: none; display: block; }
    .pm-link:hover { text-decoration: underline; }
    .pm-paid { color: #2b7a0b; font-weight: 600; }
    .pm-table .pm-deposit { --bs-table-bg: #e7f0ff; color: #2357c5; font-style: italic; }
    .pm-table .pm-partial { --bs-table-bg: #fff2d6; color: #b56b00; font-weight: 600; }
    
    .pm-table .pm-overdue { --bs-table-bg: #ffe5e0; }
    .pm-table .pm-compensated { --bs-table-bg: #f1e8ff; color: #7a3fd1; font-style: italic; }
    .pm-table td.pm-has-comp { border-bottom: 3px solid #a370f7; }
    .pm-comp { color: #7a3fd1; }
    .pm-table .pm-none { color: #c2c7ce; --bs-table-bg: #fafafa; }
    .pm-table .pm-cancelled { --bs-table-bg: #fafafa; }
    .pm-table tfoot td, .pm-table tfoot th { --bs-table-bg: #f5f5f9; font-weight: 600; text-transform: none; letter-spacing: 0; font-size: .8125rem; }
    .pm-legend { display: flex; flex-wrap: wrap; gap: .4rem 1rem; align-items: center; }
    .pm-legend .pm-deposit { background: #e7f0ff; } .pm-legend .pm-partial { background: #fff2d6; } .pm-legend .pm-overdue { background: #ffe5e0; } .pm-legend .pm-none { background: #fafafa; }
    .pm-swatch { display: inline-block; min-width: 2.6rem; padding: 0 .3rem; margin-right: .2rem; border: 1px solid #d9dee3; text-align: center; border-radius: .2rem; }
    .pm-swatch.pm-comp-mark { color: #7a3fd1; box-shadow: inset 0 -3px 0 #a370f7; }

    @media print {
        @page { size: A4 landscape; margin: 8mm; }
        .pm-legend { font-size: 8pt; }
        .pm-wrap { max-height: none; overflow: visible !important; }
        .pm-table { font-size: 7.5pt; }
        .pm-table td, .pm-table th { padding: 1px 3px; border-color: #999 !important; }
        .pm-table thead { display: table-header-group; }
        .pm-table thead th { position: static; }
        .pm-table tr { break-inside: avoid; }
        .pm-name { min-width: 0; }
        .pm-month, .pm-cell { min-width: 0; }
        .pm-table, .pm-legend { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .card-header { display: none !important; }
    }
</style>
@endpush
