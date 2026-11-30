@extends('layouts.portal')

@section('title', 'Pembayaran & Saldo')

@section('content')

<h1 class="h4 mb-3">Pembayaran & Saldo</h1>

{{-- Riwayat pembayaran tagihan --}}
<div class="card mb-3">
    <div class="card-body">
        <h2 class="h6">Riwayat pembayaran tagihan</h2>
        @forelse($payments as $payment)
            <div class="py-2 border-bottom small">
                <div class="d-flex justify-content-between">
                    <span class="fw-semibold">{{ $payment->payment_date?->translatedFormat('d M Y') }}</span>
                    <span class="fw-semibold">@rupiah($payment->amount)</span>
                </div>
                <div class="d-flex justify-content-between text-muted">
                    <span>
                        {{ $payment->methodLabel() }}
                        @if($payment->reference_number) · Ref. {{ $payment->reference_number }}@endif
                    </span>
                    <span class="badge bg-label-success">Berhasil</span>
                </div>
                @if($payment->billing)
                    <div class="text-muted">
                        Untuk <a href="{{ route('portal.billings.show', $payment->billing->invoice_number) }}">{{ $payment->billing->invoice_number }}</a>
                        @if($payment->billing->status === 'unpaid')
                            · sisa tagihan @rupiah($payment->billing->outstandingAmount())
                        @endif
                    </div>
                @endif
            </div>
        @empty
            <p class="text-muted small mb-0">Belum ada pembayaran.</p>
        @endforelse
        <div class="mt-2">{{ $payments->links() }}</div>
    </div>
</div>

{{-- Transaksi online --}}
<div class="card mb-3">
    <div class="card-body">
        <h2 class="h6">Transaksi online</h2>
        @forelse($transactions as $online)
            @php($display = \App\Services\Portal\PortalPaymentService::displayStatus($online))
            <a href="{{ route('portal.transactions.show', $online->merchant_order_id) }}" class="d-flex justify-content-between align-items-center py-2 border-bottom small text-body text-decoration-none">
                <span>
                    <span class="d-block fw-semibold text-break">{{ $online->merchant_order_id }}</span>
                    <span class="text-muted">{{ $online->created_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} · {{ $online->billing ? $online->billing->invoice_number : 'Isi saldo' }}</span>
                </span>
                <span class="text-end">
                    <span class="d-block fw-semibold">@rupiah($online->amount)</span>
                    <x-status-badge type="online" :status="$display" />
                </span>
            </a>
        @empty
            <p class="text-muted small mb-0">Belum ada transaksi online.</p>
        @endforelse
    </div>
</div>

{{-- Saldo --}}
<div class="card mb-3" id="saldo">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h2 class="h6 mb-0">Saldo / Deposit</h2>
            <span class="h5 mb-0 text-success">@rupiah($balance['total'])</span>
        </div>
        <p class="small text-muted">
            Bayar di muka sebelum tagihan terbit: uang masuk sebagai saldo dan otomatis dipakai saat tagihan berikutnya dibuat.
        </p>

        @if($onlineEnabled)
            @if($depositBlocker)
                <div class="alert alert-warning small mb-3" role="status">{{ $depositBlocker }}</div>
            @else
                <form action="{{ route('portal.topup') }}" method="POST" class="d-flex gap-2 align-items-end mb-3" novalidate
                      onsubmit="this.querySelector('button').disabled = true;">
                    @csrf
                    <div class="flex-grow-1">
                        <x-form.input type="number" name="amount" label="Isi saldo (Rp)" required min="10000" step="1000" inputmode="numeric" :value="old('amount')" />
                    </div>
                    <button type="submit" class="btn btn-primary mb-3">Isi Saldo</button>
                </form>
            @endif
        @endif

        @forelse($deposits as $deposit)
            <div class="py-2 border-bottom small">
                <div class="d-flex justify-content-between">
                    <span>{{ $deposit->received_date?->format('d/m/Y') }} · {{ $deposit->sourceLabel() }}</span>
                    <span class="fw-semibold">+ @rupiah($deposit->amount)</span>
                </div>
                @foreach($deposit->allocations as $allocation)
                    <div class="d-flex justify-content-between text-muted">
                        <span>→ dipakai untuk {{ $allocation->billing?->invoice_number }}</span><span>- @rupiah($allocation->amount)</span>
                    </div>
                @endforeach
                @foreach($deposit->refunds as $refund)
                    <div class="d-flex justify-content-between text-muted">
                        <span>→ refund {{ $refund->refund_date?->format('d/m/Y') }}</span><span>- @rupiah($refund->amount)</span>
                    </div>
                @endforeach
                <div class="text-end text-muted">Sisa @rupiah($deposit->remainingAmount())</div>
            </div>
        @empty
            <p class="text-muted small mb-0">Belum ada riwayat saldo.</p>
        @endforelse
    </div>
</div>

@if($refunds->isNotEmpty())
    <div class="card mb-3">
        <div class="card-body">
            <h2 class="h6">Refund</h2>
            @foreach($refunds as $refund)
                <div class="d-flex justify-content-between py-2 border-bottom small">
                    <span>
                        {{ $refund->refund_number }}
                        <span class="text-muted d-block">{{ $refund->statusLabel() }}@if($refund->paid_date) · dibayar {{ $refund->paid_date->format('d/m/Y') }}@endif</span>
                    </span>
                    <span class="fw-semibold">@rupiah($refund->amount)</span>
                </div>
            @endforeach
        </div>
    </div>
@endif

@endsection
