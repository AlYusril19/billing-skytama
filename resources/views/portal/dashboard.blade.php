@extends('layouts.portal')

@section('title', 'Beranda')

@section('content')

<div class="mb-3">
    <p class="text-muted mb-0">Halo,</p>
    <h1 class="h4 mb-0">{{ $customer->name }}</h1>
    <small class="text-muted">No. Pelanggan {{ $customer->customer_code }}</small>
</div>

@if($pending_refund)
    <div class="alert alert-info" role="status">
        Refund {{ $pending_refund->refund_number }} sebesar @rupiah($pending_refund->amount) sedang diproses admin.
    </div>
@endif

{{-- Ringkasan tagihan --}}
<div class="card mb-3">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-start">
            <div>
                <div class="text-muted small">Total tagihan belum dibayar</div>
                <div class="money-lg {{ $unpaid_total > 0 ? 'text-danger' : 'text-success' }}">@rupiah($unpaid_total)</div>
                @if($unpaid_count > 0)
                    <small class="text-muted">
                        {{ $unpaid_count }} tagihan
                        @if($overdue_count > 0) · <span class="text-danger">{{ $overdue_count }} lewat jatuh tempo</span>@endif
                    </small>
                @else
                    <small class="text-success">Semua tagihan sudah lunas. Terima kasih!</small>
                @endif
            </div>
            <i class="bx bx-receipt display-6 text-primary" aria-hidden="true"></i>
        </div>

        @if($next_due)
            <hr>
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <div class="fw-semibold">{{ $next_due->invoice_number }}</div>
                    <small class="{{ $next_due->isOverdue() ? 'text-danger' : 'text-muted' }}">
                        Jatuh tempo {{ $next_due->due_date->translatedFormat('d F Y') }} · sisa @rupiah($next_due->outstandingAmount())
                    </small>
                </div>
                <a href="{{ route('portal.billings.show', $next_due->invoice_number) }}" class="btn btn-primary">
                    {{ $onlineEnabled ? 'Bayar' : 'Lihat' }}
                </a>
            </div>
        @endif
    </div>
</div>

@if($pending_transactions->isNotEmpty())
    <div class="card mb-3">
        <div class="card-body">
            <h2 class="h6">Menunggu pembayaran</h2>
            @foreach($pending_transactions as $online)
                <a href="{{ route('portal.transactions.show', $online->merchant_order_id) }}" class="d-flex justify-content-between text-body py-1">
                    <span>{{ $online->merchant_order_id }}</span><span>@rupiah($online->amount)</span>
                </a>
            @endforeach
        </div>
    </div>
@endif

<div class="row g-3 mb-3">
    {{-- Layanan --}}
    <div class="col-md-7">
        <div class="card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h2 class="h6 mb-0">Layanan Internet</h2>
                    @if($service)<x-status-badge type="service" :status="$service->status" />@endif
                </div>
                @if($service)
                    <div class="fw-semibold">{{ $service->package?->name }}</div>
                    <div class="text-muted small mb-2">{{ $service->service_number }} · {{ $service->billingTermLabel() }}</div>
                    <dl class="row small mb-0">
                        <dt class="col-6 fw-normal text-muted">Harga / bulan</dt>
                        <dd class="col-6 text-end mb-1">@rupiah($service->monthly_price)</dd>
                        <dt class="col-6 fw-normal text-muted">Tanggal aktivasi</dt>
                        <dd class="col-6 text-end mb-1">{{ $service->activation_date?->translatedFormat('d M Y') ?? '-' }}</dd>
                        <dt class="col-6 fw-normal text-muted">Tanggal tagih</dt>
                        <dd class="col-6 text-end mb-0">Setiap tanggal {{ $service->billing_day ?? '-' }}</dd>
                    </dl>
                    <a href="{{ route('portal.service') }}" class="small d-inline-block mt-2">Detail layanan</a>
                @else
                    <p class="text-muted mb-0">Belum ada layanan aktif.</p>
                @endif
            </div>
        </div>
    </div>

    {{-- Saldo --}}
    <div class="col-md-5">
        <div class="card h-100">
            <div class="card-body">
                <h2 class="h6">Saldo / Deposit</h2>
                <div class="money-lg text-success">@rupiah($balance['total'])</div>
                <small class="text-muted d-block mb-2">Dipakai otomatis untuk tagihan berikutnya.</small>
                <a href="{{ route('portal.payments') }}#saldo" class="small">Riwayat & isi saldo</a>
            </div>
        </div>
    </div>
</div>

{{-- Tagihan terbaru --}}
<div class="card">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h2 class="h6 mb-0">Tagihan terbaru</h2>
            <a href="{{ route('portal.billings.index') }}" class="small">Semua tagihan</a>
        </div>
        @forelse($latest_billings as $billing)
            @include('portal.billings._row', ['billing' => $billing])
        @empty
            <p class="text-muted mb-0">Belum ada tagihan.</p>
        @endforelse
    </div>
</div>

@endsection
