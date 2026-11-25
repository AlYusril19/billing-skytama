@extends('layouts.app')

@section('title', 'Billing '.$billing->invoice_number)

@section('content')

<x-page-header :title="'Billing '.$billing->invoice_number"
               subtitle="{{ $billing->customer_name }} · {{ \Carbon\Carbon::create($billing->billingPeriod->year, $billing->billingPeriod->month, 1)->translatedFormat('F Y') }}">
    <x-slot:actions>
        @if($billing->customer)
            <a href="{{ route('customers.billing-history', $billing->customer) }}" class="btn btn-outline-secondary">
                <i class="bx bx-history me-1" aria-hidden="true"></i>Riwayat Pelanggan
            </a>
        @endif
        <a href="{{ route('billings.invoice', $billing) }}" target="_blank" rel="noopener" class="btn btn-outline-primary">
            <i class="bx bx-printer me-1" aria-hidden="true"></i>Invoice<span class="visually-hidden"> (tab baru)</span>
        </a>
        @can('notifications.remind')
        @if($billing->status === 'unpaid' && $whatsappEnabled)
            <form action="{{ route('billings.remind', $billing) }}" method="POST" class="d-inline"
                  onsubmit="return confirm('Kirim pengingat WhatsApp ke {{ addslashes($billing->customer?->phone ?? '') }}?')">
                @csrf
                <button type="submit" class="btn btn-outline-success">
                    <i class="bx bxl-whatsapp me-1" aria-hidden="true"></i>Kirim Pengingat
                </button>
            </form>
        @endif
        @endcan
        @can('payments.create')
        @if($billing->status === 'unpaid')
            <a href="{{ route('billings.payments.create', $billing) }}" class="btn btn-success">
                <i class="bx bx-money me-1" aria-hidden="true"></i>Catat Pembayaran
            </a>
        @endif
        @endcan
    </x-slot:actions>
