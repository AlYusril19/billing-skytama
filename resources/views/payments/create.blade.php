@extends('layouts.app')

@section('title', 'Catat Pembayaran')

@section('content')

<x-page-header
    title="Catat Pembayaran"
    subtitle="Pencatatan pembayaran billing">
</x-page-header>

<div class="row">

    <div class="col-md-8">

        <div class="card">

            <div class="card-header">

                <h5 class="mb-0">
                    Pembayaran
                </h5>

            </div>

            <div class="card-body">

                <div class="mb-4">

                    <label class="form-label text-muted">
                        Invoice
                    </label>

                    <div>
                        {{ $billing->invoice_number }}
                    </div>

                </div>

                <div class="mb-4">

                    <label class="form-label text-muted">
                        Pelanggan
                    </label>

                    <div>
                        {{ $billing->customer_name }}
                    </div>

                </div>

                <div class="mb-4">

                    <label class="form-label text-muted">
                        Total Billing
                    </label>

                    <div class="fs-5 fw-bold">
                        Rp {{ number_format($billing->total_amount, 0, ',', '.') }}
                    </div>

                </div>

                <form
                    action="{{ route('billings.payments.store', $billing) }}"
                    method="POST">

                    @csrf

                    <div class="mb-3">

                        <label
                            for="amount"
                            class="form-label">

                            Nominal Pembayaran

                        </label>

                        <input
                            type="number"
                            name="amount"
                            id="amount"
                            class="form-control"
                            min="1"
                            required>

                        @error('amount')
                            <div class="text-danger mt-1">
                                {{ $message }}
                            </div>
                        @enderror

                    </div>

                    <div class="mb-3">

                        <label
                            for="payment_date"
                            class="form-label">

                            Tanggal Pembayaran

                        </label>

                        <input
                            type="date"
                            name="payment_date"
                            id="payment_date"
                            class="form-control"
                            value="{{ now()->toDateString() }}"
                            required>

                    </div>

                    <div class="mb-3">

                        <label
                            for="payment_method"
                            class="form-label">

                            Metode Pembayaran

                        </label>

                        <select
                            name="payment_method"
                            id="payment_method"
                            class="form-select">

                            <option value="">
                                Pilih Metode
                            </option>

                            <option value="cash">
                                Cash
                            </option>

                            <option value="transfer">
                                Transfer
                            </option>

                            <option value="qris">
                                QRIS
                            </option>

                            <option value="other">
                                Lainnya
                            </option>

                        </select>

                    </div>

                    <div class="mb-3">

                        <label
                            for="reference_number"
                            class="form-label">

                            Nomor Referensi

                        </label>

                        <input
                            type="text"
                            name="reference_number"
                            id="reference_number"
                            class="form-control">

                    </div>

                    <div class="mb-3">

                        <label
                            for="notes"
                            class="form-label">

                            Catatan

                        </label>

                        <textarea
                            name="notes"
                            id="notes"
                            class="form-control"
                            rows="3"></textarea>

                    </div>

                    <div class="text-end">

                        <a
                            href="{{ route('billings.show', $billing) }}"
                            class="btn btn-secondary">

                            Batal

                        </a>

                        <button
                            type="submit"
                            class="btn btn-primary">

                            Simpan Pembayaran

                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>

</div>

@endsection