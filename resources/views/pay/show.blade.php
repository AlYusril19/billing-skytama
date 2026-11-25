@extends('layouts.public')

@section('title', 'Bayar Tagihan '.$billing->invoice_number)

@section('content')

@php($period = $billing->billingPeriod ? \Carbon\Carbon::create($billing->billingPeriod->year, $billing->billingPeriod->month, 1)->translatedFormat('F Y') : '-')

<div class="card">
    <div class="card-body">
        <h1 class="h5 mb-1">Tagihan Internet</h1>
        <p class="text-muted mb-4">{{ $billing->invoice_number }} · {{ $period }}</p>

        @if(session('error'))
            <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
        @endif

        <dl class="row mb-0">
            <dt class="col-5 fw-normal text-muted">Pelanggan</dt>
            <dd class="col-7">{{ $billing->customer?->name ?? $billing->customer_name }}</dd>
            <dt class="col-5 fw-normal text-muted">No. Layanan</dt>
            <dd class="col-7">{{ $billing->service_number }}</dd>
            <dt class="col-5 fw-normal text-muted">Paket</dt>
            <dd class="col-7">{{ $billing->package_name }}</dd>
            <dt class="col-5 fw-normal text-muted">Jatuh Tempo</dt>
            <dd class="col-7">{{ $billing->due_date?->translatedFormat('d F Y') }}</dd>
            <dt class="col-5 fw-normal text-muted">Total Tagihan</dt>
            <dd class="col-7">@rupiah($billing->total_amount)</dd>
        </dl>

        <hr>

        @if($billing->status === 'paid')
            <div class="text-center py-2">
                <i class="bx bx-check-circle display-5 text-success" aria-hidden="true"></i>
                <p class="h5 mt-2 mb-1">Tagihan sudah lunas</p>
                <p class="text-muted mb-0">Terima kasih atas pembayaran Anda.</p>
            </div>
        @elseif(! $payable)
            <p class="text-center text-muted mb-0">Tagihan ini tidak dapat dibayar online.</p>
        @elseif(! $enabled)
            <p class="text-center mb-0">
                Pembayaran online belum tersedia.
                @if($companyPhone) Silakan hubungi {{ $companyPhone }}. @endif
            </p>
        @else
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="fw-semibold">Yang harus dibayar</span>
                <span class="h4 mb-0 text-primary">@rupiah($amount)</span>
            </div>
            <form action="{{ $checkoutUrl }}" method="POST" onsubmit="this.querySelector('button').disabled = true;">
                @csrf
                <button type="submit" class="btn btn-primary btn-lg w-100">
                    <i class="bx bx-credit-card me-1" aria-hidden="true"></i>Bayar Sekarang
                </button>
            </form>
            <p class="small text-muted text-center mt-3 mb-0">
                Pilih Virtual Account, QRIS, e-wallet, atau gerai retail di halaman berikutnya.
            </p>
        @endif
    </div>
</div>

@endsection
