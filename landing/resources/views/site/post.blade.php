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
            @if($post->image_url)<div class="cover"><img src="{{ $post->image_url }}" alt="{{ $post->title }}" width="1280" height="720"></div>@endif
            @if($post->event_date || $post->event_location)
                <ul class="spec" style="margin-bottom:24px">
                    @if($post->event_date)<li><span>Tanggal acara</span><strong>{{ $post->event_date->translatedFormat('l, d F Y') }}</strong></li>@endif
                    @if($post->event_location)<li><span>Lokasi</span><strong>{{ $post->event_location }}</strong></li>@endif
                </ul>
            @endif
            @foreach($post->paragraphs() as $para)
                <p>{!! nl2br(e($para)) !!}</p>
            @endforeach
        </article>
        <aside class="detail-aside">
            @if($related->isNotEmpty())
                <h2 style="font-size:1.1rem">Berita lainnya</h2>
                <div class="grid">@foreach($related as $item)@include('landing::site.partials.post-card', ['post' => $item])@endforeach</div>
            @endif
        </aside>
    </div>
</section>
@endsection
