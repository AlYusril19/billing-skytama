@extends('layouts.app')

@section('title', 'Riwayat Tagihan '.$customer->name)

@section('content')

@include('billings._customer-header', ['title' => 'Riwayat Tagihan', 'active' => 'history'])

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Total Tagihan" :value="$totalAmount" money icon="bx-receipt" color="primary"
                hint="{{ number_format($totalBilling, 0, ',', '.') }} billing" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Sudah Dibayar" :value="$totalPaid" money icon="bx-check-circle" color="success" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Sisa Tagihan" :value="$totalOutstanding" money icon="bx-wallet" color="warning" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Lewat Jatuh Tempo" :value="$totalOverdue" money icon="bx-error" color="danger" />
    </div>
</div>

<x-filter :action="route('customers.billing-history', $customer)">
    <div class="col-md-3">
        @include('billings._period-options')
    </div>
    <div class="col-md-3">
        <label for="filter-status" class="form-label">Status</label>
        <select id="filter-status" name="status" class="form-select">
            <option value="">Semua status</option>
            @foreach(['unpaid' => 'Belum lunas', 'overdue' => 'Lewat jatuh tempo', 'paid' => 'Lunas', 'cancelled' => 'Dibatalkan'] as $value => $label)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <x-form.search label="Cari" placeholder="Invoice atau no. layanan" col="col-md-3" />
</x-filter>

<x-table>
    <caption class="visually-hidden">Riwayat tagihan {{ $customer->name }}</caption>
    <thead>
        <tr>
            <th scope="col">Periode</th>
            <th scope="col">Invoice</th>
            <th scope="col">Layanan</th>
            <th scope="col">Jatuh Tempo</th>
            <th scope="col" class="text-end">Tagihan</th>
            <th scope="col" class="text-end">Dibayar</th>
            <th scope="col">Status</th>
        </tr>
    </thead>
    <tbody>
        @forelse($billings as $billing)
            <tr>
                <td class="text-nowrap">{{ \Carbon\Carbon::create($billing->billingPeriod->year, $billing->billingPeriod->month, 1)->translatedFormat('M Y') }}</td>
                <td><a href="{{ route('billings.show', $billing) }}">{{ $billing->invoice_number }}</a></td>
                <td>
                    {{ $billing->package_name }}
                    <small class="text-muted d-block">{{ $billing->service_number }}</small>
                </td>
                <td class="text-nowrap">{{ $billing->due_date->format('d/m/Y') }}</td>
                <td class="text-end text-nowrap">@rupiah($billing->total_amount)</td>
                <td class="text-end text-nowrap">
                    @rupiah($billing->paidAmount())
                    @if($billing->paid_at)<small class="text-muted d-block">lunas {{ $billing->paid_at->format('d/m/Y') }}</small>@endif
                </td>
                <td>
                    <x-status-badge type="billing" :status="$billing->status" :overdue="$billing->isOverdue()" />
                    @if($billing->status === 'unpaid')
                        @can('payments.create')
                        <a href="{{ route('billings.payments.create', $billing) }}" class="d-block small mt-1 d-print-none">
                            Bayar<span class="visually-hidden"> {{ $billing->invoice_number }}</span>
                        </a>
                        @endcan
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="7">
                    <x-empty text="Belum ada tagihan untuk pelanggan ini." />
                </td>
            </tr>
        @endforelse
    </tbody>
</x-table>

<div class="mt-3 d-print-none">
    {{ $billings->links() }}
</div>

@endsection
