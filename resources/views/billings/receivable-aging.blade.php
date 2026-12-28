@extends('layouts.app')

@section('title', 'Umur Piutang')

@php
    $bucketColors = ['current' => 'info', '1_7' => 'warning', '8_30' => 'warning', '31_60' => 'danger', 'over_60' => 'danger'];
    $activeBucket = request('bucket');
    $grandTotal = collect($aging)->sum('amount');
@endphp

@section('content')

<x-page-header title="Umur Piutang" subtitle="Sisa tagihan dikelompokkan berdasarkan lama lewat jatuh tempo">
    <x-slot:actions>
        <a href="{{ route('billings.receivables') }}" class="btn btn-outline-primary">
            <i class="bx bx-wallet me-1" aria-hidden="true"></i>Daftar Piutang
        </a>
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()">
            <i class="bx bx-printer me-1" aria-hidden="true"></i>Cetak
        </button>
    </x-slot:actions>
</x-page-header>

@include('payments._receipt-alert')

<x-filter :action="route('billings.receivable-aging')">
    <div class="col-md-4">
        @include('billings._period-options')
    </div>
    <x-form.search label="Cari" placeholder="Invoice, pelanggan, layanan" col="col-md-5" />
    @if($activeBucket)
        <input type="hidden" name="bucket" value="{{ $activeBucket }}">
    @endif
</x-filter>

<nav aria-label="Kelompok umur piutang" class="row g-3 mb-4">
    @foreach($aging as $key => $bucket)
        @php($isActive = $activeBucket === $key)
        <div class="col-6 col-md-4 col-xl">
            <a href="{{ route('billings.receivable-aging', array_filter(request()->only('billing_period_id', 'search')) + ($isActive ? [] : ['bucket' => $key])) }}"
               class="card h-100 text-body {{ $isActive ? 'border border-2 border-primary' : '' }}"
               @if($isActive) aria-current="true" @endif>
                <div class="card-body">
                    <span class="badge bg-label-{{ $bucketColors[$key] ?? 'secondary' }} mb-2">{{ $bucket['label'] }}</span>
                    <p class="h5 mb-0 text-nowrap">@rupiah($bucket['amount'])</p>
                    <small class="text-muted">
                        {{ $bucket['count'] }} billing
                        @if($grandTotal > 0) · {{ round($bucket['amount'] / $grandTotal * 100) }}%@endif
                    </small>
                </div>
            </a>
        </div>
    @endforeach
</nav>

@if($activeBucket && isset($aging[$activeBucket]))
    <p class="mb-3">
        Menampilkan kelompok <strong>{{ $aging[$activeBucket]['label'] }}</strong>.
        <a href="{{ route('billings.receivable-aging', array_filter(request()->only('billing_period_id', 'search'))) }}">Tampilkan semua</a>
    </p>
@endif

<x-table>
    <caption class="visually-hidden">Detail umur piutang</caption>
    <thead>
        <tr>
            <th scope="col">Pelanggan</th>
            <th scope="col">Invoice</th>
            <th scope="col">Jatuh Tempo</th>
            <th scope="col">Umur</th>
            <th scope="col" class="text-end">Sisa</th>
            <th scope="col" class="text-end d-print-none">Aksi</th>
        </tr>
    </thead>
    <tbody>
        @forelse($billings as $billing)
            <tr>
                <td>
                    {{ $billing->customer_name }}
                    <small class="text-muted d-block">{{ $billing->service_number }}</small>
                </td>
                <td><a href="{{ route('billings.show', $billing) }}">{{ $billing->invoice_number }}</a></td>
                <td class="text-nowrap">{{ $billing->due_date->format('d/m/Y') }}</td>
                <td>
                    <span class="badge bg-label-{{ $bucketColors[$billing->aging_bucket] ?? 'secondary' }}">
                        {{ $billing->aging_days > 0 ? $billing->aging_days.' hari' : $aging[$billing->aging_bucket]['label'] }}
                    </span>
                </td>
                <td class="text-end text-nowrap fw-semibold">@rupiah($billing->outstanding_amount)</td>
                <td class="text-end d-print-none">
                    @can('payments.create')
                    <a href="{{ route('billings.payments.create', $billing) }}" class="btn btn-sm btn-success">
                        Bayar<span class="visually-hidden"> {{ $billing->invoice_number }}</span>
                    </a>
                    @endcan
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6">
                    <x-empty text="Tidak ada piutang pada filter ini." />
                </td>
            </tr>
        @endforelse
    </tbody>
    @if($billings->isNotEmpty())
        <tfoot>
            <tr>
                <th scope="row" colspan="4" class="text-end">Total ({{ number_format($billings->total(), 0, ',', '.') }} tagihan)</th>
                <th class="text-end text-nowrap">@rupiah($listTotal)</th>
                <th class="d-print-none"></th>
            </tr>
        </tfoot>
    @endif
</x-table>

<div class="mt-3 d-print-none">
    {{ $billings->links() }}
</div>

@endsection
