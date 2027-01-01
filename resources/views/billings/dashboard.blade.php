@extends('layouts.app')

@section('title', 'Dashboard')

@php
    $periodQuery = array_filter(['billing_period_id' => $billingPeriodId]);
    $hour = now()->hour;
    $greeting = $hour < 11 ? 'Selamat pagi' : ($hour < 15 ? 'Selamat siang' : ($hour < 19 ? 'Selamat sore' : 'Selamat malam'));
    $chart = [
        'labels' => collect($daily)->map(fn ($d) => \Carbon\Carbon::parse($d['date'])->translatedFormat('d M'))->all(),
        'series' => [['name' => 'Uang masuk', 'data' => collect($daily)->pluck('amount')->all()]],
    ];
    $weekTotal = collect($daily)->slice(-7)->sum('amount');
@endphp

@section('content')

<x-page-header title="Dashboard" :subtitle="$greeting.', '.(auth()->user()->name ?? '').'. Ini ringkasan tagihan dan pembayaran.'">
    <x-slot:actions>
        <x-live-indicator interval="30" />
        <a href="{{ route('billing-periods.index') }}" class="btn btn-outline-primary">
            <i class="bx bx-calendar me-1" aria-hidden="true"></i>Periode & Generate
        </a>
        <a href="{{ route('billings.index', ['status' => 'unpaid']) }}" class="btn btn-primary">
            <i class="bx bx-money me-1" aria-hidden="true"></i>Terima Pembayaran
        </a>
    </x-slot:actions>
</x-page-header>

{{-- Muat ulang penuh (grafik & pemantauan live ikut periode baru). --}}
<x-filter :action="route('billings.dashboard')" :live="false">
    <div class="col-md-4">
        <label for="filter-period" class="form-label">Periode</label>
        <select id="filter-period" name="billing_period_id" class="form-select">
            <option value="">Semua periode</option>
            @foreach($billingPeriods as $period)
                <option value="{{ $period->id }}" @selected($billingPeriodId == $period->id)>
                    {{ \Carbon\Carbon::create($period->year, $period->month, 1)->translatedFormat('F Y') }} ({{ $period->code }})
                </option>
            @endforeach
        </select>
    </div>
    @if(request()->filled('village'))
        <input type="hidden" name="village" value="{{ request('village') }}">
    @endif
</x-filter>

{{-- Hari ini: selalu tanpa filter periode. --}}
<div data-live-region="today">
    <h2 class="h6 text-muted text-uppercase mb-2">Hari ini · {{ now()->translatedFormat('l, d F Y') }}</h2>
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <x-stat label="Uang masuk hari ini" :value="$today['collected']" money icon="bx-trending-up" color="success" live-key="today-collected"
                    :hint="$today['collected_count'].' pembayaran'" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat label="Jatuh tempo hari ini" :value="$today['due_today']" icon="bx-calendar-exclamation" color="warning" live-key="today-due"
                    :hint="'sisa Rp '.number_format($today['due_today_amount'], 0, ',', '.')"
                    :href="route('billings.index', ['status' => 'unpaid', 'due_from' => today()->toDateString(), 'due_to' => today()->toDateString()])" />
        </div>
        @if($pendingReceipts !== null)
            <div class="col-sm-6 col-xl-3">
                <x-stat label="Setoran menunggu pengesahan" :value="$pendingReceipts" icon="bx-receipt" :color="$pendingReceipts > 0 ? 'danger' : 'secondary'" live-key="pending-receipts"
                        hint="dari petugas kolektif" :href="route('collection.receipts.index')" />
            </div>
        @else
            <div class="col-sm-6 col-xl-3">
                <x-stat label="Tagihan baru hari ini" :value="$today['new_billings']" icon="bx-file" color="info" live-key="today-new" />
            </div>
        @endif
        @if($network !== null)
            <div class="col-sm-6 col-xl-3">
                <x-stat label="Router online" :value="$network['routers_online'].' / '.$network['routers']" icon="bx-server" live-key="routers"
                        :color="$network['routers_offline'] > 0 ? 'danger' : 'success'"
                        :hint="$network['online'].' PPPoE online'" :href="route('network.dashboard')" />
            </div>
        @else
            <div class="col-sm-6 col-xl-3">
                <x-stat label="Layanan aktif" :value="$activeServices" icon="bx-wifi" color="primary" live-key="active-services"
                        :href="route('services.index', ['status' => 'active'])" />
            </div>
        @endif
    </div>
</div>

