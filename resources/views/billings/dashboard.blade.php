@extends('layouts.app')

@section('title', 'Dashboard Billing')

@section('content')

<x-page-header
    title="Dashboard Billing"
    subtitle="Ringkasan kondisi billing">
</x-page-header>

<form
    action="{{ route('billings.dashboard') }}"
    method="GET"
    class="mb-4">

    <div class="row">

        <div class="col-md-4">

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
                        @selected($billingPeriodId == $period->id)>

                        {{ $period->code }}

                    </option>

                @endforeach

            </select>

        </div>

        <div class="col-md-4 d-flex align-items-end">

            <button
                type="submit"
                class="btn btn-primary me-2">

                Tampilkan

            </button>

            <a
                href="{{ route('billings.dashboard') }}"
                class="btn btn-secondary">

                Reset

            </a>

        </div>

    </div>

</form>

<div class="row">

    {{-- Total Billing --}}
    <div class="col-md-4 mb-4">

        <div class="card">

            <div class="card-body">

                <div class="text-muted mb-2">
                    Total Billing
                </div>

                <h3 class="mb-0">
                    {{ number_format($totalBilling, 0, ',', '.') }}
                </h3>

            </div>

        </div>

    </div>

    {{-- Total Nominal --}}
    <div class="col-md-4 mb-4">

        <div class="card">

            <div class="card-body">

                <div class="text-muted mb-2">
                    Total Nominal
                </div>

                <h3 class="mb-0">
                    Rp {{ number_format($totalAmount, 0, ',', '.') }}
                </h3>

            </div>

        </div>

    </div>

    {{-- Sudah Dibayar --}}
    <div class="col-md-4 mb-4">

        <div class="card">

            <div class="card-body">

                <div class="text-muted mb-2">
                    Sudah Dibayar
                </div>

                <h3 class="mb-0">
                    Rp {{ number_format($totalPaid, 0, ',', '.') }}
                </h3>

            </div>

        </div>

    </div>

    {{-- Belum Dibayar --}}
    <div class="col-md-6 mb-4">

        <div class="card">

            <div class="card-body">

                <div class="text-muted mb-2">
                    Belum Dibayar
                </div>

                <h3 class="mb-0">
                    Rp {{ number_format($totalRemaining, 0, ',', '.') }}
                </h3>

            </div>

        </div>

    </div>

    {{-- Overdue --}}
    <div class="col-md-6 mb-4">

        <div class="card">

            <div class="card-body">

                <div class="text-muted mb-2">
                    Overdue
                </div>

                <h3 class="mb-0">
                    Rp {{ number_format($totalOverdue, 0, ',', '.') }}
                </h3>

            </div>

        </div>

    </div>

</div>

<div class="mt-2">

    <a
        href="{{ route('billings.index') }}"
        class="btn btn-primary">

        Lihat Semua Billing

    </a>

</div>

@endsection