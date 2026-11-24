@extends('layouts.app')

@section('title', 'Invoice '.$billing->invoice_number)

@section('content')

<div class="d-flex justify-content-end mb-3 no-print">

    <button
        type="button"
        onclick="window.print()"
        class="btn btn-primary">

        Cetak / Simpan PDF

    </button>

</div>

<div class="card">

    <div class="card-body p-5">

        {{-- Header --}}
        <div class="row mb-5">

            <div class="col-md-6">
                @if($companyLogo)

                    <div class="mb-3">

                        {{-- <img
                            src="{{ asset($companyLogo) }}"
                            alt="{{ $companyName }}"
                            style="max-height: 70px; max-width: 220px;"> --}}
                        <img
                            src="{{ \Illuminate\Support\Str::startsWith($companyLogo, ['http://', 'https://']) ? $companyLogo : asset('storage/'.$companyLogo) }}"
                            alt="{{ $companyName }}"
                            style="max-height: 70px; max-width: 220px;">

                    </div>

                @endif

                <h3 class="mb-1">
                    {{ $companyName }}
                </h3>

                <div class="text-muted mb-2">
                    {{ $companyShortName }}
                </div>

                @if($companyAddress)
                    <div class="small">
                        {{ $companyAddress }}
                    </div>
                @endif

                @if($companyPhone)
                    <div class="small">
                        Telp: {{ $companyPhone }}
                    </div>
                @endif

                @if($companyEmail)
                    <div class="small">
                        Email: {{ $companyEmail }}
                    </div>
                @endif

            </div>

            <div class="col-md-6 text-md-end">

                <h4 class="mb-1">
                    {{ $billing->invoice_number }}
                </h4>

                <div>
                    Tanggal Billing:
                    {{ $billing->billingPeriod->billing_date->format('d-m-Y') }}
                </div>

            </div>

        </div>

        <hr>

        {{-- Customer --}}
        <div class="row my-4">

            <div class="col-md-6">

                <div class="text-muted mb-1">
                    Ditagihkan Kepada
                </div>

                <h5>
                    {{ $billing->customer_name }}
                </h5>

                <div>
                    Layanan:
                    {{ $billing->service_number }}
                </div>

            </div>

            <div class="col-md-6 text-md-end">

                <div class="text-muted mb-1">
                    Periode
                </div>

                <h5>
                    {{ $billing->billingPeriod->code }}
                </h5>

                <div>
                    Jatuh Tempo:
                    {{ $billing->due_date->format('d-m-Y') }}
                </div>

            </div>

        </div>

        {{-- Detail --}}
        <div class="table-responsive">

            <table class="table table-bordered">

                <thead>

                    <tr>

                        <th>
                            Deskripsi
                        </th>

                        <th class="text-end">
                            Nominal
                        </th>

                    </tr>

                </thead>

                <tbody>

                    <tr>

                        <td>
                            Paket {{ $billing->package_name }}
                        </td>

                        <td class="text-end">
                            Rp {{ number_format($billing->monthly_price, 0, ',', '.') }}
                        </td>

                    </tr>

                    @if($billing->installation_fee > 0)

                        <tr>

                            <td>
                                Biaya Instalasi
                            </td>

                            <td class="text-end">
                                Rp {{ number_format($billing->installation_fee, 0, ',', '.') }}
                            </td>

                        </tr>

                    @endif

                    @if($billing->discount > 0)

                        <tr>

                            <td>
                                Diskon
                            </td>

                            <td class="text-end">
                                - Rp {{ number_format($billing->discount, 0, ',', '.') }}
                            </td>

                        </tr>

                    @endif

                    @if($billing->tax > 0)

                        <tr>

                            <td>
                                Pajak
                            </td>

                            <td class="text-end">
                                Rp {{ number_format($billing->tax, 0, ',', '.') }}
                            </td>

                        </tr>

                    @endif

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

        {{-- Payment Summary --}}
        <div class="row mt-4">

            <div class="col-md-6">

                <div class="text-muted">
                    Total Dibayar
                </div>

                <div class="fw-bold">
                    Rp {{ number_format($totalPaid, 0, ',', '.') }}
                </div>

            </div>

            <div class="col-md-6 text-md-end">

                <div class="text-muted">
                    Sisa Tagihan
                </div>

                <div class="fw-bold">
                    Rp {{ number_format($remainingAmount, 0, ',', '.') }}
                </div>

            </div>

        </div>

        <div class="mt-4">

            @if($billing->status === 'paid')

                <span class="badge bg-success fs-6">
                    LUNAS
                </span>

            @elseif($billing->status === 'cancelled')

                <span class="badge bg-dark fs-6">
                    CANCELLED
                </span>

            @elseif($billing->isOverdue())

                <span class="badge bg-danger fs-6">
                    OVERDUE
                </span>

            @else

                <span class="badge bg-warning text-dark fs-6">
                    BELUM LUNAS
                </span>

            @endif

        </div>

        <hr class="my-5">

        <div class="text-muted small">
            Invoice ini dibuat berdasarkan data billing pada sistem.
        </div>

    </div>

</div>

@endsection

@push('styles')

<style>

    @media print {

        @page {
            size: A4;
            margin: 15mm;
        }

        body {
            background: #fff !important;
        }

        .no-print {
            display: none !important;
        }

        .card {
            border: none !important;
            box-shadow: none !important;
        }

        .card-body {
            padding: 0 !important;
        }

    }

</style>

@endpush