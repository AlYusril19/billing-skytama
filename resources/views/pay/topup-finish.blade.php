@extends('layouts.public')

@section('title', 'Status Isi Saldo')

@section('content')

<div class="card">
    <div class="card-body text-center py-5">
        @if($online->status === 'paid')
            <i class="bx bx-check-circle display-4 text-success" aria-hidden="true"></i>
            <h1 class="h4 mt-3">Isi saldo berhasil</h1>
            <p class="text-muted mb-0">
                Saldo Rp {{ number_format((float) $online->amount, 0, ',', '.') }} atas nama {{ $online->customer?->name }} telah kami terima
                dan akan dipakai otomatis untuk tagihan berikutnya. Terima kasih.
            </p>
        @elseif(in_array($online->status, ['failed', 'expired'], true) || ($online->status === 'pending' && $online->expires_at?->isPast()))
            <i class="bx bx-x-circle display-4 text-danger" aria-hidden="true"></i>
            <h1 class="h4 mt-3">Pembayaran belum berhasil</h1>
            <p class="text-muted mb-0">Transaksi dibatalkan atau sudah kedaluwarsa. Hubungi {{ $companyName }}{{ $companyPhone ? ' ('.$companyPhone.')' : '' }} untuk link baru.</p>
        @else
            <i class="bx bx-time-five display-4 text-warning" aria-hidden="true"></i>
            <h1 class="h4 mt-3">Menunggu pembayaran</h1>
            <p class="text-muted mb-4">
                Bila Anda sudah membayar, status akan diperbarui otomatis dalam beberapa menit.
                Bila belum, selesaikan pembayaran sesuai instruksi sebelum batas waktunya.
            </p>
            <div class="d-flex justify-content-center gap-2">
                <a href="{{ request()->fullUrl() }}" class="btn btn-outline-primary">Cek Lagi</a>
                @if($online->isUsable())
                    <a href="{{ $online->payment_url }}" class="btn btn-primary">Lanjutkan Pembayaran</a>
                @endif
            </div>
        @endif
    </div>
</div>

@endsection
