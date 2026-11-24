@extends('layouts.app')

@section('title', 'Payment Report')

@section('content')

<x-page-header
    title="Payment Report"
    subtitle="Laporan pembayaran pelanggan">
</x-page-header>

<div class="card">

    <div class="card-body">

        {{-- Filter --}}
        <form
            action="{{ route('payments.report') }}"
            method="GET"
            class="mb-4">

            <div class="row">

                <div class="col-md-3 mb-3">

                    <label class="form-label">
                        Tanggal Mulai
                    </label>

                    <input
                        type="date"
                        name="start_date"
                        class="form-control"
                        value="{{ request('start_date') }}">

                </div>

                <div class="col-md-3 mb-3">

                    <label class="form-label">
                        Tanggal Akhir
                    </label>

                    <input
                        type="date"
                        name="end_date"
                        class="form-control"
                        value="{{ request('end_date') }}">

                </div>

                <div class="col-md-3 mb-3">

                    <label class="form-label">
                        Periode Billing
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

                <div class="col-md-3 mb-3">

                    <label class="form-label">
                        Metode Pembayaran
                    </label>

                    <select
                        name="payment_method"
                        class="form-select">

                        <option value="">
                            Semua Metode
                        </option>

                        <option
                            value="cash"
                            @selected(request('payment_method') === 'cash')>

                            Cash

                        </option>

                        <option
                            value="transfer"
                            @selected(request('payment_method') === 'transfer')>

                            Transfer

                        </option>

                        <option
                            value="qris"
                            @selected(request('payment_method') === 'qris')>

                            QRIS

                        </option>

                        <option
                            value="other"
                            @selected(request('payment_method') === 'other')>

                            Lainnya

                        </option>

                    </select>

                </div>

                <div class="col-md-6 mb-3">

                    <label class="form-label">
                        Cari
                    </label>

                    <input
                        type="text"
                        name="search"
                        class="form-control"
                        value="{{ request('search') }}"
                        placeholder="Invoice / pelanggan / layanan">

                </div>

                <div class="col-md-6 mb-3 d-flex align-items-end">

                    <button
                        type="submit"
                        class="btn btn-primary me-2">

                        Filter

                    </button>

                    <a
                        href="{{ route('payments.report') }}"
                        class="btn btn-secondary">

                        Reset

                    </a>

                </div>

            </div>

        </form>

        <div class="row g-3 mb-4">

            <div class="col-md-6 col-xl-3">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="text-muted mb-1">
                            Total Transaksi
                        </div>

                        <h4 class="mb-0">
                            {{ number_format($totalTransactions, 0, ',', '.') }}
                        </h4>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-xl-3">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="text-muted mb-1">
                            Total Pembayaran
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
                            Cash
                        </div>

                        <h4 class="mb-0">
                            Rp {{ number_format($cashAmount, 0, ',', '.') }}
                        </h4>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-xl-3">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="text-muted mb-1">
                            Transfer
                        </div>

                        <h4 class="mb-0">
                            Rp {{ number_format($transferAmount, 0, ',', '.') }}
                        </h4>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-xl-3">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="text-muted mb-1">
                            QRIS
                        </div>

                        <h4 class="mb-0">
                            Rp {{ number_format($qrisAmount, 0, ',', '.') }}
                        </h4>
                    </div>
                </div>
            </div>

            <div class="col-md-6 col-xl-3">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="text-muted mb-1">
                            Other
                        </div>

                        <h4 class="mb-0">
                            Rp {{ number_format($otherAmount, 0, ',', '.') }}
                        </h4>
                    </div>
                </div>
            </div>

        </div>

        {{-- Table --}}
        <div class="table-responsive">

            <table class="table table-bordered table-hover">

                <thead>

                    <tr>

                        <th>No</th>
                        <th>Tanggal</th>
                        <th>Invoice</th>
                        <th>Pelanggan</th>
                        <th>Layanan</th>
                        <th>Nominal</th>
                        <th>Metode</th>
                        <th>Referensi</th>

                    </tr>

                </thead>

                <tbody>

                    @forelse($payments as $payment)

                        <tr>

                            <td>
                                {{ $payments->firstItem() + $loop->index }}
                            </td>

                            <td>
                                {{ $payment->payment_date->format('d-m-Y') }}
                            </td>

                            <td>

                                <a
                                    href="{{ route('billings.show', $payment->billing) }}">

                                    {{ $payment->billing->invoice_number }}

                                </a>

                            </td>

                            <td>
                                {{ $payment->billing->customer_name }}
                            </td>

                            <td>
                                {{ $payment->billing->service_number }}
                            </td>

                            <td>
                                Rp {{ number_format($payment->amount, 0, ',', '.') }}
                            </td>

                            <td>
                                {{ $payment->payment_method ?? '-' }}
                            </td>

                            <td>
                                {{ $payment->reference_number ?? '-' }}
                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td
                                colspan="8"
                                class="text-center">

                                Belum ada pembayaran.

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        {{ $payments->links() }}

    </div>

</div>

@endsection