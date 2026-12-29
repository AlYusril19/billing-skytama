@extends('layouts.app')

@section('title', 'Laporan Pembayaran')

@php($q = fn (array $override = []) => route('payments.report', array_filter(array_merge(request()->except('page'), $override), fn ($v) => $v !== null && $v !== '')))
@php($canVerify = auth()->user()->can('payments.verify'))
@php($canReconcile = auth()->user()->can('payments.reconcile'))
@php($canManage = auth()->user()->can('payments.manage'))
@php($activeBank = $filters['bank'] ?? null)

@section('content')

<x-page-header title="Laporan Pembayaran"
               subtitle="{{ request('start_date') || request('end_date')
                    ? 'Periode '.(request('start_date') ? \Carbon\Carbon::parse(request('start_date'))->translatedFormat('d M Y') : 'awal').' s/d '.(request('end_date') ? \Carbon\Carbon::parse(request('end_date'))->translatedFormat('d M Y') : 'sekarang')
                    : 'Semua pembayaran yang tercatat' }}">
    <x-slot:actions>
        <a href="{{ route('payments.report', ['start_date' => now()->startOfMonth()->toDateString(), 'end_date' => now()->toDateString()]) }}" class="btn btn-outline-primary">Bulan ini</a>
        <a href="{{ route('payments.report', ['start_date' => now()->toDateString(), 'end_date' => now()->toDateString()]) }}" class="btn btn-outline-primary">Hari ini</a>
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()">
            <i class="bx bx-printer me-1" aria-hidden="true"></i>Cetak
        </button>
    </x-slot:actions>
</x-page-header>

