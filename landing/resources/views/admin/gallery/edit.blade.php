@extends('layouts.app')

@section('title', 'Edit Foto Galeri')

@section('content')

<x-page-header title="Edit Foto Galeri">
    <x-slot:actions>
        <x-button.cancel :href="route('landing.admin.gallery.index')">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<form action="{{ route('landing.admin.gallery.update', $item) }}" method="POST" enctype="multipart/form-data" novalidate>
    @csrf
    @method('PUT')
    @include('landing::admin.partials.form-errors')

    <x-card>
        <div class="row">
            <div class="col-lg-5">
                @include('landing::admin.partials.image-field', ['label' => 'Ganti foto', 'current' => $item->image_url])
            </div>
            <div class="col-lg-7">
                <x-form.input name="title" label="Judul" :value="$item->title" maxlength="150" />
                <x-form.textarea name="description" label="Deskripsi" rows="3" maxlength="500">{{ $item->description }}</x-form.textarea>
                <div class="row">
                    <div class="col-md-6">
                        <x-form.input name="category" label="Kategori" :value="$item->category" required list="gallery-categories" />
                        <datalist id="gallery-categories">@foreach($categories as $c)<option value="{{ $c }}"></option>@endforeach</datalist>
                    </div>
                    <div class="col-md-6">
                        <x-form.input type="number" name="sort_order" label="Urutan" :value="$item->sort_order" min="0" />
                    </div>
                </div>
                @include('landing::admin.partials.switch', ['name' => 'is_active', 'label' => 'Tampilkan di website', 'checked' => $item->is_active])
            </div>
        </div>
        <x-slot:footer>
            <div class="d-flex justify-content-end gap-2">
                <x-button.cancel :href="route('landing.admin.gallery.index')" />
                <x-button.save />
            </div>
        </x-slot:footer>
    </x-card>
</form>

@endsection