@if($received !== null)
<div data-live-region="received">
    @php($receivedLabel = $receivedMonth->translatedFormat('F Y'))
    <h2 class="h6 text-muted text-uppercase mb-1">Menurut pembayaran · {{ $receivedLabel }}</h2>
    <p class="small text-muted mb-2">Uang yang diterima di bulan ini, apa pun bulan tagihannya. Untuk mencocokkan keuangan.</p>
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            @can('payments.reconcile')
                <x-stat label="Uang masuk" :value="$received['masuk']" money icon="bx-wallet" color="success" live-key="received"
                        :hint="'bersih Rp '.number_format($received['bersih'], 0, ',', '.')" :href="route('reports.net-revenue', ['bulan' => $receivedMonth->format('Y-m')])" />
            @else
                <x-stat label="Uang masuk" :value="$received['masuk']" money icon="bx-wallet" color="success" live-key="received" />
            @endcan
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat :label="'Untuk tagihan '.$receivedLabel" :value="$received['tagihan']" money icon="bx-receipt" color="primary" live-key="received-current" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat label="Untuk tagihan bulan lain" :value="$received['bulan_lain']" money icon="bx-history" color="info" live-key="received-other"
                    hint="mis. tunggakan yang dilunasi" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat label="Masuk ke deposit" :value="$received['deposit']" money icon="bx-coin-stack" color="secondary" live-key="received-deposit"
                    :hint="$received['belum_diterima'] > 0 ? 'Tunai belum diterima admin Rp '.number_format($received['belum_diterima'], 0, ',', '.').' (belum dihitung)' : 'bayar di muka / kelebihan'" />
        </div>
    </div>
</div>
@endif

<div data-live-region="summary">
    <h2 class="h6 text-muted text-uppercase mb-1">
        Menurut invoice ·
        {{ $billingPeriodId ? 'Tagihan '.\Carbon\Carbon::create($billingPeriods->firstWhere('id', $billingPeriodId)?->year ?? now()->year, $billingPeriods->firstWhere('id', $billingPeriodId)?->month ?? now()->month, 1)->translatedFormat('F Y') : 'Semua periode' }}
    </h2>
    <p class="small text-muted mb-2">Tagihan periode ini dan yang sudah dibayar, kapan pun uangnya diterima.</p>
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <x-stat label="Total Tagihan" :value="$totalAmount" money icon="bx-receipt" color="primary" live-key="total-amount"
                    hint="{{ number_format($totalBilling, 0, ',', '.') }} billing" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat label="Sudah Dibayar" :value="$totalPaid" money icon="bx-check-circle" color="success" live-key="total-paid"
                    hint="{{ $collectionRate }}% tertagih" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat label="Sisa Tagihan" :value="$totalRemaining" money icon="bx-wallet" color="warning" live-key="total-remaining"
                    :href="route('billings.receivables', $periodQuery)" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat label="Lewat Jatuh Tempo" :value="$totalOverdue" money icon="bx-error" color="danger" live-key="total-overdue"
                    :href="route('billings.receivable-aging', $periodQuery)" />
        </div>
    </div>
</div>

@if($customerStats !== null)
    @include('billings._dashboard-customers', ['stats' => $customerStats, 'periodQuery' => $periodQuery])
@endif

