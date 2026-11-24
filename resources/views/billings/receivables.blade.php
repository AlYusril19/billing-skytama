@extends('layouts.app')

@section('title', 'Tunggakan Pelanggan')

@section('content')

<x-page-header
    title="Tunggakan Pelanggan"
    subtitle="Daftar billing yang belum lunas">
</x-page-header>

<div class="card">

    <div class="card-body">

        {{-- Filter --}}
        <form
            action="{{ route('billings.receivables') }}"
            method="GET"
            class="mb-4">

            <div class="row">

                <div class="col-md-4 mb-3">

                    <label class="form-label">
                        Cari
                    </label>

                    <input
                        type="text"
                        name="search"
                        class="form-control"
                        value="{{ request('search') }}"
                        placeholder="Pelanggan / layanan / invoice">

                </div>

                <div class="col-md-4 mb-3">

                    <label class="form-label">
                        Periode
                    </label>

                    <select
                        name="billing_period_id"
                        class="form-select">

                        <option value="">
                            Semua Periode
                        </option>

                        @foreach($billingPeriods as $period)

                            <option
                                value="{{ $period->id }}"
                                @selected(request('billing_period_id') == $period->id)>

                                {{ $period->code }}

                            </option>

                        @endforeach

                    </select>

                </div>

                <div class="col-md-4 mb-3 d-flex align-items-end">

                    <button
                        type="submit"
                        class="btn btn-primary me-2">

                        Filter

                    </button>

                    <a
                        href="{{ route('billings.receivables') }}"
                        class="btn btn-secondary">

                        Reset

                    </a>

                </div>

            </div>

        </form>

        {{-- Table --}}
        <div class="table-responsive">

            <table class="table table-bordered table-hover">

                <thead>

                    <tr>

                        <th>No</th>
                        <th>Invoice</th>
                        <th>Pelanggan</th>
                        <th>Layanan</th>
                        <th>Total</th>
                        <th>Dibayar</th>
                        <th>Sisa</th>
                        <th>Jatuh Tempo</th>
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
                        @endphp

                        <tr>

                            <td>
                                {{ $billings->firstItem() + $loop->index }}
                            </td>

                            <td>

                                <a
                                    href="{{ route('billings.show', $billing) }}">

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
                                Rp {{ number_format($billing->total_amount, 0, ',', '.') }}
                            </td>

                            <td>
                                Rp {{ number_format($totalPaid, 0, ',', '.') }}
                            </td>

                            <td class="fw-bold">

                                Rp {{ number_format($remainingAmount, 0, ',', '.') }}

                            </td>

                            <td>
                                {{ $billing->due_date->format('d-m-Y') }}
                            </td>

                            <td>

                                @if($billing->due_date->isPast())

                                    <span class="badge bg-danger">
                                        Overdue
                                    </span>

                                @else

                                    <span class="badge bg-warning text-dark">
                                        Unpaid
                                    </span>

                                @endif

                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td
                                colspan="9"
                                class="text-center">

                                Tidak ada tunggakan.

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        {{ $billings->links() }}

    </div>

</div>

@endsection