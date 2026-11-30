@extends('layouts.app')

@section('title', 'Galeri')

@section('content')

<x-page-header title="Galeri Dokumentasi" subtitle="Foto infrastruktur, instalasi, dan kegiatan perusahaan. Arsip menyembunyikan foto tanpa menghapus file.">
    <x-slot:actions>
        <a href="{{ route('landing.admin.index') }}" class="btn btn-outline-secondary"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Landing Page</a>
    </x-slot:actions>
</x-page-header>

@can('landing.gallery')
    <form action="{{ route('landing.admin.gallery.store') }}" method="POST" enctype="multipart/form-data" class="mb-4" novalidate>
        @csrf
        @if($errors->any())
            <div class="alert alert-danger small" role="alert">
                <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        <x-card title="Unggah Foto" subtitle="Bisa memilih banyak foto sekaligus (maks. {{ config('landing.upload.gallery_max_files') }}). JPG, PNG, WEBP, maks. {{ config('landing.upload.max_kb') / 1024 }} MB per foto.">
            <div class="row align-items-end">
                <div class="col-lg-4 mb-3">
                    <label for="images" class="form-label">Foto <span class="text-danger" aria-hidden="true">*</span></label>
                    <input type="file" id="images" name="images[]" multiple required accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="form-control">
                </div>
                <div class="col-lg-3">
                    <x-form.input name="category" label="Kategori" :value="$category" required list="gallery-categories" />
                    <datalist id="gallery-categories">@foreach($categories as $c)<option value="{{ $c }}"></option>@endforeach</datalist>
                </div>
                <div class="col-lg-3">
                    <x-form.input name="title" label="Judul (opsional)" maxlength="150" />
                </div>
                <div class="col-lg-2 mb-3">
                    <x-button.save class="w-100">Unggah</x-button.save>
                </div>
            </div>
        </x-card>
    </form>
@endcan

<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
    <a href="{{ route('landing.admin.gallery.index') }}" class="btn btn-sm {{ ! $archived && $category === '' ? 'btn-primary' : 'btn-outline-primary' }}">Semua</a>
    @foreach($categories as $c)
        <a href="{{ route('landing.admin.gallery.index', ['category' => $c, 'archived' => $archived ? 1 : null]) }}" class="btn btn-sm {{ $category === $c ? 'btn-primary' : 'btn-outline-primary' }}">{{ $c }}</a>
    @endforeach
    <a href="{{ route('landing.admin.gallery.index', ['archived' => 1]) }}" class="btn btn-sm ms-auto {{ $archived ? 'btn-dark' : 'btn-outline-dark' }}">
        <i class="bx bx-archive me-1" aria-hidden="true"></i>Arsip ({{ $archivedCount }})
    </a>
</div>

@if($items->isEmpty())
    <div class="card"><x-empty :text="$archived ? 'Arsip kosong.' : 'Belum ada foto.'" /></div>
@else
    <div class="row g-3">
        @foreach($items as $item)
            <div class="col-6 col-md-4 col-xl-3">
                <div class="card h-100">
                    <img src="{{ $item->image_url }}" alt="{{ $item->title ?: $item->category }}" class="card-img-top" style="aspect-ratio: 4/3; object-fit: cover;" loading="lazy">
                    <div class="card-body p-3">
                        <div class="small fw-semibold text-truncate">{{ $item->title ?: 'Tanpa judul' }}</div>
                        <div class="small text-muted">{{ $item->category }} · #{{ $item->sort_order }}</div>
                        @unless($item->is_active)<span class="badge bg-label-secondary mt-1">Disembunyikan</span>@endunless
                    </div>
                    @can('landing.gallery')
                        <div class="card-footer p-2 d-flex gap-1 justify-content-end">
                            @if($archived)
                                <form action="{{ route('landing.admin.gallery.restore', $item) }}" method="POST">@csrf
                                    <x-button.icon type="submit" icon="bx-revision" label="Pulihkan foto" variant="success" />
                                </form>
                                <form action="{{ route('landing.admin.gallery.force-delete', $item) }}" method="POST" onsubmit="return confirm('Hapus permanen foto ini? File tidak bisa dikembalikan.')">@csrf @method('DELETE')
                                    <x-button.icon type="submit" icon="bx-trash" label="Hapus permanen" variant="danger" />
                                </form>
                            @else
                                <x-button.icon :href="route('landing.admin.gallery.edit', $item)" icon="bx-edit" label="Edit foto" variant="warning" />
                                <form action="{{ route('landing.admin.gallery.archive', $item) }}" method="POST" onsubmit="return confirm('Arsipkan foto ini?')">@csrf @method('DELETE')
                                    <x-button.icon type="submit" icon="bx-archive-in" label="Arsipkan foto" variant="secondary" />
                                </form>
                            @endif
                        </div>
                    @endcan
                </div>
            </div>
        @endforeach
    </div>
    <div class="mt-3">{{ $items->links() }}</div>
@endif

@endsection
