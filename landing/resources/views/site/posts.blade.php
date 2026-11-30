@extends('landing::site.layout')

@section('content')
@include('landing::site.partials.page-hero', ['title' => 'Berita & Informasi', 'lead' => 'Kabar terbaru, acara, dan lowongan kerja.'])

<section class="section">
    <div class="container">
        <nav class="filter-bar" aria-label="Kategori berita">
            <a href="{{ route('landing.site.posts') }}" class="{{ ! array_key_exists((string) $category, \Landing\Models\Post::CATEGORIES) ? 'is-active' : '' }}">Semua</a>
            @foreach(\Landing\Models\Post::CATEGORIES as $key => $label)
                <a href="{{ route('landing.site.posts', ['kategori' => $key]) }}" class="{{ $category === $key ? 'is-active' : '' }}">{{ $label }}</a>
            @endforeach
        </nav>

        @if($posts->isEmpty())
            <div class="empty">Belum ada berita pada kategori ini.</div>
        @else
            <div class="grid grid-3">
                @foreach($posts as $post)@include('landing::site.partials.post-card', ['post' => $post])@endforeach
            </div>
            @include('landing::site.partials.pagination', ['paginator' => $posts])
        @endif
    </div>
</section>
@endsection
