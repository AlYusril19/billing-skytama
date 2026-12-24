@extends('layouts.app')

@section('title', 'Batalkan '.\App\Models\PaymentCancellation::KINDS[$plan->kind])

@php($kindLabel = \App\Models\PaymentCancellation::KINDS[$plan->kind])

@section('content')

<x-page-header :title="'Batalkan '.$kindLabel" :subtitle="$plan->number()">
    <x-slot:actions>
        <x-button.cancel :href="$backUrl">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<x-card>
    <dl class="row small mb-0">
        <dt class="col-sm-3">Nominal</dt><dd class="col-sm-9 fw-semibold">@rupiah($plan->amount())</dd>
        <dt class="col-sm-3">Tanggal</dt><dd class="col-sm-9">{{ \Carbon\Carbon::parse($plan->date())->format('d/m/Y') }}</dd>
        <dt class="col-sm-3">Metode</dt><dd class="col-sm-9">{{ $plan->kind === 'revenue_share' ? (\App\Models\RevenueShare::PAYOUT_METHODS[$plan->method()] ?? '-') : \App\Models\Payment::labelFor($plan->method()) }}</dd>
        @if($plan->payments->isNotEmpty() || $plan->deposits->isNotEmpty())
            <dt class="col-sm-3">Isi transaksi</dt>
            <dd class="col-sm-9">
                <ul class="list-unstyled mb-0">
                    @foreach($plan->payments as $payment)
                        <li>Tagihan {{ $payment->billing?->invoice_number }}: @rupiah($payment->amount)
                            <span class="text-muted">· {{ $payment->isVerified() ? 'terverifikasi '.$payment->verifier?->name : 'belum diverifikasi' }}</span></li>
                    @endforeach
                    @foreach($plan->deposits as $deposit)
                        <li>Saldo {{ $deposit->deposit_number }}: @rupiah($deposit->amount)</li>
                    @endforeach
                </ul>
            </dd>
        @endif
    </dl>
</x-card>

@if($plan->block)
    <div class="alert alert-secondary mt-3" role="alert">
        <i class="bx bx-block me-1" aria-hidden="true"></i><strong>Transaksi ini tidak bisa dibatalkan.</strong> {{ $plan->block }}
    </div>
@elseif($pending)
    <div class="alert alert-warning mt-3" role="status">
        Pembatalan transaksi ini sudah diajukan oleh {{ $pending->requester?->name ?? '-' }} pada {{ $pending->created_at->format('d/m/Y H:i') }}
        dan menunggu persetujuan superadmin / owner. Alasan: {{ $pending->reason }}
        @if($canApprove)
            <a href="{{ route('payment-cancellations.index') }}" class="alert-link d-block mt-1">Buka daftar persetujuan</a>
        @endif
    </div>
@else
    <div class="alert alert-warning small mt-3">
        <strong>Setelah {{ $canApprove ? 'dibatalkan' : 'disetujui superadmin / owner' }}:</strong>
        <ul class="mb-2 ps-3">
            @foreach($plan->effects() as $effect)<li>{{ $effect }}</li>@endforeach
        </ul>
        Hanya untuk transaksi yang <strong>salah catat</strong>. Bila uangnya benar diterima lalu dikembalikan ke pelanggan, catat sebagai refund.
        @if($plan->payments->contains(fn ($p) => $p->isVerified()))
            <span class="d-block mt-1">Pembayaran ini sudah diverifikasi finance; pastikan memang tidak ada uang masuk untuk transaksi ini.</span>
        @endif
    </div>

    <form action="{{ $action }}" method="POST" novalidate>
        @csrf
        <x-card>
            <x-form.textarea name="reason" label="Alasan pembatalan" rows="3" required maxlength="500"
                             placeholder="Contoh: tercatat dobel, seharusnya untuk pelanggan lain" />
            <x-slot:footer>
                <div class="d-flex justify-content-end gap-2">
                    <x-button.cancel :href="$backUrl">Kembali</x-button.cancel>
                    <button type="submit" class="btn btn-danger">
                        <i class="bx bx-x-circle me-1" aria-hidden="true"></i>{{ $canApprove ? 'Batalkan transaksi' : 'Ajukan pembatalan' }}
                    </button>
                </div>
            </x-slot:footer>
        </x-card>
    </form>
@endif

@endsection
