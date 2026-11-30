@extends('layouts.portal')

@section('title', 'Invoice '.$billing->invoice_number)

@section('content')

<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <a href="{{ route('portal.billings.show', $billing->invoice_number) }}" class="small"><i class="bx bx-chevron-left" aria-hidden="true"></i>Kembali</a>
    <button type="button" onclick="window.print()" class="btn btn-primary">
        <i class="bx bx-printer me-1" aria-hidden="true"></i>Cetak / Simpan PDF
    </button>
</div>

<div class="table-responsive">
    @include('billings._invoice-document')
</div>

@endsection

@push('head')
<style>
    @media print {
        @page { size: A4; margin: 15mm; }
        .card { border: none !important; box-shadow: none !important; }
        .card-body { padding: 0 !important; }
    }
</style>
@endpush
