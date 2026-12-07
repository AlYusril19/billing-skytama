@extends('layouts.app')

@php($editing = $promo->exists)
@section('title', $editing ? 'Edit Promo' : 'Tambah Promo')

@section('content')

<x-page-header :title="$editing ? 'Edit Promo' : 'Tambah Promo'" subtitle="Pilih paket dari Billing. Promo tidak mengubah harga paket.">
    <x-slot:actions>
        <x-button.cancel :href="route('landing.admin.promos.index')">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<form action="{{ $editing ? route('landing.admin.promos.update', $promo) : route('landing.admin.promos.store') }}" method="POST" enctype="multipart/form-data" novalidate>
    @csrf
    @if($editing) @method('PUT') @endif
    @include('landing::admin.partials.form-errors')

    <div class="row g-3">
        <div class="col-lg-7">
            <x-card title="Informasi Promo">
                <x-form.input name="title" label="Judul promo" :value="$promo->title" required maxlength="150" />
                <x-form.input name="slug" label="Slug URL" :value="$promo->slug" help="Kosong = dibuat dari judul." />
                @include('landing::admin.partials.rich-editor', ['name' => 'description', 'label' => 'Deskripsi', 'value' => $promo->description, 'rows' => 6, 'height' => 340])
                @include('landing::admin.partials.image-field', ['label' => 'Gambar / banner promo', 'current' => $promo->image_url, 'removable' => true])
            </x-card>
        </div>
        <div class="col-lg-5">
            <x-card title="Periode & Status">
                <x-form.input type="datetime-local" name="starts_at" label="Mulai" :value="$promo->starts_at?->format('Y-m-d\TH:i')" required />
                <x-form.input type="datetime-local" name="ends_at" label="Berakhir" :value="$promo->ends_at?->format('Y-m-d\TH:i')" help="Kosong = tanpa batas. Setelah lewat, promo otomatis hilang dari website." />
                <x-form.select name="status" label="Status" :options="\Landing\Models\Promo::STATUSES" :selected="$promo->status" :placeholder="null" required
                               help="Hanya status Aktif dalam periode yang tampil di website." />
            </x-card>

            <x-card title="Paket Internet" class="mt-3" subtitle="Hanya paket berstatus Aktif di Tampilan Paket.">
                @php($chosen = array_map('intval', old('package_ids', $selected)))
                @forelse($packages as $package)
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="package_ids[]" value="{{ $package['id'] }}" id="pkg-{{ $package['id'] }}" @checked(in_array($package['id'], $chosen, true))>
                        <label class="form-check-label" for="pkg-{{ $package['id'] }}">
                            {{ $package['name'] }} <span class="text-muted small">— Rp{{ number_format($package['monthly_price'], 0, ',', '.') }}/bulan</span>
                        </label>
                    </div>
                @empty
                    <p class="text-muted small mb-0">Belum ada paket berstatus Aktif. <a href="{{ route('landing.admin.packages.index') }}">Atur Tampilan Paket</a> terlebih dahulu.</p>
                @endforelse
                @error('package_ids')<div class="text-danger small">{{ $message }}</div>@enderror
                <x-slot:footer>
                    <div class="d-flex justify-content-end gap-2">
                        <x-button.cancel :href="route('landing.admin.promos.index')" />
                        @include('landing::admin.partials.preview-button', ['url' => $editing ? route('landing.admin.promos.preview.edit', $promo) : route('landing.admin.promos.preview')])
                        <x-button.save />
                    </div>
                </x-slot:footer>
            </x-card>
        </div>
    </div>
</form>

@endsection
