@extends('layouts.app')

@section('title', 'Terima Tunai')

@section('content')

@php($pending = $tab === 'belum')
<x-page-header title="Terima Tunai"
               :subtitle="$seesAll ? 'Tunai dari pelanggan yang dicatat operator, kasir, atau owner. Masuk kas finance setelah admin menekan Terima.' : 'Tunai dari pelanggan yang Anda catat dan belum diterima admin.'" />

<div class="d-flex flex-wrap gap-2 mb-3">
    <a href="{{ route('cash-handover.index') }}" class="btn btn-sm {{ $pending ? 'btn-primary' : 'btn-outline-primary' }}" @if($pending) aria-current="page" @endif>Belum diterima</a>
    <a href="{{ route('cash-handover.index', ['tab' => 'diterima']) }}" class="btn btn-sm {{ $pending ? 'btn-outline-primary' : 'btn-primary' }}" @unless($pending) aria-current="page" @endunless>Sudah diterima ({{ \App\Services\Finance\CashHandoverService::HISTORY_DAYS }} hari)</a>
</div>

<div class="row g-3 mb-3">
    <div class="col-sm-6 col-xl-4">
        <x-stat :label="$pending ? ($seesAll ? 'Total belum diterima' : 'Tunai yang Anda catat') : 'Total sudah diterima'" :value="$groups->sum('total')" money icon="bx-wallet" :color="$pending ? 'warning' : 'success'" :hint="$groups->sum('count').' transaksi'" />
    </div>
</div>

@if($canReceive && $pending && $groups->count() > 1)
    <form action="{{ route('cash-handover.receive') }}" method="POST" class="mb-3" onsubmit="return confirm(this.dataset.confirm)"
          data-confirm="Terima Rp {{ number_format($groups->sum('total'), 0, ',', '.') }} untuk {{ $groups->count() }} hari ({{ $groups->first()['day']->translatedFormat('d M') }} s.d. {{ $groups->last()['day']->translatedFormat('d M Y') }})? Uangnya akan masuk kas finance.">
        @csrf
        <input type="hidden" name="transaksi" value="{{ $groups->pluck('keys')->implode(',') }}">
        <button class="btn btn-success"><i class="bx bx-check-double me-1" aria-hidden="true"></i>Terima semua ({{ $groups->count() }} hari)</button>
    </form>
@endif

@forelse($groups as $i => $g)
    <div class="card mb-3">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div>
                    <h2 class="h6 mb-1">{{ $g['day']->translatedFormat('l, d F Y') }}</h2>
                    <div class="small text-muted">
                        {{ $g['count'] }} transaksi
                        @unless($pending) · diterima {{ $g['received']->translatedFormat('d F Y') }} oleh {{ $g['verifier'] ?? '-' }}@endunless
                    </div>
                    @if($pending && $g['days'] > 1)
                        <span class="badge bg-label-danger mt-1">Sudah {{ $g['days'] }} hari</span>
                    @endif
                </div>
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <span class="h5 mb-0 text-nowrap">@rupiah($g['total'])</span>
                    @if($canReceive && $pending)
                        <form action="{{ route('cash-handover.receive') }}" method="POST" onsubmit="return confirm(this.dataset.confirm)"
                              data-confirm="Terima Rp {{ number_format($g['total'], 0, ',', '.') }} untuk {{ $g['day']->translatedFormat('l, d F Y') }}? Uangnya akan masuk kas finance.">
                            @csrf
                            <input type="hidden" name="transaksi" value="{{ $g['keys'] }}">
                            <button class="btn btn-success"><i class="bx bx-check me-1" aria-hidden="true"></i>Terima<span class="visually-hidden"> tunai {{ $g['day']->translatedFormat('d F Y') }}</span></button>
                        </form>
                    @endif
                </div>
            </div>

            <div class="small text-muted mt-3">Dicatat oleh</div>
            @foreach($g['people'] as $p)
            <details class="border-top py-2">
                <summary>{{ $p['name'] }} · <span class="text-nowrap">@rupiah($p['total'])</span> <small class="text-muted text-nowrap">{{ $p['count'] }} transaksi</small></summary>
                <div class="table-responsive mt-2">
                    <table class="table table-sm">
                        <caption class="visually-hidden">Tunai yang dicatat {{ $p['name'] }} {{ $g['date'] }}</caption>
                        <thead><tr><th scope="col">Waktu</th><th scope="col">Pelanggan</th><th scope="col">Untuk</th><th scope="col" class="text-end">Nominal</th></tr></thead>
                        <tbody>
                            @foreach($p['items'] as $m)
                                @php($isPayment = $m instanceof \App\Models\Payment)
                                @php($customer = $isPayment ? $m->billing?->customer : $m->customer)
                                @php($paid = $isPayment ? $m->payment_date : $m->received_date)
                                @php($recorded = $m->created_at->copy()->setTimezone(\App\Services\Receipts\ReceiptPrintGuard::OFFICE_TIMEZONE))
                                <tr>
                                    <td class="text-nowrap">{{ $recorded->format('d/m H:i') }}
                                        @if($paid->toDateString() < $recorded->copy()->subDay()->toDateString())<small class="d-block text-muted">tgl. bayar {{ $paid->format('d/m/Y') }}</small>@endif
                                    </td>
                                    <td><x-customer-name :customer="$customer" :name="$isPayment ? $m->billing?->customer_name : null" /></td>
                                    <td>{{ $isPayment ? $m->billing?->invoice_number : 'Titipan '.$m->deposit_number }}</td>
                                    <td class="text-end text-nowrap">@rupiah($m->amount)</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
            @endforeach
            @if($canReceive && ! $pending)
                <form action="{{ route('cash-handover.undo') }}" method="POST" class="row g-2 align-items-end mt-1">
                    @csrf
                    <input type="hidden" name="transaksi" value="{{ $g['keys'] }}">
                    <div class="col-md-8">
                        <label for="undo-{{ $i }}" class="form-label">Salah centang? Tulis alasannya</label>
                        <input id="undo-{{ $i }}" name="alasan" class="form-control form-control-sm" maxlength="500" required aria-describedby="undo-help-{{ $i }}">
                    </div>
                    <div class="col-md-4"><button class="btn btn-sm btn-outline-danger">Batalkan penerimaan</button></div>
                    <p id="undo-help-{{ $i }}" class="col-12 small text-muted mb-0">Kalau uang ini sudah masuk buku di web finance, finance perlu memeriksanya di sana.</p>
                </form>
            @endif
        </div>
    </div>
@empty
    <x-card><x-empty :text="$pending ? 'Tidak ada tunai yang belum diterima.' : 'Belum ada tunai yang diterima.'" /></x-card>
@endforelse

@if($admins->isNotEmpty())
    <x-card title="Tunai yang dicatat admin bulan ini" class="mt-4">
        <p class="small text-muted">Langsung masuk kas finance, tidak perlu dicentang.</p>
        <div class="table-responsive">
            <table class="table table-sm">
                <caption class="visually-hidden">Tunai yang dicatat admin bulan ini</caption>
                <thead><tr><th scope="col">Admin</th><th scope="col" class="text-end">Transaksi</th><th scope="col" class="text-end">Total</th></tr></thead>
                <tbody>
                    @foreach($admins as $a)
                        <tr><td>{{ $a['name'] }}</td><td class="text-end">{{ $a['count'] }}</td><td class="text-end text-nowrap">@rupiah($a['total'])</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-card>
@endif

@endsection