<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <x-card class="h-100">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div>
                    <h2 class="h5 mb-0">Uang masuk 14 hari terakhir</h2>
                    <small class="text-muted">Pembayaran tagihan (tunai, transfer, online, setoran disahkan). Tidak termasuk pemakaian saldo.</small>
                </div>
                <div class="text-end" data-live-region="week-total">
                    <small class="text-muted d-block">7 hari terakhir</small>
                    <strong data-live-value="week-total">@rupiah($weekTotal)</strong>
                </div>
            </div>
            <div data-chart="bar" data-chart-money="1" data-chart-height="260">
                <div data-live-region="daily-chart" hidden>
                    <script type="application/json" data-chart-data>@json($chart)</script>
                </div>
                <div data-chart-canvas class="chart-placeholder" role="img" aria-label="Grafik uang masuk per hari, 14 hari terakhir">
                    {{-- Cadangan tanpa JavaScript / ApexCharts. --}}
                    <ul class="list-unstyled small mb-0">
                        @foreach(array_slice($daily, -7) as $day)
                            <li class="d-flex justify-content-between"><span>{{ \Carbon\Carbon::parse($day['date'])->translatedFormat('D, d M') }}</span><span>@rupiah($day['amount'])</span></li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </x-card>
    </div>

    <div class="col-lg-4">
        <x-card title="Status Billing" class="h-100">
            <div data-live-region="status">
                <div class="mb-3">
                    <div class="d-flex justify-content-between small mb-1">
                        <span>Tingkat penagihan</span>
                        <strong data-live-value="rate">{{ $collectionRate }}%</strong>
                    </div>
                    <div class="progress" style="height: 10px" role="progressbar" aria-label="Tingkat penagihan"
                         aria-valuenow="{{ $collectionRate }}" aria-valuemin="0" aria-valuemax="100">
                        <div class="progress-bar bg-success" style="width: {{ min(100, $collectionRate) }}%"></div>
                    </div>
                </div>

                <ul class="list-unstyled mb-0">
                    @foreach([
                        ['Lunas', $statusCounts['paid'], 'success', ['status' => 'paid']],
                        ['Belum jatuh tempo', $statusCounts['unpaid'], 'warning', ['status' => 'unpaid']],
                        ['Lewat jatuh tempo', $statusCounts['overdue'], 'danger', ['status' => 'overdue']],
                        ['Dibatalkan', $statusCounts['cancelled'], 'secondary', ['status' => 'cancelled']],
                    ] as [$label, $count, $color, $query])
                        <li class="d-flex justify-content-between align-items-center py-2 border-bottom">
                            <span><span class="dash-dot bg-{{ $color }}" aria-hidden="true"></span>{{ $label }}</span>
                            <a href="{{ route('billings.index', $query + $periodQuery) }}" class="fw-semibold" data-live-value="status-{{ $query['status'] }}">
                                {{ number_format($count, 0, ',', '.') }}<span class="visually-hidden"> billing {{ $label }}</span>
                            </a>
                        </li>
                    @endforeach
                    <li class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <span><i class="bx bx-wifi me-2 text-primary" aria-hidden="true"></i>Layanan aktif</span>
                        <a href="{{ route('services.index', ['status' => 'active']) }}" class="fw-semibold" data-live-value="services">{{ number_format($activeServices, 0, ',', '.') }}</a>
                    </li>
                    @can('billings.suspension')
                    <li class="d-flex justify-content-between align-items-center pt-2">
                        <span><i class="bx bx-block me-2 text-danger" aria-hidden="true"></i>Kandidat suspend</span>
                        <a href="{{ route('billings.suspension-review') }}" class="fw-semibold" data-live-value="suspend">{{ number_format($suspensionCandidates, 0, ',', '.') }}</a>
                    </li>
                    @endcan
                </ul>
            </div>
        </x-card>
    </div>
</div>

<x-card>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h5 mb-0">Pembayaran Terbaru</h2>
        @canany(['reports.view', 'payments.view'])
        <a href="{{ route('payments.report') }}" class="btn btn-sm btn-outline-primary">Laporan Pembayaran</a>
        @endcanany
    </div>

    <div data-live-region="recent-payments">
        @if($recentPayments->isEmpty())
            <x-empty text="Belum ada pembayaran." />
        @else
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <caption class="visually-hidden">Pembayaran terbaru</caption>
                    <thead>
                        <tr>
                            <th scope="col">Tanggal bayar</th>
                            <th scope="col">Pelanggan</th>
                            <th scope="col">Invoice</th>
                            <th scope="col">Cara bayar</th>
                            <th scope="col" class="text-end">Nominal</th>
                            <th scope="col">Dicatat</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($recentPayments as $payment)
                            <tr>
                                <td class="text-nowrap">{{ $payment->payment_date?->format('d/m/Y') }}</td>
                                <td>{{ $payment->billing?->customer_name ?? '-' }}</td>
                                <td>
                                    @if($payment->billing)
                                        <a href="{{ route('billings.show', $payment->billing) }}">{{ $payment->billing->invoice_number }}</a>
                                    @endif
                                </td>
                                <td><span class="badge bg-label-secondary">{{ $payment->methodLabel() }}</span></td>
                                <td class="text-end text-nowrap">@rupiah($payment->amount)</td>
                                <td class="small text-muted text-nowrap"><x-time :at="$payment->created_at" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-card>

@endsection

@push('styles')
<style>
    /* Titik warna legenda (Sneat tidak punya .badge-dot). */
    .dash-dot { display: inline-block; width: .5rem; height: .5rem; border-radius: 50%; margin-right: .5rem; vertical-align: .05em; }
</style>
@endpush

@push('scripts')
<script src="{{ asset('assets/vendor/libs/apex-charts/apexcharts.js') }}"></script>
<script src="{{ asset('assets/js/live-charts.js') }}?v={{ @filemtime(public_path('assets/js/live-charts.js')) }}"></script>
@endpush
