@extends('layouts.app')

@section('content')

<div class="container-fluid">

    <x-page-header
        title="Billing History"
        subtitle="Riwayat tagihan pelanggan"
    />

    {{-- Customer --}}
    <div class="card mb-4">
        <div class="card-body">

            <h5 class="mb-1">
                {{ $customer->name }}
            </h5>

            @if($customer->phone)
                <div class="text-muted">
                    {{ $customer->phone }}
                </div>
            @endif

        </div>
        <a
            href="{{ route('customers.outstanding', $customer) }}"
            class="btn btn-outline-danger"
        >
            Lihat Outstanding
        </a>
    </div>

    {{-- Filter --}}
    <div class="card mb-4">

        <div class="card-body">

            <form
                action="{{ route('customers.billing-history', $customer) }}"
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
                            Status
                        </label>

                        <select
                            name="status"
                            class="form-select"
                        >

                            <option value="">
                                Semua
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

                    <div class="col-md-4">

                        <label class="form-label">
                            Pencarian
                        </label>

                        <input
                            type="text"
                            name="search"
                            class="form-control"
                            placeholder="Invoice / nomor layanan"
                            value="{{ request('search') }}"
                        >

                    </div>

                    <div class="col-md-3 d-flex align-items-end">

                        <button
                            type="submit"
                            class="btn btn-primary me-2"
                        >
                            Filter
                        </button>

                        <a
                            href="{{ route('customers.billing-history', $customer) }}"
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
                        Total Tagihan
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
                        Total Dibayar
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
                        Overdue
                    </div>

                    <h4 class="mb-0">
                        Rp {{ number_format($totalOverdue, 0, ',', '.') }}
                    </h4>

                </div>
            </div>

        </div>

    </div>

    {{-- Billing History --}}
    <div class="card">

        <div class="card-header">
            <h5 class="mb-0">
                Riwayat Billing
            </h5>
        </div>

        <div class="table-responsive">

            <table class="table table-hover mb-0">

                <thead>

                    <tr>
                        <th>No</th>
                        <th>Invoice</th>
                        <th>Layanan</th>
                        <th>Periode</th>
                        <th>Jatuh Tempo</th>
                        <th>Tagihan</th>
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

                            $outstanding = max(
                                0,
                                $billing->total_amount - $totalPaid
                            );

                            $overdue =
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
                                {{ $billing->service_number }}
                            </td>

                            <td>
                                {{ $billing->billingPeriod->code ?? '-' }}
                            </td>

                            <td>
                                {{ $billing->due_date->format('d/m/Y') }}
                            </td>

                            <td>
                                Rp {{ number_format(
                                    $billing->total_amount,
                                    0,
                                    ',',
                                    '.'
                                ) }}
                            </td>

                            <td>
                                Rp {{ number_format(
                                    $totalPaid,
                                    0,
                                    ',',
                                    '.'
                                ) }}
                            </td>

                            <td>
                                Rp {{ number_format(
                                    $outstanding,
                                    0,
                                    ',',
                                    '.'
                                ) }}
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

                                @elseif($overdue)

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
                                Belum ada riwayat billing.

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