<x-filter :action="route('payments.report')">
    @if($activeBank)<input type="hidden" name="bank" value="{{ $activeBank }}">@endif
    <div class="col-sm-6 col-lg-3">
        <label for="filter-start" class="form-label">Dari tanggal</label>
        <input id="filter-start" type="date" name="start_date" class="form-control" value="{{ request('start_date') }}">
    </div>
    <div class="col-sm-6 col-lg-3">
        <label for="filter-end" class="form-label">Sampai tanggal</label>
        <input id="filter-end" type="date" name="end_date" class="form-control" value="{{ request('end_date') }}">
    </div>
    <div class="col-sm-6 col-lg-3">
        <label for="filter-method" class="form-label">Metode</label>
        <select id="filter-method" name="payment_method" class="form-select js-select2" data-placeholder="Semua metode">
            <option value=""></option>
            @foreach($methods as $value => $label)
                <option value="{{ $value }}" @selected(request('payment_method') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-sm-6 col-lg-3">
        <label for="filter-verification" class="form-label">Status verifikasi</label>
        <select id="filter-verification" name="verification" class="form-select js-select2" data-placeholder="Semua status">
            <option value=""></option>
            <option value="unverified" @selected(request('verification') === 'unverified')>Belum diverifikasi</option>
            <option value="verified" @selected(request('verification') === 'verified')>Sudah diverifikasi</option>
        </select>
    </div>
    <div class="col-sm-6 col-lg-3">
        <label for="filter-destination" class="form-label">Rekening tujuan</label>
        <select id="filter-destination" name="destination_account_id" class="form-select js-select2" data-placeholder="Semua rekening">
            <option value=""></option>
            @foreach($destinationAccounts as $acc)
                <option value="{{ $acc->id }}" @selected(request('destination_account_id') === (string) $acc->id)>{{ $acc->bankLabel() }} {{ $acc->account_number }}{{ $acc->is_active ? '' : ' (nonaktif)' }}</option>
            @endforeach
            <option value="none" @selected(request('destination_account_id') === 'none')>Transfer tanpa rekening tujuan</option>
        </select>
    </div>
    <div class="col-sm-6 col-lg-3">
        <label for="filter-reference" class="form-label">No. referensi</label>
        <input id="filter-reference" type="search" name="reference" class="form-control" value="{{ request('reference') }}" placeholder="mis. TRX123456">
    </div>
    <div class="col-sm-6 col-lg-3">
        @include('billings._period-options')
    </div>
    <x-form.search label="Cari" placeholder="Invoice, pelanggan, no. layanan, atau referensi" col="col-lg-6" />
</x-filter>

{{-- Deretan bank (abjad) — hanya transfer; bisa digabung dengan filter lain. --}}
<div class="card mb-4 d-print-none">
    <div class="card-body py-3">
        <div class="d-flex align-items-center justify-content-between mb-2">
            <span class="small fw-semibold"><i class="bx bx-building-house me-1" aria-hidden="true"></i>Bank asal (transfer)</span>
            @if($activeBank)<a href="{{ $q(['bank' => null]) }}" class="small">Hapus filter bank</a>@endif
        </div>
        <nav class="bank-chips d-flex gap-2 pb-1" aria-label="Filter bank asal">
            <a href="{{ $q(['bank' => null]) }}" class="btn btn-sm text-nowrap {{ $activeBank ? 'btn-outline-primary' : 'btn-primary' }}" @if(! $activeBank) aria-current="true" @endif>
                Semua <span class="badge bg-white text-primary ms-1">{{ $bankChips->sum('count') }}</span>
            </a>
            @foreach($bankChips as $chip)
                <a href="{{ $q(['bank' => $chip['code']]) }}" class="btn btn-sm text-nowrap {{ $activeBank === $chip['code'] ? 'btn-primary' : 'btn-outline-primary' }}" @if($activeBank === $chip['code']) aria-current="true" @endif>
                    {{ $chip['label'] }} <span class="badge {{ $activeBank === $chip['code'] ? 'bg-white text-primary' : 'bg-label-primary' }} ms-1">{{ $chip['count'] }}</span>
                </a>
            @endforeach
        </nav>
    </div>
</div>

{{-- Rekap transfer bank (mengikuti filter aktif). --}}
<x-card title="Rekap Transfer Bank" subtitle="Untuk dicocokkan dengan mutasi rekening. Mengikuti filter yang aktif." class="mb-4">
    <div class="row g-3 mb-3">
        <div class="col-6 col-md-3"><x-stat label="Transaksi transfer" :value="$transfer['count']" icon="bx-transfer" color="info" /></div>
        <div class="col-6 col-md-3"><x-stat label="Uang masuk transfer" :value="$transfer['received']" money icon="bx-wallet" color="info" :hint="$transfer['excess'] > 0 ? 'termasuk Rp '.number_format($transfer['excess'], 0, ',', '.').' ke deposit' : null" /></div>
        <div class="col-6 col-md-3"><x-stat label="Sudah diverifikasi" :value="$transfer['verified']['received']" money icon="bx-check-shield" color="success" :hint="$transfer['verified']['count'].' transaksi'" /></div>
        <div class="col-6 col-md-3"><x-stat label="Belum diverifikasi" :value="$transfer['unverified']['received']" money icon="bx-time" color="warning" :hint="$transfer['unverified']['count'].' transaksi'"
                    :href="$transfer['unverified']['count'] ? $q(['verification' => 'unverified', 'payment_method' => 'transfer']) : null" /></div>
    </div>
    @if($transfer['per_bank']->isNotEmpty())
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <caption class="visually-hidden">Rekap per bank</caption>
                <thead><tr><th>Bank</th><th class="text-end">Transaksi</th><th class="text-end">Tagihan</th><th class="text-end">Kelebihan ke deposit</th><th class="text-end">Uang masuk</th></tr></thead>
                <tbody>
                    @foreach($transfer['per_bank'] as $row)
                        <tr>
                            <td>@if($row['code'])<a href="{{ $q(['bank' => $row['code']]) }}">{{ $row['label'] }}</a>@else <span class="text-muted">{{ $row['label'] }}</span>@endif</td>
                            <td class="text-end">{{ $row['count'] }}</td>
                            <td class="text-end text-nowrap">@rupiah($row['total'])</td>
                            <td class="text-end text-nowrap">@if($row['excess'] > 0)@rupiah($row['excess'])@else<span class="text-muted">-</span>@endif</td>
                            <td class="text-end text-nowrap fw-semibold">@rupiah($row['received'])</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($transfer['per_destination']->isNotEmpty())
            <div class="table-responsive mt-3">
                <table class="table table-sm mb-0">
                    <caption class="visually-hidden">Rekap per rekening tujuan</caption>
                    <thead><tr><th>Rekening tujuan</th><th class="text-end">Transaksi</th><th class="text-end">Tagihan</th><th class="text-end">Kelebihan ke deposit</th><th class="text-end">Uang masuk</th></tr></thead>
                    <tbody>
                        @foreach($transfer['per_destination'] as $row)
                            <tr>
                                <td><a href="{{ $q(['destination_account_id' => $row['account_id'] ?? 'none']) }}" @class(['text-muted' => ! $row['account_id']])>{{ $row['label'] }}</a></td>
                                <td class="text-end">{{ $row['count'] }}</td>
                                <td class="text-end text-nowrap">@rupiah($row['total'])</td>
                                <td class="text-end text-nowrap">@if($row['excess'] > 0)@rupiah($row['excess'])@else<span class="text-muted">-</span>@endif</td>
                                <td class="text-end text-nowrap fw-semibold">@rupiah($row['received'])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @if($transfer['without_reference'] > 0)
            <p class="small text-muted mt-2 mb-0"><i class="bx bx-info-circle" aria-hidden="true"></i> {{ $transfer['without_reference'] }} transfer tanpa nomor referensi.</p>
        @endif
    @endif
</x-card>

{{-- Uang masuk basis kas: deposit dihitung saat diterima; pembayaran dari saldo tidak dihitung lagi. --}}
<x-card title="Uang Masuk (Kas)" subtitle="Mengikuti filter tanggal. Pembayaran dari saldo deposit tidak dihitung lagi karena uangnya sudah masuk saat deposit diterima." class="mb-4">
    <div class="row g-3 small">
        <div class="col-6 col-lg">
            <span class="text-muted d-block">Pembayaran tagihan</span>
            <strong class="fs-6">@rupiah($cash['billing_payments'])</strong>
        </div>
        <div class="col-6 col-lg">
            <span class="text-muted d-block">+ Deposit diterima ({{ $cash['deposit_count'] }})</span>
            <strong class="fs-6">@rupiah($cash['deposit_received'])</strong>
        </div>
        <div class="col-6 col-lg">
            <span class="text-muted d-block">− Refund ({{ $cash['refund_count'] }})</span>
            <strong class="fs-6">@rupiah($cash['refunded'])</strong>
        </div>
        <div class="col-6 col-lg">
            <span class="text-muted d-block">= Uang masuk bersih</span>
            <strong class="fs-5 text-success">@rupiah($cash['net'])</strong>
        </div>
        <div class="col-12 col-lg border-start">
            <span class="text-muted d-block">Info: tagihan dibayar dari saldo</span>
            <strong class="fs-6">@rupiah($cash['deposit_allocated'])</strong>
        </div>
    </div>
</x-card>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Total Pembayaran (filter)" :value="$totalAmount" money icon="bx-wallet" color="success"
                hint="{{ number_format($totalTransactions, 0, ',', '.') }} transaksi" />
    </div>
    @if($excess > 0 || $fromBalance > 0)
        <div class="col-sm-6 col-xl-3">
            <x-stat label="Uang Diterima (filter)" :value="$received" money icon="bx-coin-stack" color="success"
                    hint="termasuk kelebihan ke deposit, tanpa pemakaian saldo" />
        </div>
    @endif
    @foreach($byMethod as $row)
        <div class="col-sm-6 col-xl-3">
            <x-stat :label="$row['label']" :value="$row['total']" money icon="bx-money" color="info"
                    hint="{{ number_format($row['transactions'], 0, ',', '.') }} transaksi" />
        </div>
    @endforeach
</div>

<form action="{{ route('payments.verify-bulk') }}" method="POST" id="bulk-verify">
    @csrf
    @if($canReconcile)
        <div class="d-flex flex-wrap gap-2 align-items-center mb-2 d-print-none">
            <input name="verification_note" class="form-control form-control-sm" style="max-width: 280px;" placeholder="Catatan (mis. mutasi BCA 28/11)" aria-label="Catatan rekonsiliasi">
            <button class="btn btn-sm btn-success" onclick="return confirm('Tandai pembayaran terpilih sudah cocok dengan mutasi bank?')">
                <i class="bx bx-check-double me-1" aria-hidden="true"></i>Verifikasi terpilih
            </button>
            <small class="text-muted">Verifikasi tidak mengubah nominal atau status tagihan.</small>
        </div>
    @endif

    <x-table>
        <caption class="visually-hidden">Daftar pembayaran</caption>
        <thead>
            <tr>
                @if($canReconcile)<th scope="col" class="d-print-none" style="width:32px"><input type="checkbox" class="form-check-input" aria-label="Pilih semua yang belum diverifikasi" onclick="document.querySelectorAll('.pick-payment').forEach(c => c.checked = this.checked)"></th>@endif
                <th scope="col">Tanggal</th>
                <th scope="col">Invoice</th>
                <th scope="col">Pelanggan / Layanan</th>
                <th scope="col">Metode / Bank</th>
                <th scope="col">Referensi</th>
                <th scope="col" class="text-end">Nominal</th>
                <th scope="col">Verifikasi</th>
                <th scope="col">Dicatat oleh</th>
                <th scope="col" class="text-end d-print-none">Aksi</th>
            </tr>
        </thead>
        <tbody>
            @forelse($payments as $payment)
                <tr>
                    @if($canReconcile)
                        <td class="d-print-none">@if(! $payment->isVerified() && $payment->canBeVerifiedBy(auth()->user()))<input type="checkbox" name="payment_ids[]" value="{{ $payment->id }}" class="form-check-input pick-payment" aria-label="Pilih pembayaran {{ $payment->id }}">@endif</td>
                    @endif
                    <td class="text-nowrap">
                        {{ $payment->payment_date->format('d/m/Y') }}
                        @if($payment->transfer_date && ! $payment->transfer_date->isSameDay($payment->payment_date))
                            <small class="text-muted d-block">transfer {{ $payment->transfer_date->format('d/m/Y') }}</small>
                        @endif
                    </td>
                    <td>@if($payment->billing)<a href="{{ route('billings.show', $payment->billing) }}">{{ $payment->billing->invoice_number }}</a>@endif</td>
                    <td>
                        <x-customer-name :customer="$payment->billing?->customer" :name="$payment->billing?->customer_name ?? '-'" />
                        <small class="text-muted d-block">{{ $payment->billing?->service_number }}</small>
                    </td>
                    <td>
                        {{ $payment->methodLabel() }}
                        @if($payment->bankLabel())
                            <small class="d-block fw-semibold">{{ $payment->bankLabel() }}</small>
                            @if($payment->sender_account_name || $payment->sender_account_number)
                                <small class="text-muted d-block">{{ trim($payment->sender_account_name.' '.$payment->sender_account_number) }}</small>
                            @endif
                        @elseif($payment->payment_method === 'transfer')
                            <small class="text-muted d-block">bank tidak tercatat</small>
                        @endif
                        @if($payment->destinationLabel())
                            <small class="text-muted d-block">ke rek. {{ $payment->destinationLabel() }}</small>
                        @elseif($payment->payment_method === 'transfer')
                            <small class="text-warning d-block">rekening tujuan tidak tercatat</small>
                        @endif
                    </td>
                    <td class="small">{{ $payment->reference_number ?: '-' }}</td>
                    <td class="text-end text-nowrap fw-semibold">
                        @rupiah($payment->amount)
                        @if($receipt = $receipts[$payment->id] ?? null)
                            <small class="d-block text-success">Uang diterima @rupiah($receipt['total'])</small>
                            @foreach($receipt['others'] as $part)
                                @php($partUrl = $part['type'] === 'deposit' ? (auth()->user()->can('deposits.view') ? route('deposits.show', $part['id']) : null) : route('billings.show', $part['id']))
                                <small class="d-block text-muted fw-normal">+ @rupiah($part['amount']) ke {{ $part['type'] === 'deposit' ? 'deposit' : '' }} @if($partUrl)<a href="{{ $partUrl }}">{{ $part['number'] }}</a>@else{{ $part['number'] }}@endif</small>
                            @endforeach
                        @endif
                    </td>
                    <td class="small">
                        @if($payment->isVerified())
                            <span class="badge bg-label-success">Terverifikasi</span>
                            <small class="text-muted d-block">{{ $payment->verifier?->name }} · {{ $payment->verified_at->format('d/m H:i') }}</small>
                        @else
                            <span class="badge bg-label-warning">Belum</span>
                        @endif
                    </td>
                    <td class="small">{{ $payment->creator?->name ?? 'Sistem' }}</td>
                    <td class="text-end text-nowrap d-print-none">
                            @unless($payment->isFromDeposit())
                                <a href="{{ route('payments.receipt', $payment) }}" target="_blank" rel="noopener" class="btn btn-sm btn-icon btn-outline-secondary" title="Cetak kwitansi 58mm" aria-label="Cetak kwitansi pembayaran {{ $payment->id }} (tab baru)"><i class="bx bx-printer" aria-hidden="true"></i></a>
                            @endunless
                            <x-comment-link :subject="$payment" label="Diskusi pembayaran" />
                            @if($canVerify && ! $payment->isVerified() && $payment->canBeVerifiedBy(auth()->user()))
                                <button type="submit" form="verify-{{ $payment->id }}" class="btn btn-sm btn-icon btn-outline-success" title="Tandai terverifikasi" aria-label="Verifikasi pembayaran {{ $payment->id }}"><i class="bx bx-check" aria-hidden="true"></i></button>
                            @endif
                            @if($canManage && ! in_array($payment->payment_method, ['deposit', 'duitku'], true))
                                <a href="{{ route('payments.edit', $payment) }}" class="btn btn-sm btn-icon btn-outline-warning" title="Ubah info" aria-label="Ubah info pembayaran {{ $payment->id }}"><i class="bx bx-edit" aria-hidden="true"></i></a>
                            @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="10"><x-empty text="Tidak ada pembayaran pada filter ini." /></td></tr>
            @endforelse
        </tbody>
        @if($payments->isNotEmpty())
            <tfoot>
                <tr>
                    <th scope="row" colspan="{{ $canReconcile ? 6 : 5 }}" class="text-end">Total (semua halaman)</th>
                    <th class="text-end text-nowrap">@rupiah($totalAmount)</th>
                    <th colspan="3"></th>
                </tr>
                @if($excess > 0 || $fromBalance > 0)
                    @foreach(array_filter(['+ Kelebihan bayar masuk deposit' => $excess, '− Dibayar dari saldo deposit (uangnya sudah masuk sebelumnya)' => $fromBalance]) as $label => $value)
                        <tr>
                            <td colspan="{{ $canReconcile ? 6 : 5 }}" class="text-end">{{ $label }}</td>
                            <td class="text-end text-nowrap">@rupiah($value)</td>
                            <td colspan="3"></td>
                        </tr>
                    @endforeach
                    <tr>
                        <th scope="row" colspan="{{ $canReconcile ? 6 : 5 }}" class="text-end">= Uang diterima</th>
                        <th class="text-end text-nowrap text-success">@rupiah($received)</th>
                        <th colspan="3"></th>
                    </tr>
                @endif
            </tfoot>
        @endif
    </x-table>
</form>

@if($canVerify)
    @foreach($payments as $payment)
        @unless($payment->isVerified())
            <form id="verify-{{ $payment->id }}" action="{{ route('payments.verify', $payment) }}" method="POST" class="d-none">@csrf</form>
        @endunless
    @endforeach
@endif

<div class="mt-3 d-print-none">
    {{ $payments->links() }}
</div>

@include('collection.partials.select2')

@push('styles')
<style>
    .bank-chips { overflow-x: auto; scrollbar-width: thin; -webkit-overflow-scrolling: touch; }
</style>
@endpush

@endsection
