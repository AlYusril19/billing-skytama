@extends('layouts.app')

@section('title', 'Berita & Acara')

@section('content')

<x-page-header title="Berita & Acara" subtitle="Hanya yang berstatus Dipublikasikan (dan tanggal publikasinya sudah lewat) yang tampil di website.">
    <x-slot:actions>
        <a href="{{ route('landing.admin.index') }}" class="btn btn-outline-secondary"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Landing Page</a>
        @can('landing.posts')
            <a href="{{ route('landing.admin.posts.create') }}" class="btn btn-primary"><i class="bx bx-plus me-1" aria-hidden="true"></i>Tulis Berita</a>
        @endcan
    </x-slot:actions>
</x-page-header>

<form method="GET" class="d-flex flex-wrap gap-2 mb-3" role="search" aria-label="Filter berita">
    <select name="status" class="form-select w-auto" aria-label="Filter status" onchange="this.form.submit()">
        <option value="">Semua status</option>
        @foreach(\Landing\Models\Post::STATUSES as $key => $label)<option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>@endforeach
    </select>
    <select name="category" class="form-select w-auto" aria-label="Filter kategori" onchange="this.form.submit()">
        <option value="">Semua kategori</option>
        @foreach(\Landing\Models\Post::CATEGORIES as $key => $label)<option value="{{ $key }}" @selected($category === $key)>{{ $label }}</option>@endforeach
    </select>
    <noscript><button class="btn btn-outline-primary">Terapkan</button></noscript>
</form>

<x-table>
    <caption class="visually-hidden">Daftar berita & acara</caption>
    <thead>
        <tr>
            <th scope="col">Judul</th>
            <th scope="col">Kategori</th>
            <th scope="col">Publikasi</th>
            <th scope="col">Status</th>
            @can('landing.posts')<th scope="col" class="text-end">Aksi</th>@endcan
        </tr>
    </thead>
    <tbody>
        @forelse($posts as $post)
            <tr>
                <td>
                    <span class="fw-semibold">{{ $post->title }}</span>
                    <small class="text-muted d-block">/berita/{{ $post->slug }}</small>
                </td>
                <td class="small">{{ \Landing\Models\Post::CATEGORIES[$post->category] ?? $post->category }}</td>
                <td class="small text-nowrap">
                    {{ $post->published_at?->format('d/m/Y H:i') ?? '-' }}
                    @if($post->status === 'published' && $post->published_at?->isFuture())<span class="badge bg-label-info d-block mt-1">Terjadwal</span>@endif
                </td>
                <td><span class="badge bg-label-{{ ['published' => 'success', 'draft' => 'secondary', 'archived' => 'dark'][$post->status] }}">{{ \Landing\Models\Post::STATUSES[$post->status] }}</span></td>
                @can('landing.posts')
                    <td>
                        <x-button.action class="justify-content-end" aria-label="Aksi berita {{ $post->title }}">
                            <x-button.icon :href="route('landing.admin.posts.edit', $post)" icon="bx-edit" label="Edit {{ $post->title }}" variant="warning" />
                            @foreach(['published' => ['bx-send', 'Publikasikan', 'success'], 'archived' => ['bx-archive-in', 'Arsipkan', 'secondary']] as $target => [$icon, $label, $variant])
                                @if($post->status !== $target)
                                    <form action="{{ route('landing.admin.posts.status', $post) }}" method="POST" class="d-inline">
                                        @csrf
                                        <input type="hidden" name="status" value="{{ $target }}">
                                        <x-button.icon type="submit" :icon="$icon" label="{{ $label }} {{ $post->title }}" :variant="$variant" />
                                    </form>
                                @endif
                            @endforeach
                            <form action="{{ route('landing.admin.posts.destroy', $post) }}" method="POST" class="d-inline" onsubmit="return confirm('Hapus berita ini permanen? Untuk menyimpan, pilih Arsipkan.')">
                                @csrf @method('DELETE')
                                <x-button.icon type="submit" icon="bx-trash" label="Hapus {{ $post->title }}" variant="danger" />
                            </form>
                        </x-button.action>
                    </td>
                @endcan
            </tr>
        @empty
            <tr><td colspan="5"><x-empty text="Belum ada berita." /></td></tr>
        @endforelse
    </tbody>
</x-table>

<div class="mt-3">{{ $posts->links() }}</div>

@endsection
