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

@include('billings._invoice-document')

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