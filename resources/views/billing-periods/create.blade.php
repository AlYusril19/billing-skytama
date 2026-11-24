@extends('layouts.app')

@section('title', 'Tambah Periode Billing')

@section('content')

<x-page-header
    title="Tambah Periode Billing"
    subtitle="Buat periode billing baru">

</x-page-header>

<form
    action="{{ route('billing-periods.store') }}"
    method="POST">

    @csrf

    <div class="card">

        <div class="card-body">

            <div class="row">

                {{-- Bulan --}}
                <div class="col-md-6 mb-3">

                    <label
                        for="month"
                        class="form-label">

                        Bulan

                    </label>

                    <select
                        name="month"
                        id="month"
                        class="form-select @error('month') is-invalid @enderror">

                        <option value="">
                            Pilih Bulan
                        </option>

                        @foreach(range(1, 12) as $month)

                            <option
                                value="{{ $month }}"
                                @selected(old('month', $defaults['month']) == $month)>

                                {{ \Carbon\Carbon::create()
                                    ->month($month)
                                    ->translatedFormat('F') }}

                            </option>

                        @endforeach

                    </select>

                    @error('month')

                        <div class="invalid-feedback">
                            {{ $message }}
                        </div>

                    @enderror

                </div>

                {{-- Tahun --}}
                <div class="col-md-6 mb-3">

                    <label
                        for="year"
                        class="form-label">

                        Tahun

                    </label>

                    <input
                        type="number"
                        name="year"
                        id="year"
                        class="form-control @error('year') is-invalid @enderror"
                        value="{{ old('year', $defaults['year']) }}"
                        min="2020"
                        max="2100">

                    @error('year')

                        <div class="invalid-feedback">
                            {{ $message }}
                        </div>

                    @enderror

                </div>

                {{-- Billing Date --}}
                <div class="col-md-6 mb-3">

                    <label
                        for="billing_date"
                        class="form-label">

                        Tanggal Billing

                    </label>

                    <input
                        type="date"
                        name="billing_date"
                        id="billing_date"
                        class="form-control @error('billing_date') is-invalid @enderror"
                        value="{{ old('billing_date', $defaults['billing_date']) }}">

                    @error('billing_date')

                        <div class="invalid-feedback">
                            {{ $message }}
                        </div>

                    @enderror

                </div>

            </div>

        </div>

        <div class="card-footer text-end">

            <a
                href="{{ route('billing-periods.index') }}"
                class="btn btn-secondary">

                Batal

            </a>

            <button
                type="submit"
                class="btn btn-primary">

                Simpan

            </button>

        </div>

    </div>

</form>

@endsection