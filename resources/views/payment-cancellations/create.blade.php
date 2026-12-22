@extends('layouts.app')

@section('title', 'Batalkan Pembayaran')

@section('content')

<x-page-header title="Batalkan Pembayaran" subtitle="{{ $payment->billing?->invoice_number }} · {{ $payment->billing?->customer_name }}">
    <x-slot:actions>
        <x-button.cancel :href="route('billings.show', $payment->billing_id)">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<x-card>
    <dl class="row small mb-0">
        <dt class="col-sm-3">Nominal</dt><dd class="col-sm-9 fw-semibold">@rupiah($payment->amount)</dd>
        <dt class="col-sm-3">Tanggal bayar</dt><dd class="col-sm-9">{{ $payment->payment_date->format('d/m/Y') }}</dd>
        <dt class="col-sm-3">Metode</dt><dd class="col-sm-9">{{ $payment->methodLabel() }}@if($payment->bankLabel()) · {{ $payment->bankLabel() }}@endif</dd>
        <dt class="col-sm-3">Referensi</dt><dd class="col-sm-9">{{ $payment->reference_number ?: '-' }}</dd>
        <dt class="col-sm-3">Dicatat oleh</dt><dd class="col-sm-9">{{ $payment->creator?->name ?? '-' }} · {{ $payment->created_at?->format('d/m/Y H:i') }}</dd>
        <dt class="col-sm-3">Verifikasi</dt>
        <dd class="col-sm-9">{{ $payment->isVerified() ? 'Terverifikasi oleh '.$payment->verifier?->name.' · '.$payment->verified_at->format('d/m/Y H:i') : 'Belum diverifikasi' }}</dd>
    </dl>
</x-card>

@if($block)
    <div class="alert alert-secondary mt-3" role="alert">
        <i class="bx bx-block me-1" aria-hidden="true"></i><strong>Pembayaran ini tidak bisa dibatalkan.</strong> {{ $block }}
    </div>
@elseif($pending)
    <div class="alert alert-warning mt-3" role="status">
        Pembatalan pembayaran ini sudah diajukan oleh {{ $pending->requester?->name ?? '-' }} pada {{ $pending->created_at->format('d/m/Y H:i') }}
        dan menunggu persetujuan superadmin / owner. Alasan: {{ $pending->reason }}
        @if($canApprove)
            <a href="{{ route('payment-cancellations.index') }}" class="alert-link d-block mt-1">Buka daftar persetujuan</a>
        @endif
    </div>
@else
    <div class="alert alert-warning small mt-3">
        Untuk pembayaran yang <strong>salah input</strong> (salah tagihan, salah nominal, tercatat dobel).
        Setelah {{ $canApprove ? 'dibatalkan' : 'disetujui superadmin / owner' }}, pembayaran dihapus dari tagihan dan laporan,
        tagihan kembali <strong>belum lunas</strong> bila sisa bayarnya kurang, dan kwitansinya tidak berlaku lagi.
        Salinan data pembayaran & alasannya tetap tersimpan di riwayat pembatalan dan Riwayat Aktivitas.
        @if($payment->isVerified())
            <span class="d-block mt-1">Pembayaran ini sudah diverifikasi finance; pastikan memang tidak ada uang masuk untuk transaksi ini.</span>
        @endif
    </div>

    <form action="{{ route('payments.cancel.store', $payment) }}" method="POST" novalidate>
        @csrf
        <x-card>
            <x-form.textarea name="reason" label="Alasan pembatalan" rows="3" required maxlength="500"
                             placeholder="Contoh: tercatat dobel, seharusnya untuk tagihan pelanggan lain" />
            <x-slot:footer>
                <div class="d-flex justify-content-end gap-2">
                    <x-button.cancel :href="route('billings.show', $payment->billing_id)" />
                    <button type="submit" class="btn btn-danger">
                        <i class="bx bx-x-circle me-1" aria-hidden="true"></i>{{ $canApprove ? 'Batalkan pembayaran' : 'Ajukan pembatalan' }}
                    </button>
                </div>
            </x-slot:footer>
        </x-card>
    </form>
@endif

@endsection
