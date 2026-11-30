@extends('layouts.app')

@php($editing = $banner->exists)
@section('title', $editing ? 'Edit Banner' : 'Tambah Banner')

@section('content')

<x-page-header :title="$editing ? 'Edit Banner' : 'Tambah Banner'" subtitle="Ukuran gambar disarankan 1920 × 900 piksel (landscape).">
    <x-slot:actions>
        <x-button.cancel :href="route('landing.admin.banners.index')">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<form action="{{ $editing ? route('landing.admin.banners.update', $banner) : route('landing.admin.banners.store') }}" method="POST" enctype="multipart/form-data" novalidate>
    @csrf
    @if($editing) @method('PUT') @endif
    @include('landing::admin.partials.form-errors')

    <x-card title="Konten Banner">
        <div class="row">
            <div class="col-lg-6">
                @include('landing::admin.partials.image-field', ['label' => 'Gambar banner', 'current' => $banner->image_url, 'required' => true])
            </div>
            <div class="col-lg-6">
                <x-form.input name="title" label="Judul" :value="$banner->title" required maxlength="150" />
                <x-form.textarea name="subtitle" label="Deskripsi singkat" rows="3" maxlength="300">{{ $banner->subtitle }}</x-form.textarea>
            </div>
            <div class="col-md-6">
                <x-form.input name="button_label" label="Teks tombol" :value="$banner->button_label" placeholder="mis. Lihat Paket" maxlength="50" />
            </div>
            <div class="col-md-6">
                <x-form.input name="button_url" label="Tujuan tautan" :value="$banner->button_url" placeholder="#paket, /daftar, atau https://..."
                              help="Diawali #, / atau https://. Kosongkan bila tanpa tombol." />
            </div>
        </div>
    </x-card>

    <x-card title="Tayang" class="mt-3">
        <div class="row">
            <div class="col-md-4">
                <x-form.input type="datetime-local" name="starts_at" label="Mulai tayang" :value="$banner->starts_at?->format('Y-m-d\TH:i')" help="Kosong = langsung tayang." />
            </div>
            <div class="col-md-4">
                <x-form.input type="datetime-local" name="ends_at" label="Selesai tayang" :value="$banner->ends_at?->format('Y-m-d\TH:i')" help="Kosong = tanpa batas." />
            </div>
            <div class="col-md-4">
                <x-form.input type="number" name="sort_order" label="Urutan" :value="$banner->sort_order" min="0" help="Angka kecil tampil lebih dulu." />
            </div>
            <div class="col-12">
                @include('landing::admin.partials.switch', ['name' => 'is_active', 'label' => 'Aktifkan banner', 'checked' => $banner->is_active])
            </div>
        </div>
        <x-slot:footer>
            <div class="d-flex justify-content-end gap-2">
                <x-button.cancel :href="route('landing.admin.banners.index')" />
                <x-button.save />
            </div>
        </x-slot:footer>
    </x-card>
</form>

@endsection
