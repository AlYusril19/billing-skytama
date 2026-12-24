@extends('layouts.app')

@section('title', 'Ubah Info Pembayaran')

@section('content')

<x-page-header title="Ubah Info Pembayaran" subtitle="{{ $payment->billing?->invoice_number }} · {{ $payment->billing?->customer_name }}">
    <x-slot:actions>
        <x-button.cancel :href="route('billings.show', $payment->billing_id)">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<div class="alert alert-warning small">
    Nominal, tanggal bayar & tagihan <strong>tidak bisa diubah</strong>. Perubahan info tercatat di Riwayat Aktivitas dan
    membatalkan verifikasi sebelumnya (perlu dicek ulang dengan mutasi bank).
</div>

<form action="{{ route('payments.update', $payment) }}" method="POST" id="payment-edit-form" enctype="multipart/form-data" novalidate>
    @csrf
    @method('PUT')
    <x-card>
        <dl class="row small mb-3">
            <dt class="col-sm-3">Nominal</dt><dd class="col-sm-9">@rupiah($payment->amount)</dd>
            <dt class="col-sm-3">Tanggal bayar</dt><dd class="col-sm-9">{{ $payment->payment_date->format('d/m/Y') }}</dd>
            <dt class="col-sm-3">Dicatat oleh</dt><dd class="col-sm-9">{{ $payment->creator?->name ?? '-' }} · {{ $payment->created_at?->format('d/m/Y H:i') }}</dd>
            <dt class="col-sm-3">Verifikasi</dt>
            <dd class="col-sm-9">{{ $payment->isVerified() ? 'Terverifikasi oleh '.$payment->verifier?->name.' · '.$payment->verified_at->format('d/m/Y H:i') : 'Belum diverifikasi' }}</dd>
        </dl>
        <div class="row">
            <div class="col-md-6">
                <x-form.select name="payment_method" label="Metode" :options="\App\Models\Payment::METHODS" :selected="$payment->payment_method" :placeholder="null" required />
            </div>
            <div class="col-md-6">
                <x-form.input name="reference_number" label="No. Referensi" :value="$payment->reference_number" placeholder="opsional" />
            </div>
            <div class="col-12">
                @include('collection.partials.select2')
                @include('payments._bank-fields', ['form' => 'payment-edit-form', 'payment' => $payment])
            </div>
            <div class="col-md-6">
                @include('finance._cash-account', ['form' => 'payment-edit-form', 'selected' => $payment->cash_account_id, 'method' => $payment->payment_method])
            </div>
            <div class="col-12">
                @include('finance._proof', ['id' => 'payment-proof', 'label' => $payment->proof_path ? 'Ganti foto bukti (opsional)' : 'Foto bukti (opsional)'])
                @if($payment->proof_path)
                    <p class="small"><a href="{{ route('money-proof', 'bayar-'.$payment->id) }}" target="_blank" rel="noopener">Lihat bukti saat ini</a></p>
                @endif
            </div>
            <div class="col-12">
                <x-form.textarea name="notes" label="Catatan" rows="2">{{ $payment->notes }}</x-form.textarea>
            </div>
        </div>
        <x-slot:footer>
            <div class="d-flex justify-content-end gap-2">
                <x-button.cancel :href="route('billings.show', $payment->billing_id)" />
                <x-button.save />
            </div>
        </x-slot:footer>
    </x-card>
</form>

@endsection
