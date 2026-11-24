@extends('layouts.app')

@section('title', 'Detail Billing')

@section('content')

<x-page-header
    title="Detail Billing"
    subtitle="Informasi tagihan pelanggan">
</x-page-header>

<div class="row">

    {{-- Informasi Billing --}}
    <div class="col-md-8">

        <div class="card mb-4">

            <div class="card-header">

                <h5 class="mb-0">
                    Informasi Billing
                </h5>

            </div>

            <div class="card-body">

                <div class="row">

                    <div class="col-md-6 mb-3">

                        <label class="form-label text-muted">
                            Invoice
                        </label>

                        <div>
                            {{ $billing->invoice_number }}
                        </div>

                    </div>

                    <div class="col-md-6 mb-3">

                        <label class="form-label text-muted">
                            Periode
                        </label>

                        <div>
                            {{ $billing->billingPeriod->code }}
                        </div>

                    </div>

                    <div class="col-md-6 mb-3">

                        <label class="form-label text-muted">
                            Pelanggan
                        </label>

                        <div>
                            {{ $billing->customer_name }}
                        </div>

                    </div>

                    <div class="col-md-6 mb-3">

                        <label class="form-label text-muted">
                            Nomor Layanan
                        </label>

                        <div>
                            {{ $billing->service_number }}
                        </div>

                    </div>

                    <div class="col-md-6 mb-3">

                        <label class="form-label text-muted">
                            Paket
                        </label>

                        <div>
                            {{ $billing->package_name }}
                        </div>

                    </div>

                    <div class="col-md-6 mb-3">

                        <label class="form-label text-muted">
                            Jatuh Tempo
                        </label>

                        <div>
                            {{ $billing->due_date->format('d-m-Y') }}
                        </div>

                    </div>

                </div>

            </div>

        </div>

        {{-- Rincian Tagihan --}}
        <div class="card">

            <div class="card-header">

                <h5 class="mb-0">
                    Rincian Tagihan
                </h5>

            </div>

            <div class="card-body">

                <table class="table">

                    <tbody>

                        <tr>

                            <td>
                                Biaya Bulanan
                            </td>

                            <td class="text-end">
                                Rp {{ number_format($billing->monthly_price, 0, ',', '.') }}
                            </td>

                        </tr>

                        <tr>

                            <td>
                                Biaya Instalasi
                            </td>

                            <td class="text-end">
                                Rp {{ number_format($billing->installation_fee, 0, ',', '.') }}
                            </td>

                        </tr>

                        <tr>

                            <td>
                                Diskon
                            </td>

                            <td class="text-end">
                                Rp {{ number_format($billing->discount, 0, ',', '.') }}
                            </td>

                        </tr>

                        <tr>

                            <td>
                                Pajak
                            </td>

                            <td class="text-end">
                                Rp {{ number_format($billing->tax, 0, ',', '.') }}
                            </td>

                        </tr>

                        <tr>

                            <th>
                                Total
                            </th>

                            <th class="text-end">

                                Rp {{ number_format($billing->total_amount, 0, ',', '.') }}

                            </th>

                        </tr>

                    </tbody>

                </table>

            </div>

        </div>

        {{-- Pembayaran --}}
        <div class="card mt-4">

            <div class="card-header">

                <h5 class="mb-0">
                    Pembayaran
                </h5>

            </div>

            <div class="card-body">

                <div class="row">

                    <div class="col-md-4 mb-3">

                        <div class="text-muted">
                            Total Tagihan
                        </div>

                        <div class="fw-bold">
                            Rp {{ number_format($billing->total_amount, 0, ',', '.') }}
                        </div>

                    </div>

                    <div class="col-md-4 mb-3">

                        <div class="text-muted">
                            Total Dibayar
                        </div>

                        <div class="fw-bold text-success">
                            Rp {{ number_format($totalPaid, 0, ',', '.') }}
                        </div>

                    </div>

                    <div class="col-md-4 mb-3">

                        <div class="text-muted">
                            Sisa Tagihan
                        </div>

                        <div class="fw-bold text-danger">
                            Rp {{ number_format($remainingAmount, 0, ',', '.') }}
                        </div>

                    </div>

                </div>

            </div>

        </div>

        <div class="card mt-4">

            <div class="card-header">

                <h5 class="mb-0">
                    Riwayat Pembayaran
                </h5>

            </div>

            <div class="card-body">

                <div class="table-responsive">

                    <table class="table table-bordered">

                        <thead>

                            <tr>

                                <th>No</th>
                                <th>Tanggal</th>
                                <th>Nominal</th>
                                <th>Metode</th>
                                <th>Referensi</th>
                                <th>Catatan</th>

                            </tr>

                        </thead>

                        <tbody>

                            @forelse($billing->payments as $payment)

                                <tr>

                                    <td>
                                        {{ $loop->iteration }}
                                    </td>

                                    <td>
                                        {{ $payment->payment_date->format('d-m-Y') }}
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

                                    <td>
                                        {{ $payment->notes ?? '-' }}
                                    </td>

                                </tr>

                            @empty

                                <tr>

                                    <td
                                        colspan="6"
                                        class="text-center">

                                        Belum ada pembayaran.

                                    </td>

                                </tr>

                            @endforelse

                        </tbody>

                    </table>

                </div>

            </div>

        </div>

    </div>

    {{-- Status --}}
    <div class="col-md-4">

        <div class="card mb-4">

            <div class="card-header">

                <h5 class="mb-0">
                    Status
                </h5>

            </div>

            <div class="card-body text-center">

                @if($billing->status === 'paid')

                    <span class="badge bg-success fs-6">
                        Paid
                    </span>

                @elseif($billing->status === 'cancelled')

                    <span class="badge bg-dark fs-6">
                        Cancelled
                    </span>

                @else

                    @if($billing->due_date->isPast())

                        <span class="badge bg-danger fs-6">
                            Overdue
                        </span>

                    @else

                        <span class="badge bg-warning text-dark fs-6">
                            Unpaid
                        </span>

                    @endif

                @endif

                <div class="mt-3">

                    <a
                        href="{{ route('billings.invoice', $billing) }}"
                        target="_blank"
                        class="btn btn-outline-primary w-100">

                        Lihat Invoice

                    </a>

                </div>

            </div>

        </div>

        <div class="card">

            <div class="card-body">

                @if($billing->status === 'unpaid')
                    <div class="mb-2">
                        <a
                            href="{{ route('billings.payments.create', $billing) }}"
                            class="btn btn-primary w-100">
                            Catat Pembayaran
                        </a>
                    </div>
                @endif

                <a
                    href="{{ route('billings.index') }}"
                    class="btn btn-secondary w-100">

                    Kembali

                </a>

            </div>

        </div>

    </div>

</div>

@endsection