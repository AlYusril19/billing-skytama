@extends('layouts.app')

@section('title', 'Laporan Pembayaran')

@section('content')

<x-page-header title="Laporan Pembayaran"
               subtitle="{{ request('start_date') || request('end_date')
                    ? 'Periode '.(request('start_date') ? \Carbon\Carbon::parse(request('start_date'))->translatedFormat('d M Y') : 'awal').' s/d '.(request('end_date') ? \Carbon\Carbon::parse(request('end_date'))->translatedFormat('d M Y') : 'sekarang')
                    : 'Semua pembayaran yang tercatat' }}">
    <x-slot:actions>
        <a href="{{ route('payments.report', ['start_date' => now()->startOfMonth()->toDateString(), 'end_date' => now()->toDateString()]) }}" class="btn btn-outline-primary">Bulan ini</a>
        <a href="{{ route('payments.report', ['start_date' => now()->toDateString(), 'end_date' => now()->toDateString()]) }}" class="btn btn-outline-primary">Hari ini</a>
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()">
            <i class="bx bx-printer me-1" aria-hidden="true"></i>Cetak
        </button>
    </x-slot:actions>
</x-page-header>

<x-filter :action="route('payments.report')">
    <div class="col-md-3">
        <label for="filter-start" class="form-label">Dari tanggal</label>
        <input id="filter-start" type="date" name="start_date" class="form-control" value="{{ request('start_date') }}">
    </div>
    <div class="col-md-3">
        <label for="filter-end" class="form-label">Sampai tanggal</label>
        <input id="filter-end" type="date" name="end_date" class="form-control" value="{{ request('end_date') }}">
    </div>
    <div class="col-md-3">
        <label for="filter-method" class="form-label">Metode</label>
        <select id="filter-method" name="payment_method" class="form-select">
            <option value="">Semua metode</option>
            @foreach($methods as $value => $label)
                <option value="{{ $value }}" @selected(request('payment_method') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-3">
        @include('billings._period-options')
    </div>
    <x-form.search label="Cari" placeholder="Invoice, pelanggan, atau no. layanan" col="col-md-6" />
</x-filter>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Total Diterima" :value="$totalAmount" money icon="bx-wallet" color="success"
                hint="{{ number_format($totalTransactions, 0, ',', '.') }} transaksi" />
    </div>
    @foreach($byMethod as $row)
        <div class="col-sm-6 col-xl-3">
            <x-stat :label="$row['label']" :value="$row['total']" money icon="bx-money" color="info"
                    hint="{{ number_format($row['transactions'], 0, ',', '.') }} transaksi" />
        </div>
    @endforeach
</div>

<x-table>
    <caption class="visually-hidden">Daftar pembayaran</caption>
    <thead>
        <tr>
            <th scope="col">Tanggal</th>
            <th scope="col">Pelanggan</th>
            <th scope="col">Invoice</th>
            <th scope="col">Metode</th>
            <th scope="col">Referensi</th>
            <th scope="col">Dicatat oleh</th>
            <th scope="col" class="text-end">Nominal</th>
        </tr>
    </thead>
    <tbody>
        @forelse($payments as $payment)
            <tr>
                <td class="text-nowrap">{{ $payment->payment_date->format('d/m/Y') }}</td>
                <td>
                    {{ $payment->billing?->customer_name ?? '-' }}
                    <small class="text-muted d-block">{{ $payment->billing?->service_number }}</small>
                </td>
                <td>
                    @if($payment->billing)
                        <a href="{{ route('billings.show', $payment->billing) }}">{{ $payment->billing->invoice_number }}</a>
                    @endif
                </td>
                <td>{{ $payment->methodLabel() }}</td>
                <td>{{ $payment->reference_number ?: '-' }}</td>
                <td>{{ $payment->creator?->name ?? '-' }}</td>
                <td class="text-end text-nowrap fw-semibold">@rupiah($payment->amount)</td>
            </tr>
        @empty
            <tr>
                <td colspan="7">
                    <x-empty text="Tidak ada pembayaran pada filter ini." />
                </td>
            </tr>
        @endforelse
    </tbody>
    @if($payments->isNotEmpty())
        <tfoot>
            <tr>
                <th scope="row" colspan="6" class="text-end">Total (semua halaman)</th>
                <th class="text-end text-nowrap">@rupiah($totalAmount)</th>
            </tr>
        </tfoot>
    @endif
</x-table>

<div class="mt-3 d-print-none">
    {{ $payments->links() }}
</div>

@endsection