</x-page-header>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card h-100"><div class="card-body">
            <p class="text-muted small mb-1">Status</p>
            <x-status-badge type="billing" :status="$billing->status" :overdue="$billing->isOverdue()" class="fs-6" />
            @if($billing->isOverdue())
                <small class="text-danger d-block mt-1">{{ $billing->daysPastDue() }} hari lewat jatuh tempo</small>
            @elseif($billing->paid_at)
                <small class="text-muted d-block mt-1">Lunas {{ $billing->paid_at->format('d/m/Y') }}</small>
            @endif
        </div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Total Tagihan" :value="$billing->total_amount" money icon="bx-receipt" color="primary"
                hint="Jatuh tempo {{ $billing->due_date->format('d/m/Y') }}" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Sudah Dibayar" :value="$totalPaid" money icon="bx-check-circle" color="success" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Sisa Tagihan" :value="$billing->outstandingAmount()" money icon="bx-wallet"
                :color="$billing->outstandingAmount() > 0 ? 'warning' : 'success'" />
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-5">
        <x-card title="Informasi Tagihan" class="mb-4">
            <dl class="row small mb-0">
                <dt class="col-5 text-muted fw-normal">Pelanggan</dt>
                <dd class="col-7">
                    @if($billing->customer)
                        <a href="{{ route('customers.show', $billing->customer) }}">{{ $billing->customer_name }}</a>
                        @if($billing->customer->trashed())<span class="badge bg-label-secondary ms-1">Arsip</span>@endif
                        <br><a href="tel:{{ $billing->customer->phone }}" class="text-muted">{{ $billing->customer->phone }}</a>
                    @else
                        {{ $billing->customer_name }}
                    @endif
                </dd>

                <dt class="col-5 text-muted fw-normal">No. Layanan</dt>
                <dd class="col-7">{{ $billing->service_number }}</dd>

                <dt class="col-5 text-muted fw-normal">Paket</dt>
                <dd class="col-7">{{ $billing->package_name }}</dd>

                <dt class="col-5 text-muted fw-normal">Periode</dt>
                <dd class="col-7">{{ $billing->billingPeriod->code }}</dd>

                <dt class="col-5 text-muted fw-normal">Jatuh Tempo</dt>
                <dd class="col-7">{{ $billing->due_date->translatedFormat('d F Y') }}</dd>

                @if($billing->notes)
                    <dt class="col-5 text-muted fw-normal">Catatan</dt>
                    <dd class="col-7">{{ $billing->notes }}</dd>
                @endif
            </dl>
        </x-card>

        <x-card title="Rincian">
            <table class="table table-sm mb-0">
                <caption class="visually-hidden">Rincian tagihan</caption>
                <tbody>
                    <tr><th scope="row" class="fw-normal">Biaya bulanan</th><td class="text-end">@rupiah($billing->monthly_price)</td></tr>
                    @if((float) $billing->installation_fee > 0)
                        <tr><th scope="row" class="fw-normal">Biaya instalasi</th><td class="text-end">@rupiah($billing->installation_fee)</td></tr>
                    @endif
                    @if((float) $billing->discount > 0)
                        <tr><th scope="row" class="fw-normal">Diskon</th><td class="text-end">− @rupiah($billing->discount)</td></tr>
                    @endif
                    @if((float) $billing->tax > 0)
                        <tr><th scope="row" class="fw-normal">Pajak</th><td class="text-end">@rupiah($billing->tax)</td></tr>
                    @endif
                    <tr class="fw-semibold"><th scope="row">Total</th><td class="text-end">@rupiah($billing->total_amount)</td></tr>
                </tbody>
            </table>
        </x-card>
    </div>

    <div class="col-lg-7">
        <x-card>
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h5 mb-0">Riwayat Pembayaran</h2>
                @can('payments.create')
                @if($billing->status === 'unpaid')
                    <a href="{{ route('billings.payments.create', $billing) }}" class="btn btn-sm btn-success">
                        <i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah
                    </a>
                @endif
                @endcan
            </div>

            @if($billing->payments->isEmpty())
                <x-empty text="Belum ada pembayaran." />
            @else
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <caption class="visually-hidden">Riwayat pembayaran</caption>
                        <thead>
                            <tr>
                                <th scope="col">Tanggal</th>
                                <th scope="col">Metode</th>
                                <th scope="col">Referensi / Catatan</th>
                                <th scope="col" class="text-end">Nominal</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($billing->payments->sortBy('payment_date') as $payment)
                                <tr>
                                    <td class="text-nowrap">{{ $payment->payment_date->format('d/m/Y') }}</td>
                                    <td>{{ $payment->methodLabel() }}</td>
                                    <td>
                                        {{ $payment->reference_number ?: '-' }}
                                        @if($payment->notes)<small class="text-muted d-block">{{ $payment->notes }}</small>@endif
                                    </td>
                                    <td class="text-end text-nowrap">@rupiah($payment->amount)</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <th scope="row" colspan="3" class="text-end">Total dibayar</th>
                                <th class="text-end text-nowrap">@rupiah($totalPaid)</th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </x-card>

        @can('payments.online')
        <x-card class="mt-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h5 mb-0">Pembayaran Online</h2>
                <a href="{{ route('online-payments.index', ['search' => $billing->invoice_number]) }}" class="small">Lihat semua</a>
            </div>

            @if(! $onlineEnabled)
                <p class="text-muted small mb-0">Pembayaran online (Duitku) belum diaktifkan. Lihat <code>docs/OPERATIONS.md</code>.</p>
            @elseif($payLink)
                <label for="pay-link" class="form-label small">Link bayar untuk pelanggan</label>
                <div class="input-group input-group-sm mb-2">
                    <input id="pay-link" type="text" class="form-control" value="{{ $payLink }}" readonly>
                    <button type="button" class="btn btn-outline-primary" data-copy="#pay-link">
                        <i class="bx bx-copy me-1" aria-hidden="true"></i>Salin
                    </button>
                </div>
                <p class="small text-muted mb-3">
                    Kirim lewat WhatsApp, atau tambahkan kode <code>{link_bayar}</code> pada template pengingat di Konfigurasi.
                    Pembayaran yang berhasil tercatat otomatis.
                </p>
            @else
                <p class="text-muted small mb-3">Tagihan sudah lunas / tidak dapat dibayar online.</p>
            @endif

            @if($onlinePayments->isNotEmpty())
                <ul class="list-unstyled mb-0">
                    @foreach($onlinePayments as $online)
                        <li class="d-flex justify-content-between align-items-start border-top py-2 small gap-2">
                            <div>
                                <span class="fw-semibold">{{ $online->merchant_order_id }}</span>
                                <span class="d-block text-muted">
                                    @rupiah($online->amount) · {{ $online->paymentCodeLabel() }} · {{ $online->created_at->format('d/m/Y H:i') }}
                                </span>
                                @if($online->needs_review)
                                    <span class="d-block text-danger">{{ $online->review_note }}</span>
                                @endif
                            </div>
                            <div class="text-end">
                                <x-status-badge type="online" :status="$online->status" />
                                @if($online->status === 'pending')
                                    <form action="{{ route('online-payments.check', $online) }}" method="POST" class="mt-1">
                                        @csrf
                                        <button type="submit" class="btn btn-link btn-sm p-0">Cek Status<span class="visually-hidden"> {{ $online->merchant_order_id }}</span></button>
                                    </form>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
        @endcan
        <x-card class="mt-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h5 mb-0">Notifikasi</h2>
                @can('notifications.view')
                <a href="{{ route('notifications.index', ['search' => $billing->invoice_number]) }}" class="small">Lihat semua</a>
                @endcan
            </div>

            @if($notifications->isEmpty())
                <p class="text-muted small mb-0">
                    Belum ada notifikasi untuk tagihan ini.
                    @unless($whatsappEnabled)
                        Notifikasi WhatsApp masih nonaktif — aktifkan di <a href="{{ route('configurations.index') }}#notifikasi">Konfigurasi</a>.
                    @endunless
                </p>
            @else
                <ul class="list-unstyled mb-0 small">
                    @foreach($notifications as $log)
                        <li class="d-flex justify-content-between gap-2 py-2 {{ $loop->last ? '' : 'border-bottom' }}">
                            <span>
                                <i class="bx {{ $log->channel === 'whatsapp' ? 'bxl-whatsapp' : 'bxl-telegram' }}" aria-hidden="true"></i>
                                {{ $log->typeLabel() }}
                                <span class="text-muted">· {{ $log->created_at->format('d/m/Y H:i') }}</span>
                            </span>
                            <x-status-badge type="notification" :status="$log->status" />
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
    </div>
</div>

@push('scripts')
<script>
    document.querySelectorAll('[data-copy]').forEach(function (button) {
        button.addEventListener('click', function () {
            var input = document.querySelector(button.dataset.copy);
            input.select();
            var done = function () { button.innerHTML = '<i class="bx bx-check me-1" aria-hidden="true"></i>Tersalin'; };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(input.value).then(done);
            } else {
                document.execCommand('copy');
                done();
            }
        });
    });
</script>
@endpush

@endsection
