@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')

<x-page-header title="Dashboard" subtitle="Ringkasan tagihan dan pembayaran">
    <x-slot:actions>
        <a href="{{ route('billing-periods.index') }}" class="btn btn-outline-primary">
            <i class="bx bx-calendar me-1" aria-hidden="true"></i>Periode & Generate
        </a>
        <a href="{{ route('billings.index', ['status' => 'unpaid']) }}" class="btn btn-primary">
            <i class="bx bx-money me-1" aria-hidden="true"></i>Terima Pembayaran
        </a>
    </x-slot:actions>
</x-page-header>

<x-filter :action="route('billings.dashboard')">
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
</x-filter>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Total Tagihan" :value="$totalAmount" money icon="bx-receipt" color="primary"
                hint="{{ number_format($totalBilling, 0, ',', '.') }} billing" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Sudah Dibayar" :value="$totalPaid" money icon="bx-check-circle" color="success"
                hint="{{ $collectionRate }}% tertagih" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Sisa Tagihan" :value="$totalRemaining" money icon="bx-wallet" color="warning"
                :href="route('billings.receivables', array_filter(['billing_period_id' => $billingPeriodId]))" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Lewat Jatuh Tempo" :value="$totalOverdue" money icon="bx-error" color="danger"
                :href="route('billings.receivable-aging', array_filter(['billing_period_id' => $billingPeriodId]))" />
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-5">
        <x-card title="Status Billing" class="h-100">
            <div class="mb-3">
                <div class="d-flex justify-content-between small mb-1">
                    <span>Tingkat penagihan</span>
                    <strong>{{ $collectionRate }}%</strong>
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
                        <span><span class="badge badge-dot bg-{{ $color }} me-2" aria-hidden="true"></span>{{ $label }}</span>
                        <a href="{{ route('billings.index', $query + array_filter(['billing_period_id' => $billingPeriodId])) }}" class="fw-semibold">
                            {{ number_format($count, 0, ',', '.') }}<span class="visually-hidden"> billing {{ $label }}</span>
                        </a>
                    </li>
                @endforeach
                <li class="d-flex justify-content-between align-items-center py-2 border-bottom">
                    <span><i class="bx bx-wifi me-2 text-primary" aria-hidden="true"></i>Layanan aktif</span>
                    <a href="{{ route('services.index', ['status' => 'active']) }}" class="fw-semibold">{{ number_format($activeServices, 0, ',', '.') }}</a>
                </li>
                @can('billings.suspension')
                <li class="d-flex justify-content-between align-items-center pt-2">
                    <span><i class="bx bx-block me-2 text-danger" aria-hidden="true"></i>Kandidat suspend</span>
                    <a href="{{ route('billings.suspension-review') }}" class="fw-semibold">{{ number_format($suspensionCandidates, 0, ',', '.') }}</a>
                </li>
                @endcan
            </ul>
        </x-card>
    </div>

    <div class="col-lg-7">
        <x-card class="h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h5 mb-0">Pembayaran Terbaru</h2>
                @can('reports.view')
                <a href="{{ route('payments.report') }}" class="btn btn-sm btn-outline-primary">Laporan Pembayaran</a>
                @endcan
            </div>

            @if($recentPayments->isEmpty())
                <x-empty text="Belum ada pembayaran." />
            @else
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <caption class="visually-hidden">Enam pembayaran terbaru</caption>
                        <thead>
                            <tr>
                                <th scope="col">Tanggal</th>
                                <th scope="col">Pelanggan</th>
                                <th scope="col">Invoice</th>
                                <th scope="col" class="text-end">Nominal</th>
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
                                    <td class="text-end text-nowrap">@rupiah($payment->amount)</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>
    </div>
</div>

@endsection
