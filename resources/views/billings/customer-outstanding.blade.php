@extends('layouts.app')

@section('content')

<div class="container-fluid">

    <x-page-header
        title="Customer Outstanding"
        subtitle="Tagihan pelanggan yang masih memiliki tunggakan"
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

    </div>


    {{-- Filter --}}
    <div class="card mb-4">

        <div class="card-body">

            <form
                action="{{ route('customers.outstanding', $customer) }}"
                method="GET"
            >

                <div class="row g-3">

                    <div class="col-md-4">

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

                    <div class="col-md-5">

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
                            href="{{ route('customers.outstanding', $customer) }}"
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
                        Billing Outstanding
                    </div>

                    <h4 class="mb-0">
                        {{ number_format(
                            $totalOutstandingBilling,
                            0,
                            ',',
                            '.'
                        ) }}
                    </h4>

                </div>

            </div>

        </div>


        <div class="col-md-6 col-xl-3">

            <div class="card h-100">

                <div class="card-body">

                    <div class="text-muted mb-1">
                        Total Outstanding
                    </div>

                    <h4 class="mb-0">
                        Rp {{ number_format(
                            $totalOutstandingAmount,
                            0,
                            ',',
                            '.'
                        ) }}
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
                        {{ number_format(
                            $totalOverdueBilling,
                            0,
                            ',',
                            '.'
                        ) }}
                    </h4>

                </div>

            </div>

        </div>


        <div class="col-md-6 col-xl-3">

            <div class="card h-100">

                <div class="card-body">

                    <div class="text-muted mb-1">
                        Total Overdue
                    </div>

                    <h4 class="mb-0">
                        Rp {{ number_format(
                            $totalOverdueAmount,
                            0,
                            ',',
                            '.'
                        ) }}
                    </h4>

                </div>

            </div>

        </div>

    </div>


    {{-- Outstanding Detail --}}
    <div class="card">

        <div class="card-header">

            <h5 class="mb-0">
                Detail Outstanding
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
                                $billing->due_date->isPast();

                        @endphp

                        @if($outstanding <= 0)
                            @continue
                        @endif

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
                                <strong>
                                    Rp {{ number_format(
                                        $outstanding,
                                        0,
                                        ',',
                                        '.'
                                    ) }}
                                </strong>
                            </td>

                            <td>

                                @if($overdue)

                                    <span class="badge bg-danger">
                                        Overdue
                                    </span>

                                @else

                                    <span class="badge bg-warning text-dark">
                                        Belum Jatuh Tempo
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
                                Customer tidak memiliki outstanding.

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