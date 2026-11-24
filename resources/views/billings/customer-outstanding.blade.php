@extends('layouts.app')

@section('title', 'Tagihan Belum Lunas '.$customer->name)

@section('content')

@include('billings._customer-header', ['title' => 'Tagihan Belum Lunas', 'active' => 'outstanding'])

<div class="row g-3 mb-4">
    <div class="col-sm-6">
        <x-stat label="Total Belum Lunas" :value="$totalOutstandingAmount" money icon="bx-wallet" color="warning"
                hint="{{ $totalOutstandingBilling }} billing" />
    </div>
    <div class="col-sm-6">
        <x-stat label="Lewat Jatuh Tempo" :value="$totalOverdueAmount" money icon="bx-error" color="danger"
                hint="{{ $totalOverdueBilling }} billing" />
    </div>
</div>

<x-filter :action="route('customers.outstanding', $customer)">
    <div class="col-md-4">
        @include('billings._period-options')
    </div>
    <x-form.search label="Cari" placeholder="Invoice atau no. layanan" col="col-md-4" />
</x-filter>

<x-table>
    <caption class="visually-hidden">Tagihan belum lunas {{ $customer->name }}, jatuh tempo terlama di atas</caption>
    <thead>
        <tr>
            <th scope="col">Invoice</th>
            <th scope="col">Layanan</th>
            <th scope="col">Jatuh Tempo</th>
            <th scope="col" class="text-end">Tagihan</th>
            <th scope="col" class="text-end">Dibayar</th>
            <th scope="col" class="text-end">Sisa</th>
            <th scope="col" class="text-end d-print-none">Aksi</th>
        </tr>
    </thead>
    <tbody>
        @forelse($billings as $billing)
            <tr>
                <td>
                    <a href="{{ route('billings.show', $billing) }}">{{ $billing->invoice_number }}</a>
                    <small class="text-muted d-block">{{ $billing->billingPeriod?->code }}</small>
                </td>
                <td>
                    {{ $billing->package_name }}
                    <small class="text-muted d-block">{{ $billing->service_number }}</small>
                </td>
                <td class="text-nowrap">
                    {{ $billing->due_date->format('d/m/Y') }}
                    @if($billing->isOverdue())
                        <span class="badge bg-label-danger d-table mt-1">{{ $billing->daysPastDue() }} hari lewat</span>
                    @endif
                </td>
                <td class="text-end text-nowrap">@rupiah($billing->total_amount)</td>
                <td class="text-end text-nowrap">@rupiah($billing->paidAmount())</td>
                <td class="text-end text-nowrap fw-semibold">@rupiah($billing->outstandingAmount())</td>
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
                <td colspan="7">
                    <x-empty text="Tidak ada tagihan yang belum lunas." />
                </td>
            </tr>
        @endforelse
    </tbody>
    @if($billings->isNotEmpty())
        <tfoot>
            <tr>
                <th scope="row" colspan="5" class="text-end">Total belum lunas</th>
                <th class="text-end text-nowrap">@rupiah($totalOutstandingAmount)</th>
                <th class="d-print-none"></th>
            </tr>
        </tfoot>
    @endif
</x-table>

<div class="mt-3 d-print-none">
    {{ $billings->links() }}
</div>

@endsection
