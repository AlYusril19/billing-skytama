{{-- Kartu paket. $p: array dari SiteContent::packages(); $featured: bool --}}
@php($rp = fn ($v) => 'Rp'.number_format((float) $v, 0, ',', '.'))
<article class="pkg {{ ! empty($featured) ? 'is-featured' : '' }}">
    @if($p['badge'] || $p['promo'])
        <span class="pkg-badge">{{ $p['badge'] ?: 'Promo' }}</span>
    @endif
    <div class="pkg-name">{{ $p['name'] }}</div>
    @if($p['download_speed'])
        <div class="pkg-speed">{{ $p['download_speed'] }}<small>Mbps</small></div>
    @endif
    <p class="pkg-tagline">{{ $p['tagline'] ?: ($p['catalog'] ?? 'Internet unlimited') }}</p>
    <div class="pkg-price">
        <strong>{{ $rp($p['monthly_price']) }}</strong> <span>/ bulan</span>
        @if($p['promo'])<div><a class="pkg-promo" href="{{ route('landing.site.promo', $p['promo']['slug']) }}">{{ $p['promo']['title'] }}</a></div>@endif
    </div>
    <ul class="pkg-features">
        @foreach(array_slice($p['highlights'], 0, 5) as $item)<li>{{ $item }}</li>@endforeach
        @if($p['upload_speed'] && empty($p['highlights']))<li>Upload {{ $p['upload_speed'] }} Mbps</li>@endif
    </ul>
    <div class="pkg-actions">
        <a href="{{ route('landing.site.register', ['paket' => $p['slug']]) }}" class="btn {{ ! empty($featured) ? 'btn-accent' : 'btn-primary' }} btn-block">Pilih Paket</a>
        <a href="{{ route('landing.site.package', $p['slug']) }}" class="btn btn-ghost btn-block">Lihat Detail</a>
    </div>
</article>
