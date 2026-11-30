@extends('layouts.app')

@section('title', 'Saldo '.$customer->name)

@section('content')

<x-page-header title="Saldo & Deposit" subtitle="{{ $customer->name }} ({{ $customer->customer_code }})">
    <x-slot:actions>
        <x-button.cancel :href="route('customers.show', $customer)">Detail Customer</x-button.cancel>
        @can('deposits.create')
        <a href="{{ route('deposits.create', ['customer_id' => $customer->id]) }}" class="btn btn-primary @if($blocker) disabled @endif" @if($blocker) aria-disabled="true" tabindex="-1" @endif>
            <i class="bx bx-plus me-1" aria-hidden="true"></i>Catat Deposit
        </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><x-stat label="Total Saldo" :value="$balance['total']" money icon="bx-coin-stack" color="success" /></div>
    <div class="col-sm-6 col-xl-3"><x-stat label="Saldo Umum" :value="$balance['general']" money icon="bx-wallet" color="primary" hint="Untuk semua layanan" /></div>
    @foreach($customer->services as $service)
        @if(isset($balance['services'][$service->id]))
            <div class="col-sm-6 col-xl-3">
                <x-stat :label="'Khusus '.$service->service_number" :value="$balance['services'][$service->id]" money icon="bx-wifi" color="info" />
            </div>
        @endif
    @endforeach
</div>

@if($pendingRefund)
    <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2" role="status">
        <span>
            <strong>Refund menunggu dibayar:</strong> {{ $pendingRefund->refund_number }} · @rupiah($pendingRefund->amount)
            <small class="d-block">{{ $pendingRefund->reason }}</small>
        </span>
        <a href="{{ route('refunds.index', ['search' => $pendingRefund->refund_number]) }}" class="btn btn-sm btn-warning">Proses Refund</a>
    </div>
@endif

@if($blocker)
    <div class="alert alert-warning" role="status">
        {{ $blocker }}
    </div>
@endif

@if($unpaid->isNotEmpty() && $balance['total'] > 0)
    <div class="alert alert-info" role="status">
        Ada {{ $unpaid->count() }} tagihan belum lunas. Buka tagihan untuk membayarnya dari saldo.
        @foreach($unpaid as $billing)
            <a href="{{ route('billings.show', $billing) }}" class="ms-2">{{ $billing->invoice_number }} (@rupiah($billing->outstandingAmount()))</a>
        @endforeach
    </div>
@endif

@if(session('topup_url'))
    <div class="alert alert-success" role="status">
        <label for="topup-url" class="form-label fw-semibold">Link pembayaran Duitku</label>
        <div class="input-group">
            <input type="text" id="topup-url" class="form-control" value="{{ session('topup_url') }}" readonly>
            <button type="button" class="btn btn-outline-success" onclick="navigator.clipboard.writeText(document.getElementById('topup-url').value); this.textContent='Tersalin'">Salin</button>
        </div>
    </div>
@endif

@if($onlineEnabled && ! $blocker)
@can('deposits.create')
@can('payments.online')
<x-card title="Isi Saldo lewat Duitku" subtitle="Buat link pembayaran online. Saldo bertambah otomatis setelah pelanggan membayar." class="mb-4">
    <form action="{{ route('customers.deposit-topup', $customer) }}" method="POST" class="row g-2 align-items-end" novalidate>
        @csrf
        <div class="col-md-4">
            <x-form.input type="number" name="amount" label="Nominal (Rp)" required min="10000" step="1000" :value="old('amount')" />
        </div>
        <div class="col-md-5">
            <x-form.select name="customer_service_id" label="Khusus layanan" :placeholder="null">
                <option value="">Semua layanan</option>
                @foreach($customer->services as $service)
                    <option value="{{ $service->id }}">{{ $service->service_number }} · {{ $service->package?->name }}</option>
                @endforeach
            </x-form.select>
        </div>
        <div class="col-md-3 mb-3">
            <button type="submit" class="btn btn-primary w-100">Buat Link</button>
        </div>
    </form>

    @if($topups->isNotEmpty())
        <table class="table table-sm mb-0 mt-2">
            <caption class="visually-hidden">Link isi saldo terakhir</caption>
            <thead><tr><th scope="col">Dibuat</th><th scope="col">Order</th><th scope="col" class="text-end">Nominal</th><th scope="col">Status</th></tr></thead>
            <tbody>
                @foreach($topups as $online)
                    <tr>
                        <td class="small">{{ $online->created_at->format('d/m/Y H:i') }}</td>
                        <td class="small">{{ $online->merchant_order_id }}</td>
                        <td class="text-end">@rupiah($online->amount)</td>
                        <td>
                            <x-status-badge type="online" :status="$online->status === 'pending' && $online->expires_at?->isPast() ? 'expired' : $online->status" />
                            @if($online->isUsable())
                                <a href="{{ $online->payment_url }}" target="_blank" rel="noopener" class="small ms-1">Link<span class="visually-hidden"> (tab baru)</span></a>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</x-card>
@endcan
@endcan
@endif

<x-table>
    <caption class="visually-hidden">Riwayat deposit</caption>
    <thead>
        <tr>
            <th scope="col">No. Deposit</th>
            <th scope="col">Sumber</th>
            <th scope="col">Pemakaian</th>
            <th scope="col" class="text-end">Nominal</th>
            <th scope="col" class="text-end">Sisa</th>
        </tr>
    </thead>
    <tbody>
        @forelse($deposits as $deposit)
            <tr>
                <td>
                    <a href="{{ route('deposits.show', $deposit) }}" class="fw-semibold">{{ $deposit->deposit_number }}</a>
                    <small class="text-muted d-block">{{ $deposit->received_date->format('d/m/Y') }} · {{ $deposit->methodLabel() }}@if($deposit->service) · khusus {{ $deposit->service->service_number }}@endif</small>
                </td>
                <td>{{ $deposit->sourceLabel() }}@unless($deposit->is_cash) <span class="badge bg-label-secondary">non-kas</span>@endunless</td>
                <td class="small">
                    @foreach($deposit->allocations as $allocation)
                        <span class="d-block">→ <a href="{{ route('billings.show', $allocation->billing_id) }}">{{ $allocation->billing?->invoice_number }}</a> @rupiah($allocation->amount)</span>
                    @endforeach
                    @foreach($deposit->refunds as $refund)
                        <span class="d-block text-danger">Refund {{ $refund->refund_date->format('d/m/Y') }} @rupiah($refund->amount)</span>
                    @endforeach
                    @if($deposit->allocations->isEmpty() && $deposit->refunds->isEmpty())<span class="text-muted">-</span>@endif
                </td>
                <td class="text-end text-nowrap">@rupiah($deposit->amount)</td>
                <td class="text-end text-nowrap fw-semibold">@rupiah($deposit->remainingAmount())</td>
            </tr>
        @empty
            <tr><td colspan="5"><x-empty text="Customer ini belum punya deposit." /></td></tr>
        @endforelse
    </tbody>
</x-table>

@endsection
