<article class="card">
    <a href="{{ route('landing.site.post', $post->slug) }}" class="card-media" tabindex="-1" aria-hidden="true">
        @if($post->image_url)
            <img src="{{ $post->image_url }}" alt="" loading="lazy" width="640" height="400">
        @else
            <span class="card-media-empty"><span>{{ \Landing\Models\Post::CATEGORIES[$post->category] ?? $post->category }}</span></span>
        @endif
    </a>
    <div class="card-body">
        <div class="card-meta">{{ \Landing\Models\Post::CATEGORIES[$post->category] ?? $post->category }} · {{ $post->published_at->translatedFormat('d M Y') }}</div>
        <h3 class="card-title"><a href="{{ route('landing.site.post', $post->slug) }}">{{ $post->title }}</a></h3>
        <p class="card-text">{{ $post->summary(140) }}</p>
    </div>
</article>
