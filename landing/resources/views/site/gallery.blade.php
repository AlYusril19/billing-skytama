@extends('landing::site.layout')

@section('content')
@include('landing::site.partials.page-hero', ['title' => 'Galeri', 'lead' => 'Dokumentasi infrastruktur jaringan, instalasi pelanggan, dan kegiatan perusahaan.'])

<section class="section">
    <div class="container">
        @if($items->isEmpty())
            <div class="empty">Belum ada foto.</div>
        @else
            @if($categories->count() > 1)
                <div class="filter-bar" data-filter role="group" aria-label="Filter kategori foto">
                    <button type="button" data-value="" aria-pressed="true">Semua</button>
                    @foreach($categories as $c)<button type="button" data-value="{{ $c }}" aria-pressed="false">{{ $c }}</button>@endforeach
                </div>
            @endif
            <div class="gallery-grid">
                @foreach($items as $item)
                    <button type="button" data-category="{{ $item->category }}" data-full="{{ $item->image_url }}" data-caption="{{ trim(($item->title ?: $item->category).($item->description ? ' — '.$item->description : '')) }}" aria-label="Perbesar foto {{ $item->title ?: $item->category }}">
                        <img src="{{ $item->image_url }}" alt="{{ $item->title ?: $item->category }}" loading="lazy" width="400" height="400">
                    </button>
                @endforeach
            </div>
        @endif
    </div>
</section>
@include('landing::site.partials.lightbox')
@endsection
