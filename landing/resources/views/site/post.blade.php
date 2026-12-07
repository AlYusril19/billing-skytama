@extends('landing::site.layout')

@push('head')
    <script type="application/ld+json">{!! json_encode(array_filter([
        '@context' => 'https://schema.org', '@type' => 'NewsArticle', 'headline' => $post->title,
        'datePublished' => $post->published_at->toIso8601String(), 'dateModified' => $post->updated_at?->toIso8601String(),
        'image' => $post->image_url, 'publisher' => ['@type' => 'Organization', 'name' => $company['brand']],
    ]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endpush

@section('content')
@include('landing::site.partials.page-hero', [
    'title' => $post->title,
    'lead' => (\Landing\Models\Post::CATEGORIES[$post->category] ?? '').' · '.$post->published_at->translatedFormat('d F Y'),
    'trail' => ['Berita' => route('landing.site.posts')],
])

<section class="section">
    <div class="container detail">
        <article class="prose">
            @if($post->image_url)@include('landing::site.partials.cover', ['src' => $post->image_url, 'alt' => $post->title])@endif
            @if($post->event_date || $post->event_location)
                <ul class="spec" style="margin-bottom:24px">
                    @if($post->event_date)<li><span>Tanggal acara</span><strong>{{ $post->event_date->translatedFormat('l, d F Y') }}</strong></li>@endif
                    @if($post->event_location)<li><span>Lokasi</span><strong>{{ $post->event_location }}</strong></li>@endif
                </ul>
            @endif
            <div class="rich">{!! $post->bodyHtml() !!}</div>
        </article>
        <aside class="detail-aside">
            @if($related->isNotEmpty())
                <h2 class="aside-title">Berita lainnya</h2>
                <ul class="related-list">
                    @foreach($related as $item)
                        <li>
                            <a href="{{ route('landing.site.post', $item->slug) }}" class="related-item">
                                <span class="related-thumb">
                                    @if($item->image_url)<img src="{{ $item->image_url }}" alt="" loading="lazy" width="96" height="96">@else<span>{{ mb_substr(\Landing\Models\Post::CATEGORIES[$item->category] ?? $item->category, 0, 1) }}</span>@endif
                                </span>
                                <span class="related-body">
                                    <span class="related-meta">{{ \Landing\Models\Post::CATEGORIES[$item->category] ?? $item->category }} · {{ $item->published_at->translatedFormat('d M Y') }}</span>
                                    <span class="related-title">{{ $item->title }}</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
                <a href="{{ route('landing.site.posts') }}" class="related-all">Semua berita →</a>
            @endif
        </aside>
    </div>
</section>
@endsection
