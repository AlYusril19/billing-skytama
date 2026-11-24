@extends('layouts.app')

@section('title', 'Catat Pembayaran')

@php($remaining = $billing->outstandingAmount())

@section('content')

<x-page-header title="Catat Pembayaran" subtitle="{{ $billing->invoice_number }} · {{ $billing->customer_name }}">
    <x-slot:actions>
        <x-button.cancel :href="route('billings.show', $billing)">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<div class="row g-4">
    <div class="col-lg-4 order-lg-2">
        <x-card title="Tagihan">
            <dl class="row small mb-0">
                <dt class="col-6 text-muted fw-normal">Pelanggan</dt>
                <dd class="col-6">{{ $billing->customer_name }}</dd>
                <dt class="col-6 text-muted fw-normal">Paket</dt>
                <dd class="col-6">{{ $billing->package_name }}</dd>
                <dt class="col-6 text-muted fw-normal">Jatuh tempo</dt>
                <dd class="col-6">
                    {{ $billing->due_date->format('d/m/Y') }}
                    @if($billing->isOverdue())<span class="badge bg-label-danger">{{ $billing->daysPastDue() }} hari lewat</span>@endif
                </dd>
                <dt class="col-6 text-muted fw-normal">Total</dt>
                <dd class="col-6">@rupiah($billing->total_amount)</dd>
                <dt class="col-6 text-muted fw-normal">Sudah dibayar</dt>
                <dd class="col-6">@rupiah($billing->paidAmount())</dd>
                <dt class="col-6 fw-semibold">Sisa</dt>
                <dd class="col-6 fw-semibold text-warning mb-0">@rupiah($remaining)</dd>
            </dl>
        </x-card>
    </div>

    <div class="col-lg-8 order-lg-1">
        <form action="{{ route('billings.payments.store', $billing) }}" method="POST" novalidate
              onsubmit="this.querySelector('[type=submit]').disabled = true;">
            @csrf

            @if($errors->any())
                <div class="alert alert-danger" role="alert">
                    <strong>Pembayaran belum tersimpan.</strong> Periksa kembali isian yang ditandai merah.
                </div>
            @endif

            <x-card title="Pembayaran">
                <div class="row">
                    <div class="col-md-6">
                        <x-form.input type="number" name="amount" label="Nominal (Rp)" required min="1" :max="$remaining" step="1"
                                      :value="(int) round($remaining)" inputmode="numeric"
                                      help="Terisi sisa tagihan. Ubah bila pelanggan membayar sebagian." />
                    </div>
                    <div class="col-md-6">
                        <x-form.input type="date" name="payment_date" label="Tanggal Bayar" required
                                      :value="now()->toDateString()" :max="now()->toDateString()" />
                    </div>
                    <div class="col-md-6">
                        <x-form.select name="payment_method" label="Metode" :options="\App\Models\Payment::METHODS"
                                       selected="cash" :placeholder="null" />
                    </div>
                    <div class="col-md-6">
                        <x-form.input name="reference_number" label="No. Referensi" placeholder="No. transfer / bukti (opsional)" />
                    </div>
                    <div class="col-12">
                        <x-form.textarea name="notes" label="Catatan" rows="2"></x-form.textarea>
                    </div>
                </div>

                <x-slot:footer>
                    <div class="d-flex justify-content-end gap-2">
                        <x-button.cancel :href="route('billings.show', $billing)" />
                        <x-button.save>Simpan Pembayaran</x-button.save>
                    </div>
                </x-slot:footer>
            </x-card>
        </form>
    </div>
</div>

@endsection
