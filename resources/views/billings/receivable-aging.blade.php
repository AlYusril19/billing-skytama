@extends('layouts.app')

@section('content')

<div class="container-fluid">

    <x-page-header
        title="Receivable Aging"
        subtitle="Analisis umur piutang pelanggan"
    />

    {{-- Filter --}}
    <div class="card mb-4">
        <div class="card-body">

            <form
                action="{{ route('billings.receivable-aging') }}"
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
                            placeholder="Invoice / pelanggan / layanan"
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
                            href="{{ route('billings.receivable-aging') }}"
                            class="btn btn-secondary"
                        >
                            Reset
                        </a>

                    </div>

                </div>

            </form>

        </div>
    </div>


    {{-- Aging Summary --}}
    <div class="row g-3 mb-4">

        @foreach($aging as $item)

            <div class="col-md-6 col-xl">

                <div class="card h-100">

                    <div class="card-body">

                        <div class="text-muted mb-1">
                            {{ $item['label'] }}
                        </div>

                        <h5 class="mb-1">
                            Rp {{ number_format($item['amount'], 0, ',', '.') }}
                        </h5>

                        <small class="text-muted">
                            {{ number_format($item['count'], 0, ',', '.') }}
                            billing
                        </small>

                    </div>

                </div>

            </div>

        @endforeach

    </div>


    {{-- Detail --}}
    <div class="card">

        <div class="card-header">
            <h5 class="mb-0">
                Detail Piutang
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
                        <th>Umur</th>
                        <th>Outstanding</th>
                        <th>Kategori</th>
                    </tr>

                </thead>

                <tbody>

                    @forelse($billings as $billing)

                        @if(($billing->outstanding_amount ?? 0) <= 0)
                            @continue
                        @endif

                        <tr>

                            <td>
                                {{ $loop->iteration }}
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

                                @if($billing->aging_days <= 0)

                                    Belum jatuh tempo

                                @else

                                    {{ $billing->aging_days }} hari

                                @endif

                            </td>

                            <td>
                                Rp
                                {{ number_format(
                                    $billing->outstanding_amount,
                                    0,
                                    ',',
                                    '.'
                                ) }}
                            </td>

                            <td>

                                @switch($billing->aging_bucket)

                                    @case('current')

                                        <span class="badge bg-success">
                                            Belum Jatuh Tempo
                                        </span>

                                        @break

                                    @case('1_7')

                                        <span class="badge bg-warning text-dark">
                                            1–7 Hari
                                        </span>

                                        @break

                                    @case('8_30')

                                        <span class="badge bg-warning text-dark">
                                            8–30 Hari
                                        </span>

                                        @break

                                    @case('31_60')

                                        <span class="badge bg-danger">
                                            31–60 Hari
                                        </span>

                                        @break

                                    @case('over_60')

                                        <span class="badge bg-danger">
                                            >60 Hari
                                        </span>

                                        @break

                                @endswitch

                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td
                                colspan="8"
                                class="text-center py-4"
                            >
                                Tidak ada piutang.

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

    </div>

</div>

@endsection