@extends('layouts.app')

@section('title', 'Laporan Billing')

@section('content')

<x-page-header title="Laporan Billing" subtitle="Tagihan, pembayaran, dan sisa tagihan per periode atau rentang jatuh tempo">
    <x-slot:actions>
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()">
            <i class="bx bx-printer me-1" aria-hidden="true"></i>Cetak
        </button>
    </x-slot:actions>
</x-page-header>

<x-filter :action="route('billings.report')">
    <div class="col-md-3">
        @include('billings._period-options')
    </div>
    <div class="col-md-2">
        <label for="filter-start" class="form-label">Jatuh tempo dari</label>
        <input id="filter-start" type="date" name="start_date" class="form-control" value="{{ request('start_date') }}">
    </div>
    <div class="col-md-2">
        <label for="filter-end" class="form-label">sampai</label>
        <input id="filter-end" type="date" name="end_date" class="form-control" value="{{ request('end_date') }}">
    </div>
    <div class="col-md-2">
        <label for="filter-status" class="form-label">Status</label>
        <select id="filter-status" name="status" class="form-select">
            <option value="">Semua status</option>
            @foreach(['unpaid' => 'Belum lunas', 'overdue' => 'Lewat jatuh tempo', 'paid' => 'Lunas', 'cancelled' => 'Dibatalkan'] as $value => $label)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <x-form.search label="Cari" placeholder="Invoice, pelanggan, layanan" col="col-md-3" />
</x-filter>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Total Tagihan" :value="$totalAmount" money icon="bx-receipt" color="primary"
                hint="{{ number_format($totalBilling, 0, ',', '.') }} billing" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Sudah Dibayar" :value="$totalPaid" money icon="bx-check-circle" color="success"
                hint="{{ $totalAmount > 0 ? round($totalPaid / $totalAmount * 100, 1) : 0 }}% tertagih" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Sisa Tagihan" :value="$totalOutstanding" money icon="bx-wallet" color="warning" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Lewat Jatuh Tempo" :value="$totalOverdue" money icon="bx-error" color="danger"
                hint="{{ number_format($totalOverdueBilling, 0, ',', '.') }} billing" />
    </div>
</div>

<x-table>
    <caption class="visually-hidden">Detail billing</caption>
    <thead>
        <tr>
            <th scope="col">Invoice</th>
            <th scope="col">Pelanggan</th>
            <th scope="col">Jatuh Tempo</th>
            <th scope="col" class="text-end">Tagihan</th>
            <th scope="col" class="text-end">Dibayar</th>
            <th scope="col" class="text-end">Sisa</th>
            <th scope="col">Status</th>
        </tr>
    </thead>
    <tbody>
        @forelse($billings as $billing)
            <tr>
                <td><a href="{{ route('billings.show', $billing) }}">{{ $billing->invoice_number }}</a></td>
                <td>
                    {{ $billing->customer_name }}
                    <small class="text-muted d-block">{{ $billing->service_number }} · {{ $billing->package_name }}</small>
                </td>
                <td class="text-nowrap">{{ $billing->due_date->format('d/m/Y') }}</td>
                <td class="text-end text-nowrap">@rupiah($billing->total_amount)</td>
                <td class="text-end text-nowrap">@rupiah($billing->paidAmount())</td>
                <td class="text-end text-nowrap">@rupiah($billing->outstandingAmount())</td>
                <td><x-status-badge type="billing" :status="$billing->status" :overdue="$billing->isOverdue()" /></td>
            </tr>
        @empty
            <tr>
                <td colspan="7">
                    <x-empty text="Tidak ada billing pada filter ini." />
                </td>
            </tr>
        @endforelse
    </tbody>
    @if($billings->isNotEmpty())
        <tfoot>
            <tr>
                <th scope="row" colspan="3" class="text-end">Total (semua halaman, tanpa yang dibatalkan)</th>
                <th class="text-end text-nowrap">@rupiah($totalAmount)</th>
                <th class="text-end text-nowrap">@rupiah($totalPaid)</th>
                <th class="text-end text-nowrap">@rupiah($totalOutstanding)</th>
                <th></th>
            </tr>
        </tfoot>
    @endif
</x-table>

<div class="mt-3 d-print-none">
    {{ $billings->links() }}
</div>

@endsection
