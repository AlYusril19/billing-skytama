@extends('layouts.app')

@php($editing = $post->exists)
@section('title', $editing ? 'Edit Berita' : 'Tulis Berita')

@section('content')

<x-page-header :title="$editing ? 'Edit Berita' : 'Tulis Berita'" subtitle="Isi berita bisa diformat: judul, huruf tebal/miring, daftar, tautan, tabel, dan gambar.">
    <x-slot:actions>
        <x-button.cancel :href="route('landing.admin.posts.index')">Kembali</x-button.cancel>
    </x-slot:actions>
</x-page-header>

<form action="{{ $editing ? route('landing.admin.posts.update', $post) : route('landing.admin.posts.store') }}" method="POST" enctype="multipart/form-data" novalidate>
    @csrf
    @if($editing) @method('PUT') @endif
    @include('landing::admin.partials.form-errors')

    <div class="row g-3">
        <div class="col-lg-8">
            <x-card title="Konten">
                <x-form.input name="title" label="Judul" :value="$post->title" required maxlength="200" />
                <x-form.textarea name="excerpt" label="Ringkasan (opsional)" rows="2" maxlength="400">{{ $post->excerpt }}</x-form.textarea>
                @include('landing::admin.partials.rich-editor', ['name' => 'body', 'label' => 'Isi', 'value' => $post->body, 'rows' => 14, 'required' => true, 'height' => 520])
            </x-card>
        </div>
        <div class="col-lg-4">
            <x-card title="Publikasi">
                <x-form.select name="status" label="Status" :options="\Landing\Models\Post::STATUSES" :selected="$post->status" :placeholder="null" required />
                <x-form.input type="datetime-local" name="published_at" label="Tanggal publikasi" :value="$post->published_at?->format('Y-m-d\TH:i')"
                              help="Kosong saat dipublikasikan = sekarang. Tanggal di masa depan = terjadwal." />
                <x-form.select name="category" label="Kategori" :options="\Landing\Models\Post::CATEGORIES" :selected="$post->category" :placeholder="null" required />
                <x-form.input name="slug" label="Slug URL" :value="$post->slug" help="Kosong = dibuat dari judul." />
            </x-card>
            <x-card title="Acara (opsional)" class="mt-3">
                <x-form.input type="date" name="event_date" label="Tanggal acara" :value="$post->event_date?->format('Y-m-d')" />
                <x-form.input name="event_location" label="Lokasi acara" :value="$post->event_location" maxlength="200" />
            </x-card>
            <x-card title="Gambar utama" class="mt-3">
                @include('landing::admin.partials.image-field', ['label' => 'Gambar', 'current' => $post->image_url, 'removable' => true])
                <x-slot:footer>
                    <div class="d-flex justify-content-end gap-2">
                        <x-button.cancel :href="route('landing.admin.posts.index')" />
                        @include('landing::admin.partials.preview-button', ['url' => $editing ? route('landing.admin.posts.preview.edit', $post) : route('landing.admin.posts.preview')])
                        <x-button.save />
                    </div>
                </x-slot:footer>
            </x-card>
        </div>
    </div>
</form>

@endsection
