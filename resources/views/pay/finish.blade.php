@extends('layouts.public')

@section('title', 'Status Pembayaran '.$billing->invoice_number)

@section('content')

<div class="card">
    <div class="card-body text-center py-5">
        @if($billing->status === 'paid' || $online?->status === 'paid')
            <i class="bx bx-check-circle display-4 text-success" aria-hidden="true"></i>
            <h1 class="h4 mt-3">Pembayaran berhasil</h1>
            <p class="text-muted mb-0">
                Tagihan {{ $billing->invoice_number }} telah kami terima. Terima kasih.
            </p>
        @elseif($online && in_array($online->status, ['failed', 'expired'], true))
            <i class="bx bx-x-circle display-4 text-danger" aria-hidden="true"></i>
            <h1 class="h4 mt-3">Pembayaran belum berhasil</h1>
            <p class="text-muted mb-4">Transaksi dibatalkan atau sudah kedaluwarsa. Silakan coba lagi.</p>
            <a href="{{ $showUrl }}" class="btn btn-primary">Bayar Lagi</a>
        @else
            <i class="bx bx-time-five display-4 text-warning" aria-hidden="true"></i>
            <h1 class="h4 mt-3">Menunggu pembayaran</h1>
            <p class="text-muted mb-4">
                Bila Anda sudah membayar, status akan diperbarui otomatis dalam beberapa menit.
                Bila belum, selesaikan pembayaran sesuai instruksi (mis. nomor Virtual Account) sebelum batas waktunya.
            </p>
            <div class="d-flex justify-content-center gap-2">
                <a href="{{ request()->fullUrl() }}" class="btn btn-outline-primary">Cek Lagi</a>
                @if($online?->isUsable())
                    <a href="{{ $online->payment_url }}" class="btn btn-primary">Lanjutkan Pembayaran</a>
                @endif
            </div>
        @endif
    </div>
</div>

@endsection
