@extends('layouts.app')

@section('title', 'Piutang')

@section('content')

<x-page-header title="Piutang" subtitle="Billing yang belum lunas, jatuh tempo terlama di atas">
    <x-slot:actions>
        <a href="{{ route('billings.receivable-aging', request()->only('billing_period_id')) }}" class="btn btn-outline-primary">
            <i class="bx bx-time-five me-1" aria-hidden="true"></i>Umur Piutang
        </a>
    </x-slot:actions>
</x-page-header>

@include('payments._receipt-alert')

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-4">
        <x-stat label="Total Piutang" :value="$summary['outstanding']" money icon="bx-wallet" color="warning"
                hint="{{ $summary['count'] }} billing" />
    </div>
    <div class="col-sm-6 col-xl-4">
        <x-stat label="Lewat Jatuh Tempo" :value="$summary['overdue']" money icon="bx-error" color="danger"
                hint="{{ $summary['overdueCount'] }} billing" />
    </div>
    <div class="col-sm-6 col-xl-4">
        <x-stat label="Pelanggan Menunggak" :value="$summary['customers']" icon="bx-user" color="info" />
    </div>
</div>

<x-filter :action="route('billings.receivables')">
    <x-form.search label="Cari" placeholder="Invoice, pelanggan, atau no. layanan" col="col-md-4" />

    <div class="col-md-3">
        @include('billings._period-options')
    </div>

    <div class="col-md-3">
        <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" id="filter-overdue" name="overdue_only" value="1" @checked(request()->boolean('overdue_only'))>
            <label class="form-check-label" for="filter-overdue">Hanya yang lewat jatuh tempo</label>
        </div>
    </div>
</x-filter>

<x-table>
    <caption class="visually-hidden">Daftar piutang</caption>
    <thead>
        <tr>
            <th scope="col">Pelanggan</th>
            <th scope="col">Invoice</th>
            <th scope="col">Jatuh Tempo</th>
            <th scope="col" class="text-end">Total</th>
            <th scope="col" class="text-end">Dibayar</th>
            <th scope="col" class="text-end">Sisa</th>
            <th scope="col" class="text-end">Aksi</th>
        </tr>
    </thead>
    <tbody>
        @forelse($billings as $billing)
            <tr>
                <td>
                    @if($billing->customer)
                        <a href="{{ route('customers.outstanding', $billing->customer) }}" class="fw-semibold"><x-customer-name :customer="$billing->customer" :name="$billing->customer_name" /></a>
                        <small class="text-muted d-block">
                            <a href="tel:{{ $billing->customer->phone }}" class="text-muted">{{ $billing->customer->phone }}</a>
                            · {{ $billing->service_number }}
                        </small>
                    @else
                        <x-customer-name :customer="$billing->customer" :name="$billing->customer_name" />
                    @endif
                </td>
                <td><a href="{{ route('billings.show', $billing) }}">{{ $billing->invoice_number }}</a></td>
                <td class="text-nowrap">
                    {{ $billing->due_date->format('d/m/Y') }}
                    @if($billing->isOverdue())
                        <span class="badge bg-label-danger d-table mt-1">{{ $billing->daysPastDue() }} hari lewat</span>
                    @else
                        <span class="badge bg-label-warning d-table mt-1">Belum jatuh tempo</span>
                    @endif
                </td>
                <td class="text-end text-nowrap">@rupiah($billing->total_amount)</td>
                <td class="text-end text-nowrap">@rupiah($billing->paidAmount())</td>
                <td class="text-end text-nowrap fw-semibold">@rupiah($billing->outstandingAmount())</td>
                <td class="text-end">
                    @can('payments.create')
                    <a href="{{ route('billings.payments.create', $billing) }}" class="btn btn-sm btn-success">
                        <i class="bx bx-money me-1" aria-hidden="true"></i>Bayar<span class="visually-hidden"> {{ $billing->invoice_number }}</span>
                    </a>
                    @endcan
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="7">
                    <x-empty text="Tidak ada piutang. Semua tagihan sudah lunas." />
                </td>
            </tr>
        @endforelse
    </tbody>
</x-table>

<div class="mt-3">
    {{ $billings->links() }}
</div>

@endsection
