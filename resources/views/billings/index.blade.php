@extends('layouts.app')

@section('title', 'Billing')

@section('content')

<x-page-header
    title="Billing"
    subtitle="Daftar tagihan pelanggan">
</x-page-header>

<div class="card">

    <div class="card-header">

        <h5 class="mb-0">
            Daftar Billing
        </h5>

    </div>

    <div class="card-body">

        @if(session('success'))

            <div class="alert alert-success">
                {{ session('success') }}
            </div>

        @endif

        <div class="table-responsive">
            <form
                action="{{ route('billings.index') }}"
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
                            placeholder="Invoice / pelanggan / layanan">

                    </div>

                    <div class="col-md-3 mb-3">

                        <label class="form-label">
                            Status
                        </label>

                        <select
                            name="status"
                            class="form-select">

                            <option value="">
                                Semua Status
                            </option>

                            <option
                                value="unpaid"
                                @selected(request('status') === 'unpaid')>

                                Unpaid

                            </option>

                            <option
                                value="paid"
                                @selected(request('status') === 'paid')>

                                Paid

                            </option>

                            <option
                                value="cancelled"
                                @selected(request('status') === 'cancelled')>

                                Cancelled

                            </option>

                        </select>

                    </div>

                    <div class="col-md-3 mb-3">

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

                    <div class="col-md-2 mb-3 d-flex align-items-end">

                        <button
                            type="submit"
                            class="btn btn-primary me-2">

                            Filter

                        </button>

                        <a
                            href="{{ route('billings.index') }}"
                            class="btn btn-secondary">

                            Reset

                        </a>

                    </div>

                </div>

            </form>

            <table class="table table-bordered table-hover">

                <thead>

                    <tr>

                        <th>No</th>

                        <th>Invoice</th>

                        <th>Pelanggan</th>

                        <th>Layanan</th>

                        <th>Periode</th>

                        <th>Total</th>

                        <th>Jatuh Tempo</th>

                        <th>Status</th>

                    </tr>

                </thead>

                <tbody>

                    @forelse($billings as $billing)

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
                                {{ $billing->package_name }}
                            </td>

                            <td>
                                Rp {{ number_format($billing->total_amount, 0, ',', '.') }}
                            </td>

                            <td>
                                {{ $billing->due_date->format('d-m-Y') }}
                            </td>

                            <td>

                                @if($billing->status === 'paid')

                                    <span class="badge bg-success">
                                        Paid
                                    </span>

                                @elseif($billing->status === 'cancelled')

                                    <span class="badge bg-dark">
                                        Cancelled
                                    </span>

                                @else

                                    @if($billing->due_date->isPast())

                                        <span class="badge bg-danger">
                                            Overdue
                                        </span>

                                    @else

                                        <span class="badge bg-warning text-dark">
                                            Unpaid
                                        </span>

                                    @endif

                                @endif

                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td
                                colspan="8"
                                class="text-center">

                                Belum ada billing.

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