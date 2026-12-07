@extends('layouts.app')

@php($editing = $service->exists)
@section('title', $editing ? 'Edit Layanan Tambahan' : 'Tambah Layanan Tambahan')

@section('content')

<x-page-header :title="$editing ? 'Edit Layanan Tambahan' : 'Tambah Layanan Tambahan'" subtitle="Hanya informasi katalog. Tidak membuat layanan / tagihan di Billing.">
    <x-slot:actions>
        <x-button.cancel :href="route('landing.admin.services.index')">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<form action="{{ $editing ? route('landing.admin.services.update', $service) : route('landing.admin.services.store') }}" method="POST" enctype="multipart/form-data" novalidate>
    @csrf
    @if($editing) @method('PUT') @endif
    @include('landing::admin.partials.form-errors')

    <div class="row g-3">
        <div class="col-lg-7">
            <x-card title="Informasi Layanan">
                <div class="row">
                    <div class="col-md-7">
                        <x-form.input name="name" label="Nama layanan" :value="$service->name" required maxlength="150" placeholder="mis. Pemasangan CCTV" />
                    </div>
                    <div class="col-md-5">
                        <x-form.input name="category" label="Kategori" :value="$service->category" required list="service-categories" maxlength="100" />
                        <datalist id="service-categories">
                            @foreach($categories as $category)<option value="{{ $category }}"></option>@endforeach
                        </datalist>
                    </div>
                    <div class="col-12">
                        <x-form.input name="summary" label="Ringkasan (tampil di kartu)" :value="$service->summary" maxlength="300" />
                        @include('landing::admin.partials.rich-editor', ['name' => 'description', 'label' => 'Deskripsi lengkap', 'value' => $service->description, 'rows' => 8, 'height' => 400])
                        <x-form.input name="slug" label="Slug URL" :value="$service->slug" help="Kosong = dibuat dari nama." />
                    </div>
                </div>
            </x-card>
        </div>
        <div class="col-lg-5">
            <x-card title="Gambar">
                @include('landing::admin.partials.image-field', ['label' => 'Gambar layanan', 'current' => $service->image_url, 'removable' => true])
            </x-card>
            <x-card title="Tombol Hubungi" class="mt-3">
                <x-form.select name="contact_target" label="Arahkan ke WhatsApp" :options="\Landing\Models\AddonService::TARGETS" :selected="$service->contact_target" :placeholder="null" required
                               help="Nomor diatur di Ringkasan & Pengaturan landing page." />
                <x-form.input name="button_label" label="Teks tombol" :value="$service->button_label" placeholder="Hubungi Admin" maxlength="50" />
                <x-form.textarea name="contact_message" label="Pesan WhatsApp otomatis" rows="2" maxlength="500">{{ $service->contact_message }}</x-form.textarea>
                <div class="row">
                    <div class="col-6"><x-form.input type="number" name="sort_order" label="Urutan" :value="$service->sort_order" min="0" /></div>
                    <div class="col-6 pt-4">@include('landing::admin.partials.switch', ['name' => 'is_active', 'label' => 'Tampilkan', 'checked' => $service->is_active])</div>
                </div>
                <x-slot:footer>
                    <div class="d-flex justify-content-end gap-2">
                        <x-button.cancel :href="route('landing.admin.services.index')" />
                        @include('landing::admin.partials.preview-button', ['url' => $editing ? route('landing.admin.services.preview.edit', $service) : route('landing.admin.services.preview')])
                        <x-button.save />
                    </div>
                </x-slot:footer>
            </x-card>
        </div>
    </div>
</form>

@endsection
