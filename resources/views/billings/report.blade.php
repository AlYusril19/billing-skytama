@extends('layouts.app')

@section('content')

<div class="container-fluid">

    <x-page-header
        title="Billing Report"
        subtitle="Laporan tagihan dan pembayaran pelanggan"
    />

    {{-- <div class="mb-4">

        <form
            action="{{ route('billings.suspend-overdue') }}"
            method="POST"
            class="d-inline"
            onsubmit="return confirm(
                'Suspend semua layanan yang sudah melewati batas tunggakan?'
            )"
        >

            @csrf

            <button
                type="submit"
                class="btn btn-danger"
            >
                Suspend Layanan Overdue
            </button>

        </form>

    </div> --}}

    {{-- Filter --}}
    <div class="card mb-4">
        <div class="card-body">

            <form
                action="{{ route('billings.report') }}"
                method="GET"
            >

                <div class="row g-3">

                    <div class="col-md-3">
                        <label class="form-label">
                            Periode Billing
                        </label>

                        <select
                            name="billing_period_id"
                            class="form-select"
                        >
                            <option value="">
                                Semua Periode
                            </option>

                            @foreach($billingPeriods as $period)
                                <option
                                    value="{{ $period->id }}"
                                    @selected(
                                        request('billing_period_id') == $period->id
                                    )
                                >
                                    {{ $period->code }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-2">
                        <label class="form-label">
                            Dari Tanggal
                        </label>

                        <input
                            type="date"
                            name="start_date"
                            class="form-control"
                            value="{{ request('start_date') }}"
                        >
                    </div>

                    <div class="col-md-2">
                        <label class="form-label">
                            Sampai Tanggal
                        </label>

                        <input
                            type="date"
                            name="end_date"
                            class="form-control"
                            value="{{ request('end_date') }}"
                        >
                    </div>

                    <div class="col-md-2">
                        <label class="form-label">
                            Status
                        </label>

                        <select
                            name="status"
                            class="form-select"
                        >
                            <option value="">
                                Semua Status
                            </option>

                            <option
                                value="unpaid"
                                @selected(request('status') === 'unpaid')
                            >
                                Belum Dibayar
                            </option>

                            <option
                                value="paid"
                                @selected(request('status') === 'paid')
                            >
                                Lunas
                            </option>

                            <option
                                value="cancelled"
                                @selected(request('status') === 'cancelled')
                            >
                                Dibatalkan
                            </option>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">
                            Pencarian
                        </label>

                        <input
                            type="text"
                            name="search"
                            class="form-control"
                            placeholder="Invoice / pelanggan / layanan"
                            value="{{ request('search') }}"
                        >
                    </div>

                    <div class="col-12">
                        <button
                            type="submit"
                            class="btn btn-primary"
                        >
                            Filter
                        </button>

                        <a
                            href="{{ route('billings.report') }}"
                            class="btn btn-secondary"
                        >
                            Reset
                        </a>
                    </div>

                </div>

            </form>

        </div>
    </div>


    {{-- Summary --}}
    <div class="row g-3 mb-4">

        <div class="col-md-6 col-xl-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted mb-1">
                        Total Billing
                    </div>

                    <h4 class="mb-0">
                        {{ number_format($totalBilling, 0, ',', '.') }}
                    </h4>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted mb-1">
                        Total Nominal
                    </div>

                    <h4 class="mb-0">
                        Rp {{ number_format($totalAmount, 0, ',', '.') }}
                    </h4>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted mb-1">
                        Sudah Dibayar
                    </div>

                    <h4 class="mb-0">
                        Rp {{ number_format($totalPaid, 0, ',', '.') }}
                    </h4>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted mb-1">
                        Outstanding
                    </div>

                    <h4 class="mb-0">
                        Rp {{ number_format($totalOutstanding, 0, ',', '.') }}
                    </h4>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted mb-1">
                        Billing Overdue
                    </div>

                    <h4 class="mb-0">
                        {{ number_format($totalOverdueBilling, 0, ',', '.') }}
                    </h4>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-3">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted mb-1">
                        Nominal Overdue
                    </div>

                    <h4 class="mb-0">
                        Rp {{ number_format($totalOverdue, 0, ',', '.') }}
                    </h4>
                </div>
            </div>
        </div>

    </div>


    {{-- Detail --}}
    <div class="card">

        <div class="card-header">
            <h5 class="mb-0">
                Detail Billing
            </h5>
        </div>

        <div class="table-responsive">

            <table class="table table-hover mb-0">

                <thead>
                    <tr>
                        <th>No</th>
                        <th>Invoice</th>
                        <th>Pelanggan</th>
                        <th>Layanan</th>
                        <th>Jatuh Tempo</th>
                        <th>Nominal</th>
                        <th>Dibayar</th>
                        <th>Outstanding</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                    @forelse($billings as $billing)

                        @php
                            $totalPaid =
                                $billing->payments_sum_amount ?? 0;

                            $remainingAmount = max(
                                0,
                                $billing->total_amount - $totalPaid
                            );

                            $isOverdue =
                                $billing->status === 'unpaid'
                                && $billing->due_date->isPast();
                        @endphp

                        <tr>

                            <td>
                                {{ $billings->firstItem() + $loop->index }}
                            </td>

                            <td>
                                <a
                                    href="{{ route('billings.show', $billing) }}"
                                >
                                    {{ $billing->invoice_number }}
                                </a>
                            </td>

                            <td>
                                {{ $billing->customer_name }}
                            </td>

                            <td>
                                {{ $billing->service_number }}
                            </td>

                            <td>
                                {{ $billing->due_date->format('d/m/Y') }}
                            </td>

                            <td>
                                Rp {{ number_format($billing->total_amount, 0, ',', '.') }}
                            </td>

                            <td>
                                Rp {{ number_format($totalPaid, 0, ',', '.') }}
                            </td>

                            <td>
                                Rp {{ number_format($remainingAmount, 0, ',', '.') }}
                            </td>

                            <td>

                                @if($billing->status === 'paid')

                                    <span class="badge bg-success">
                                        Lunas
                                    </span>

                                @elseif($billing->status === 'cancelled')

                                    <span class="badge bg-secondary">
                                        Dibatalkan
                                    </span>

                                @elseif($isOverdue)

                                    <span class="badge bg-danger">
                                        Overdue
                                    </span>

                                @else

                                    <span class="badge bg-warning text-dark">
                                        Belum Dibayar
                                    </span>

                                @endif

                            </td>

                        </tr>

                    @empty

                        <tr>
                            <td
                                colspan="9"
                                class="text-center py-4"
                            >
                                Belum ada data billing.
                            </td>
                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        @if($billings->hasPages())

            <div class="card-footer">
                {{ $billings->links() }}
            </div>

        @endif

    </div>

</div>

@endsection