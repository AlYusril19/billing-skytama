@extends('layouts.app')

@section('title', 'Laporan Kas')

@php($rp = fn ($v) => 'Rp'.number_format((float) $v, 0, ',', '.'))

@section('content')

<x-page-header title="Laporan Kas"
               :subtitle="($full ? 'Pembayaran tunai loket kasir · ' : 'Transaksi Anda · ').$date->translatedFormat('l, d F Y')">
    <x-slot:actions>
        @can('cashier.operate')
        <a href="{{ route('cashier.index') }}" class="btn btn-primary">
            <i class="bx bx-plus me-1" aria-hidden="true"></i>Transaksi Baru
        </a>
        @endcan
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()">
            <i class="bx bx-printer me-1" aria-hidden="true"></i>Cetak
        </button>
    </x-slot:actions>
</x-page-header>

@if($full)
<x-filter :action="route('cashier.report')">
    <div class="col-6 col-md-3">
        <label for="filter-date" class="form-label">Tanggal</label>
        <input type="date" id="filter-date" name="tanggal" class="form-control" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}">
    </div>
    <div class="col-6 col-md-3">
        <label for="filter-cashier" class="form-label">Kasir</label>
        <select id="filter-cashier" name="kasir" class="form-select">
            <option value="">Semua kasir</option>
            @foreach($cashiers as $c)<option value="{{ $c->id }}" @selected($cashierId === $c->id)>{{ $c->name }}</option>@endforeach
        </select>
    </div>
</x-filter>
@endif

<div class="d-none d-print-block mb-3">
    <h4 class="mb-0">Laporan Kas Loket</h4>
    <div class="small">{{ $date->translatedFormat('l, d F Y') }}@if($cashierId) · Kasir {{ $receipts->first()?->cashier?->name ?? auth()->user()->name }}@endif · Dicetak {{ now()->format('d/m/Y H:i') }} oleh {{ auth()->user()->name }}</div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3"><x-stat label="Uang tunai masuk laci" :value="$summary['cash_kept']" money icon="bx-wallet" color="success" hint="Dibayar ke tagihan + titipan deposit" /></div>
    <div class="col-6 col-xl-3"><x-stat label="Dibayar ke tagihan" :value="$summary['total_paid']" money icon="bx-receipt" color="primary" :hint="$summary['bills'].' tagihan'" /></div>
    <div class="col-6 col-xl-3"><x-stat label="Titipan deposit" :value="$summary['deposit']" money icon="bx-coin-stack" color="info" /></div>
    <div class="col-6 col-xl-3"><x-stat label="Transaksi" :value="$summary['count']" icon="bx-user-check" :hint="$summary['customers'].' pelanggan'" /></div>
</div>

@if($full && $byCashier->count() > 1)
<x-card title="Per kasir" class="mb-4">
    <x-table>
        <caption class="visually-hidden">Ringkasan per kasir</caption>
        <thead><tr><th scope="col">Kasir</th><th scope="col" class="text-end">Transaksi</th><th scope="col" class="text-end">Ke tagihan</th><th scope="col" class="text-end">Deposit</th><th scope="col" class="text-end">Uang di laci</th></tr></thead>
        <tbody>
            @foreach($byCashier as $row)
                <tr><td class="fw-semibold">{{ $row['name'] }}</td><td class="text-end">{{ $row['count'] }}</td><td class="text-end">{{ $rp($row['total_paid']) }}</td><td class="text-end">{{ $rp($row['deposit']) }}</td><td class="text-end fw-semibold">{{ $rp($row['cash_kept']) }}</td></tr>
            @endforeach
        </tbody>
    </x-table>
</x-card>
@endif

<x-card title="Riwayat transaksi">
    @if($receipts->isEmpty())
        <x-empty text="Belum ada transaksi pada tanggal ini." />
    @else
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <caption class="visually-hidden">Riwayat transaksi kasir</caption>
            <thead>
                <tr>
                    <th scope="col">Jam</th>
                    <th scope="col">No. Kwitansi</th>
                    <th scope="col">Pelanggan</th>
                    <th scope="col">Rincian</th>
                    @if($full)<th scope="col">Kasir</th>@endif
                    <th scope="col" class="text-end">Diterima</th>
                    <th scope="col" class="text-end">Kembali</th>
                    <th scope="col" class="text-end">Masuk laci</th>
                    <th scope="col" class="text-end d-print-none">Kwitansi</th>
                </tr>
            </thead>
            <tbody>
                @foreach($receipts as $r)
                    <tr @class(['text-muted' => $r->isCancelled()])>
                        <td class="text-nowrap">{{ $r->received_at->format('H:i') }}</td>
                        <td class="small">{{ $r->receipt_number }}
                            @if($r->isCancelled())<span class="badge bg-label-danger">Dibatalkan</span><small class="d-block">Tidak dihitung di total. {{ $r->cancel_reason }}</small>@endif</td>
                        <td><x-customer-name :customer="$r->customer" /><small class="d-block text-muted">{{ $r->customer?->customer_code }}</small></td>
                        <td class="small">
                            @foreach($r->items as $item)
                                <div>{{ $item['period'] }}: {{ $rp($item['amount']) }}@unless($item['paid_off']) <span class="badge bg-label-warning">sisa {{ $rp($item['outstanding_after']) }}</span>@endunless</div>
                            @endforeach
                            @if((float) $r->deposit_amount > 0)<div class="text-primary">Deposit: {{ $rp($r->deposit_amount) }}</div>@endif
                            @if($r->notes)<div class="text-muted fst-italic">{{ $r->notes }}</div>@endif
                        </td>
                        @if($full)<td class="small">{{ $r->cashier?->name }}</td>@endif
                        <td class="text-end">{{ $rp($r->cash_received) }}</td>
                        <td class="text-end text-muted">{{ $rp($r->change_amount) }}</td>
                        <td class="text-end fw-semibold">{{ $rp($r->cashKept()) }}</td>
                        <td class="text-end d-print-none text-nowrap">
                            <a href="{{ route('cashier.receipt', $r) }}" class="btn btn-sm btn-icon btn-outline-secondary" title="Lihat kwitansi" aria-label="Lihat kwitansi {{ $r->receipt_number }}"><i class="bx bx-show" aria-hidden="true"></i></a>
                            <a href="{{ route('cashier.receipt', [$r, 'ulang' => 1]) }}" class="btn btn-sm btn-icon btn-outline-primary" title="Cetak ulang" aria-label="Cetak ulang {{ $r->receipt_number }}"><i class="bx bx-printer" aria-hidden="true"></i></a>
                            @unless($r->isCancelled())
                                @include('payment-cancellations._button', ['jenis' => 'kasir', 'id' => $r->id])
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr class="fw-semibold">
                    <td colspan="{{ $full ? 5 : 4 }}" class="text-end">Total</td>
                    <td class="text-end">{{ $rp($summary['cash_received']) }}</td>
                    <td class="text-end">{{ $rp($summary['change']) }}</td>
                    <td class="text-end">{{ $rp($summary['cash_kept']) }}</td>
                    <td class="d-print-none"></td>
                </tr>
            </tfoot>
        </table>
    </div>
    @endif
</x-card>

@unless($full)
<p class="text-muted small mt-3">Hitung uang di laci dan cocokkan dengan <strong>Uang tunai masuk laci</strong> di atas sebelum menyerahkan ke admin.</p>
@endunless

@endsection
