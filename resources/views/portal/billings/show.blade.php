@extends('layouts.portal')

@section('title', 'Tagihan '.$billing->invoice_number)

@section('content')

@php($period = $billing->billingPeriod ? \Carbon\Carbon::create($billing->billingPeriod->year, $billing->billingPeriod->month, 1)->translatedFormat('F Y') : '-')
@php($paid = (float) $billing->payments->sum('amount'))
@php($outstanding = $billing->outstandingAmount())

<a href="{{ route('portal.billings.index') }}" class="small d-inline-block mb-2"><i class="bx bx-chevron-left" aria-hidden="true"></i>Daftar tagihan</a>

<div class="card mb-3">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-start mb-3">
            <div>
                <h1 class="h5 mb-0">Tagihan {{ $period }}</h1>
                <small class="text-muted">{{ $billing->invoice_number }}</small>
            </div>
            <x-status-badge type="billing" :status="$billing->status" :overdue="$billing->isOverdue()" />
        </div>

        <dl class="row small mb-3">
            <dt class="col-6 fw-normal text-muted">Layanan</dt>
            <dd class="col-6 text-end mb-1">{{ $billing->service_number }}</dd>
            <dt class="col-6 fw-normal text-muted">Tanggal dibuat</dt>
            <dd class="col-6 text-end mb-1">{{ $billing->created_at?->translatedFormat('d F Y') }}</dd>
            <dt class="col-6 fw-normal text-muted">Jatuh tempo</dt>
            <dd class="col-6 text-end mb-0 {{ $billing->isOverdue() ? 'text-danger fw-semibold' : '' }}">{{ $billing->due_date?->translatedFormat('d F Y') }}</dd>
        </dl>

        <h2 class="h6">Rincian</h2>
        <table class="table table-sm mb-0">
            <caption class="visually-hidden">Rincian tagihan</caption>
            <tbody>
                <tr>
                    <td>
                        Paket {{ $billing->package_name }}
                        @if($billing->period_start && $billing->period_end)
                            <small class="text-muted d-block">
                                {{ $billing->isPostpaid() ? 'Pemakaian (bayar di akhir)' : 'Masa layanan' }}
                                {{ $billing->period_start->format('d/m/Y') }} – {{ $billing->period_end->format('d/m/Y') }}
                            </small>
                        @endif
                        @if(($opening = $billing->openingInfo()) && (! $billing->isManual() || $opening['paid_before_cutover'] > 0))
                            <small class="text-muted d-block">
                                {{ $billing->isManual() ? 'Tagihan' : 'Tunggakan sebelum sistem baru: tagihan' }} @rupiah($opening['original_amount'])@if($opening['paid_before_cutover'] > 0), sudah dibayar @rupiah($opening['paid_before_cutover'])@endif
                            </small>
                        @endif
                        @if($billing->priceChangePieces())
                            @foreach($billing->priceChangePieces() as $piece)
                                <small class="text-muted d-block">
                                    {{ \Carbon\Carbon::parse($piece['start'])->format('d/m') }} – {{ \Carbon\Carbon::parse($piece['end'])->format('d/m') }}:
                                    {{ $piece['days'] }}/{{ $billing->period_days }} hari × @rupiah($piece['price'])
                                </small>
                            @endforeach
                        @elseif($billing->isProrated())
                            <small class="text-muted d-block">
                                Prorata {{ $billing->billed_days }} dari {{ $billing->period_days }} hari × @rupiah($billing->monthly_price)/bulan
                            </small>
                        @endif
                    </td>
                    <td class="text-end text-nowrap">@rupiah($billing->subscriptionAmount())</td>
                </tr>
                @if($billing->installation_fee > 0)
                    <tr><td>Biaya instalasi</td><td class="text-end text-nowrap">@rupiah($billing->installation_fee)</td></tr>
                @endif
                @if($billing->discount > 0)
                    <tr>
                        <td>
                            Kompensasi / diskon
                            @foreach($billing->compensationApplications as $application)
                                <small class="text-muted d-block">{{ $application->compensation?->reason ?? 'Kompensasi' }}</small>
                            @endforeach
                        </td>
                        <td class="text-end text-nowrap">- @rupiah($billing->discount)</td>
                    </tr>
                @endif
                @if($billing->tax > 0)
                    <tr><td>Pajak</td><td class="text-end text-nowrap">@rupiah($billing->tax)</td></tr>
                @endif
                <tr class="fw-semibold"><td>Total tagihan</td><td class="text-end text-nowrap">@rupiah($billing->total_amount)</td></tr>
                <tr><td>Sudah dibayar</td><td class="text-end text-nowrap">@rupiah($paid)</td></tr>
                <tr class="fw-bold"><td>Sisa tagihan</td><td class="text-end text-nowrap">@rupiah($outstanding)</td></tr>
            </tbody>
        </table>
    </div>
</div>

{{-- Bayar --}}
@if($billing->status === 'unpaid')
    <div class="card mb-3">
        <div class="card-body">
            @if($pending)
                <p class="mb-2">Ada transaksi yang menunggu pembayaran untuk tagihan ini.</p>
                <a href="{{ route('portal.transactions.show', $pending->merchant_order_id) }}" class="btn btn-primary w-100 mb-2">Lanjutkan Pembayaran</a>
            @elseif($payable)
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="fw-semibold">Yang harus dibayar</span>
                    <span class="h4 mb-0 text-primary">@rupiah(ceil($outstanding))</span>
                </div>
                <form action="{{ route('portal.billings.pay', $billing->invoice_number) }}" method="POST" onsubmit="this.querySelector('button').disabled = true;">
                    @csrf
                    <button type="submit" class="btn btn-primary btn-lg w-100">
                        <i class="bx bx-credit-card me-1" aria-hidden="true"></i>Bayar Online
                    </button>
                </form>
                <p class="small text-muted text-center mt-2 mb-0">QRIS, Virtual Account bank, Alfamart, Indomaret, e-wallet.</p>
            @elseif(! $onlineEnabled)
                <p class="mb-0">Pembayaran online belum tersedia. Silakan bayar melalui admin / loket kami.</p>
            @endif
        </div>
    </div>
@endif

{{-- Riwayat pembayaran --}}
<div class="card mb-3">
    <div class="card-body">
        <h2 class="h6">Riwayat pembayaran</h2>
        @forelse($billing->payments as $payment)
            <div class="d-flex justify-content-between py-1 border-bottom small">
                <span>
                    {{ $payment->payment_date?->format('d/m/Y') }} · {{ $payment->methodLabel() }}
                    @if($payment->reference_number)<span class="text-muted d-block">Ref. {{ $payment->reference_number }}</span>@endif
                </span>
                <span class="fw-semibold">@rupiah($payment->amount)</span>
            </div>
        @empty
            <p class="text-muted small mb-0">Belum ada pembayaran.</p>
        @endforelse
    </div>
</div>

<a href="{{ route('portal.billings.invoice', $billing->invoice_number) }}" class="btn btn-outline-secondary w-100">
    <i class="bx bx-printer me-1" aria-hidden="true"></i>Lihat & Cetak Invoice
</a>

@endsection
