@extends('layouts.app')

@php($editing = $account->exists)
@php($locked = $locked ?? false)

@section('title', $editing ? 'Ubah Rekening Perusahaan' : 'Tambah Rekening Perusahaan')

@section('content')

<x-page-header :title="$editing ? 'Ubah Rekening Perusahaan' : 'Tambah Rekening Perusahaan'" subtitle="Rekening milik perusahaan yang menerima transfer pelanggan">
    <x-slot:actions>
        <x-button.cancel :href="route('bank-accounts.index')">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<form action="{{ $editing ? route('bank-accounts.update', $account) : route('bank-accounts.store') }}" method="POST" id="bank-account-form" novalidate>
    @csrf
    @if($editing) @method('PUT') @endif

    @if($errors->any())
        <div class="alert alert-danger" role="alert"><strong>Data belum bisa disimpan.</strong> Periksa kembali isian yang ditandai merah.</div>
    @endif
    @if($locked)
        <div class="alert alert-info" role="status">Rekening ini sudah dipakai di pembayaran: bank &amp; nomor rekening dikunci. Nama, keterangan, urutan &amp; status tetap bisa diubah.</div>
        <input type="hidden" name="bank_code" value="{{ $account->bank_code }}">
        <input type="hidden" name="bank_name" value="{{ $account->bank_name }}">
        <input type="hidden" name="account_number" value="{{ $account->account_number }}">
    @endif

    <p class="text-muted small mb-3">Kolom bertanda <span class="text-danger">*</span> wajib diisi.</p>

    <x-card title="Data Rekening">
        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="bank_code" class="form-label">Bank <span class="text-danger" aria-hidden="true">*</span></label>
                <select id="bank_code" name="bank_code" class="form-select @error('bank_code') is-invalid @enderror" @disabled($locked) required>
                    <option value="">Pilih bank</option>
                    @foreach(\App\Support\Banks::options() as $code => $name)
                        <option value="{{ $code }}" @selected(old('bank_code', $account->bank_code) === $code)>{{ $name }}</option>
                    @endforeach
                </select>
                @error('bank_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6 mb-3" data-bank-other @if(old('bank_code', $account->bank_code) !== \App\Support\Banks::OTHER) hidden @endif>
                <label for="bank_name" class="form-label">Nama bank (lainnya) <span class="text-danger" aria-hidden="true">*</span></label>
                <input id="bank_name" name="bank_name" class="form-control @error('bank_name') is-invalid @enderror" maxlength="100" value="{{ old('bank_name', $account->bank_name) }}" @disabled($locked)>
                @error('bank_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <x-form.input name="account_number" label="Nomor rekening" :value="$account->account_number" required inputmode="numeric" maxlength="50"
                              :disabled="$locked" help="Hanya angka, tanpa spasi — sama persis dengan di mutasi bank." />
            </div>
            <div class="col-md-6">
                <x-form.input name="account_name" label="Atas nama" :value="$account->account_name" required maxlength="150" placeholder="mis. PT Skytama ..." />
            </div>
            <div class="col-md-6">
                <x-form.input name="label" label="Keterangan" :value="$account->label" maxlength="100" placeholder="opsional, mis. Rekening operasional" />
            </div>
            <div class="col-md-3">
                <x-form.input type="number" name="sort_order" label="Urutan" :value="$account->sort_order ?? 0" min="0" max="9999" help="Kecil tampil dulu." />
            </div>
            <div class="col-md-3">
                <x-form.select name="is_active" label="Status" :options="[1 => 'Aktif', 0 => 'Nonaktif']"
                               :selected="(int) ($account->is_active ?? 1)" :placeholder="null" required
                               help="Nonaktif tidak bisa dipilih untuk pembayaran baru." />
            </div>
        </div>
        <x-slot:footer>
            <div class="d-flex justify-content-end gap-2">
                <x-button.cancel :href="route('bank-accounts.index')" />
                <x-button.save />
            </div>
        </x-slot:footer>
    </x-card>
</form>

@push('scripts')
<script>
    (function () {
        var bank = document.getElementById('bank_code');
        var other = document.querySelector('[data-bank-other]');
        if (!bank || !other) return;
        bank.addEventListener('change', function () { other.hidden = bank.value !== 'OTHER'; });
    })();
</script>
@endpush

@endsection
