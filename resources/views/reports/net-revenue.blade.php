@extends('layouts.app')

@section('title', 'Pendapatan Bersih')

@section('content')
@php($monthLabel = \Carbon\Carbon::createFromFormat('!Y-m', $month)->translatedFormat('F Y'))
@php($villageName = $village === null ? null : ($villages[$village] ?? $village))
@php($extra = array_keys(array_filter(['lainnya' => $total['lainnya'], 'migrasi' => $total['migrasi']])))
@php($minus = fn ($v) => $v > 0 ? '−Rp '.number_format($v, 0, ',', '.') : '-')
@php($signed = fn ($v) => ($v < 0 ? '−' : '').'Rp '.number_format(abs($v), 0, ',', '.'))

<x-page-header title="Pendapatan Bersih"
               subtitle="Uang yang benar-benar diterima, menurut tanggal terimanya. Pembayaran tunggakan bulan lama ikut bulan saat dibayar.">
    <x-slot:actions>
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()">
            <i class="bx bx-printer me-1" aria-hidden="true"></i>Cetak
        </button>
    </x-slot:actions>
</x-page-header>

@include('collection.partials.select2')
<x-filter :action="route('reports.net-revenue')" :live="false">
    <div class="col-sm-6 col-lg-3">
        <label for="filter-month" class="form-label">Bulan</label>
        <input id="filter-month" type="month" name="bulan" class="form-control" value="{{ $month }}">
    </div>
    <div class="col-sm-6 col-lg-4">
        <label for="filter-village" class="form-label">Desa</label>
        <select id="filter-village" name="desa" class="form-select js-select2" data-placeholder="Semua desa">
            <option value=""></option>
            @foreach($villages as $key => $name)
                <option value="{{ $key }}" @selected($village === (string) $key)>{{ $name }}</option>
            @endforeach
        </select>
    </div>
</x-filter>

<h2 class="h5 mb-3">{{ $monthLabel }} · {{ $villageName ?? 'Semua desa' }}</h2>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3"><x-stat label="Pendapatan bersih" :value="$signed($total['bersih'])" icon="bx-wallet" color="success" /></div>
    <div class="col-6 col-xl-3"><x-stat label="Uang masuk" :value="$total['masuk']" money icon="bx-down-arrow-circle" color="primary" /></div>
    <div class="col-6 col-xl-3"><x-stat label="Potongan" :value="$total['biaya'] + $total['refund'] + $total['revenue_share']" money icon="bx-up-arrow-circle" color="danger"
        hint="Biaya Duitku, refund, revenue share" /></div>
    <div class="col-6 col-xl-3"><x-stat label="Tunai belum diterima admin" :value="$total['belum_diterima']" money icon="bx-time" color="warning"
        hint="Belum dihitung" /></div>
</div>

