@extends('layouts.app')

@section('title', 'Daftar Billing')

@section('content')

<x-page-header title="Daftar Billing" subtitle="Tagihan pelanggan per periode">
    <x-slot:actions>
        <a href="{{ route('billing-periods.index') }}" class="btn btn-outline-primary">
            <i class="bx bx-calendar me-1" aria-hidden="true"></i>Periode & Generate
        </a>
    </x-slot:actions>
</x-page-header>

@include('payments._receipt-alert')

<x-filter :action="route('billings.index')">
    <x-form.search label="Cari" placeholder="Invoice, pelanggan, atau no. layanan" col="col-md-3" />

    <div class="col-md-2">
        <label for="filter-status" class="form-label">Status</label>
        <select id="filter-status" name="status" class="form-select">
            <option value="">Semua status</option>
            @foreach(['unpaid' => 'Belum lunas', 'overdue' => 'Lewat jatuh tempo', 'paid' => 'Lunas', 'cancelled' => 'Dibatalkan'] as $value => $label)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>

    <div class="col-md-2">
        @include('billings._period-options')
    </div>

    <div class="col-md-2">
        <label for="filter-type" class="form-label">Jenis</label>
        <select id="filter-type" name="billing_type" class="form-select">
            <option value="">Semua jenis</option>
            @foreach(\App\Models\Billing::TYPES as $value => $label)
                <option value="{{ $value }}" @selected(request('billing_type') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
</x-filter>

<x-table>
    <caption class="visually-hidden">Daftar billing</caption>
    <thead>
        <tr>
            <th scope="col">Invoice</th>
            <th scope="col">Pelanggan</th>
            <th scope="col">Paket</th>
            <th scope="col">Jatuh Tempo</th>
            <th scope="col" class="text-end">Total</th>
            <th scope="col" class="text-end">Sisa</th>
            <th scope="col">Status</th>
            <th scope="col" class="text-end">Aksi</th>
        </tr>
    </thead>
    <tbody>
        @forelse($billings as $billing)
            <tr>
                <td>
                    <a href="{{ route('billings.show', $billing) }}" class="fw-semibold">{{ $billing->invoice_number }}</a>
                    <small class="text-muted d-block">{{ $billing->billingPeriod?->code }}@if($billing->isOpening()) · <span class="badge bg-label-secondary">{{ $billing->isManual() ? 'Manual' : 'Saldo awal' }}</span>@endif</small>
                </td>
                <td>
                    @if($billing->customer)
                        <a href="{{ route('customers.billing-history', $billing->customer) }}" class="text-body"><x-customer-name :customer="$billing->customer" :name="$billing->customer_name" /></a>
                    @else
                        <x-customer-name :customer="$billing->customer" :name="$billing->customer_name" />
                    @endif
                    <small class="text-muted d-block">{{ $billing->service_number }}</small>
                </td>
                <td>{{ $billing->package_name }}</td>
                <td class="text-nowrap">
                    {{ $billing->due_date->format('d/m/Y') }}
                    @if($billing->isOverdue())
                        <small class="text-danger d-block">{{ $billing->daysPastDue() }} hari lewat</small>
                    @endif
                </td>
                <td class="text-end text-nowrap">@rupiah($billing->total_amount)</td>
                <td class="text-end text-nowrap">@rupiah($billing->outstandingAmount())</td>
                <td><x-status-badge type="billing" :status="$billing->status" :overdue="$billing->isOverdue()" /></td>
                <td>
                    <x-button.action class="justify-content-end flex-nowrap" aria-label="Aksi untuk {{ $billing->invoice_number }}">
                        @if($billing->status === 'unpaid')
                            @can('payments.create')
                            <a href="{{ route('billings.payments.create', $billing) }}" class="btn btn-sm btn-success">
                                <i class="bx bx-money me-1" aria-hidden="true"></i>Bayar
                            </a>
                            @endcan
                        @endif
                        <x-button.icon :href="route('billings.show', $billing)" icon="bx-show" label="Detail" variant="primary" />
                        <x-button.icon :href="route('billings.invoice', $billing)" icon="bx-printer" label="Cetak invoice" variant="secondary" data-print-frame />
                        @if($billing->paidAmount() > 0)
                            <x-button.icon :href="route('billings.receipt', [$billing, 'cetak' => 1])" icon="bx-receipt" label="Cetak kwitansi 58mm" variant="success" target="_blank" />
                        @endif
                    </x-button.action>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="8">
                    <x-empty text="{{ request()->hasAny(['search', 'status', 'billing_period_id']) ? 'Tidak ada billing yang cocok dengan filter.' : 'Belum ada billing. Generate dari menu Periode & Generate.' }}" />
                </td>
            </tr>
        @endforelse
    </tbody>
</x-table>

<div class="mt-3">
    {{ $billings->links() }}
</div>

@endsection