<x-card :title="$village === null ? 'Per desa' : 'Rincian'" class="mb-4">
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <caption class="visually-hidden">Pendapatan bersih {{ $monthLabel }} per desa</caption>
            <thead>
                <tr>
                    <th scope="col">Desa</th>
                    <th scope="col" class="text-end">Tunai</th>
                    <th scope="col" class="text-end">Transfer</th>
                    <th scope="col" class="text-end">Duitku</th>
                    @if($total['lainnya'])<th scope="col" class="text-end">Lainnya</th>@endif
                    @if($total['migrasi'])<th scope="col" class="text-end">Sebelum migrasi</th>@endif
                    <th scope="col" class="text-end">Biaya Duitku</th>
                    <th scope="col" class="text-end">Refund</th>
                    <th scope="col" class="text-end">Revenue share</th>
                    <th scope="col" class="text-end">Bersih</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                    <tr>
                        <td>
                            @if($village === null)
                                <a href="{{ route('reports.net-revenue', ['bulan' => $month, 'desa' => $row['key']]) }}">{{ $row['name'] }}</a>
                            @else
                                {{ $row['name'] }}
                            @endif
                        </td>
                        @foreach(['tunai', 'transfer', 'duitku', ...$extra] as $column)
                            <td class="text-end text-nowrap">{{ $row[$column] ? $signed($row[$column]) : '-' }}</td>
                        @endforeach
                        @foreach(['biaya', 'refund', 'revenue_share'] as $column)
                            <td class="text-end text-nowrap {{ $row[$column] > 0 ? 'text-danger' : '' }}">{{ $minus($row[$column]) }}</td>
                        @endforeach
                        <td class="text-end text-nowrap fw-semibold">{{ $signed($row['bersih']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="10"><x-empty text="Tidak ada uang masuk atau keluar di bulan ini." /></td></tr>
                @endforelse
            </tbody>
            @if($rows->count() > 1)
                <tfoot>
                    <tr class="fw-semibold">
                        <th scope="row">Total</th>
                        @foreach(['tunai', 'transfer', 'duitku', ...$extra] as $column)
                            <td class="text-end text-nowrap">{{ $total[$column] ? $signed($total[$column]) : '-' }}</td>
                        @endforeach
                        @foreach(['biaya', 'refund', 'revenue_share'] as $column)
                            <td class="text-end text-nowrap">{{ $minus($total[$column]) }}</td>
                        @endforeach
                        <td class="text-end text-nowrap">{{ $signed($total['bersih']) }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
    @if($total['migrasi'])
        <p class="small text-muted mt-3 mb-0"><strong>Sebelum migrasi</strong> diambil dari kolom “Dibayar sebelum migrasi”, dihitung di bulan tagihannya. Tidak ada di mutasi web dan web finance.</p>
    @endif
    @if($village === null && $rows->isNotEmpty())
        <p class="small text-muted mt-3 mb-0 d-print-none">Klik nama desa untuk melihat transaksinya satu per satu.</p>
    @endif
</x-card>

@if($transactions !== null)
    <x-card title="Transaksi" :subtitle="$transactions->count().' transaksi, untuk dicocokkan dengan mutasi bank dan catatan kas'">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <caption class="visually-hidden">Transaksi {{ $monthLabel }} {{ $villageName }}</caption>
                <thead>
                    <tr>
                        <th scope="col">Tanggal</th>
                        <th scope="col">Pelanggan</th>
                        <th scope="col">Keterangan</th>
                        <th scope="col">Metode & rekening</th>
                        <th scope="col" class="text-end">Masuk</th>
                        <th scope="col" class="text-end">Potongan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($transactions as $t)
                        @php($who = $t['keluar'] ? $t['penerima'] : $t['pelanggan'])
                        @php($account = $t['keluar'] ? $t['rekening_sumber'] : $t['rekening_tujuan'])
                        <tr>
                            <td class="text-nowrap">{{ $t['tanggal_bayar'] ? \Carbon\Carbon::parse($t['tanggal_bayar'])->format('d/m/Y') : '-' }}</td>
                            <td>
                                @if($who['id'])<a href="{{ route('customers.billing-history', $who['id']) }}">{{ $who['nama'] ?? '-' }}</a>@else{{ $who['nama'] ?? '-' }}@endif
                                @if($who['jenis'] === 'mitra')<span class="badge bg-label-info">Mitra</span>@endif
                            </td>
                            <td class="small">
                                {{ ['sebelum_migrasi' => 'Dibayar sebelum migrasi', 'pembayaran' => 'Pembayaran', 'deposit' => 'Deposit / kelebihan bayar', 'duitku' => 'Pembayaran online', 'refund_deposit' => 'Refund deposit', 'refund_layanan' => 'Refund layanan', 'revenue_share' => 'Revenue share'][$t['jenis']] ?? $t['jenis'] }}
                                {{ $t['tagihan']['nomor'] ?? $t['nomor'] ?? '' }}
                            </td>
                            <td class="small">
                                {{ ucfirst((string) ($t['metode'] ?? '-')) }}@if($account) · {{ $account['nama'] }}@endif
                                @if(! $t['keluar'] && $t['metode'] === 'transfer' && ! $t['diverifikasi'])<span class="badge bg-label-warning">Belum diverifikasi</span>@endif
                            </td>
                            <td class="text-end text-nowrap">{{ $t['keluar'] ? '-' : $signed($t['jumlah']) }}</td>
                            <td class="text-end text-nowrap text-danger">{{ $minus($t['keluar'] ? $t['jumlah'] : (isset($t['jumlah_bersih']) ? $t['jumlah'] - $t['jumlah_bersih'] : 0)) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-empty text="Tidak ada transaksi desa ini di bulan terpilih." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>
@endif
@endsection
