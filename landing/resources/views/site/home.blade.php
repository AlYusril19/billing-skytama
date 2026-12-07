@extends('landing::site.layout')

@php
    $rp = fn ($v) => 'Rp'.number_format((float) $v, 0, ',', '.');
    $featuredSlug = optional($packages->first(fn ($p) => filled($p['badge'])) ?? $packages->get(intdiv($packages->count(), 2)))['slug'] ?? null;
    $minPrice = $packages->min('monthly_price');
    // Foto profil: maksimal 3 foto galeri (kolase), atau gambar banner pertama.
    $aboutPhotos = $gallery->take(3)->map(fn ($g) => ['src' => $g->image_url, 'alt' => $g->title ?: $g->category])->values();
    if ($aboutPhotos->isEmpty() && $banners->isNotEmpty()) {
        $aboutPhotos = collect([['src' => $banners->first()->image_url, 'alt' => $banners->first()->title]]);
    }
    $mapsUrl = $settings->get('maps_embed_url');
@endphp

@push('head')
    @if($banners->isNotEmpty())<link rel="preload" as="image" href="{{ $banners->first()->image_url }}">@endif
@endpush

@section('content')

{{-- HERO --}}
@if($banners->isNotEmpty())
    <section class="hero" data-slider aria-roledescription="carousel" aria-label="Sorotan {{ $company['brand'] }}">
        <div class="slides">
            @foreach($banners as $i => $banner)
                <div class="slide {{ $i === 0 ? 'is-active' : '' }}" data-slide role="group" aria-roledescription="slide" aria-label="{{ $i + 1 }} dari {{ $banners->count() }}" aria-hidden="{{ $i === 0 ? 'false' : 'true' }}">
                    <div class="slide-media">
                        @if($i === 0)
                            <img src="{{ $banner->image_url }}" alt="" fetchpriority="high" width="1920" height="900">
                        @else
                            <img data-src="{{ $banner->image_url }}" alt="" width="1920" height="900" loading="lazy">
                        @endif
                    </div>
                    <div class="container">
                        <div class="slide-body">
                            @if($i === 0)<h1 class="hero-title">{{ $banner->title }}</h1>@else<h2 class="hero-title">{{ $banner->title }}</h2>@endif
                            @if($banner->subtitle)<p class="hero-text">{{ $banner->subtitle }}</p>@endif
                            <div class="hero-actions">
                                @if($banner->button_label && $banner->button_url)
                                    <a href="{{ $banner->button_url }}" class="btn btn-primary btn-lg" @if($i) tabindex="-1" @endif>{{ $banner->button_label }}</a>
                                @else
                                    <a href="#paket" class="btn btn-primary btn-lg" @if($i) tabindex="-1" @endif>Lihat Paket</a>
                                @endif
                                <a href="{{ route('landing.site.register') }}" class="btn btn-outline-light btn-lg" @if($i) tabindex="-1" @endif>Daftar Sekarang</a>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        @if($banners->count() > 1)
            <div class="slider-controls">
                <div class="container">
                    <div class="slider-nav">
                        <button type="button" class="slider-arrow" data-prev aria-label="Slide sebelumnya"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="m15 18-6-6 6-6" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                        <div class="slider-dots">
                            @foreach($banners as $i => $banner)
                                <button type="button" data-dot aria-label="Tampilkan slide {{ $i + 1 }}" aria-current="{{ $i === 0 ? 'true' : 'false' }}"></button>
                            @endforeach
                        </div>
                        <button type="button" class="slider-arrow" data-next aria-label="Slide berikutnya"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="m9 18 6-6-6-6" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                    </div>
                </div>
            </div>
        @endif
    </section>
@else
    @php($heroPkg = $packages->firstWhere('slug', $featuredSlug) ?? $packages->first())
    <section class="hero hero-plain">
        <div class="slide">
            <div class="container hero-grid">
                <div class="slide-body">
                    <span class="eyebrow">Internet Service Provider</span>
                    <h1 class="hero-title">{{ $settings->get('hero_title') }}</h1>
                    <p class="hero-text">{{ $settings->get('hero_subtitle') }}</p>
                    <div class="hero-actions">
                        <a href="#paket" class="btn btn-primary btn-lg">Lihat Paket</a>
                        <a href="{{ route('landing.site.register') }}" class="btn btn-outline-light btn-lg">Daftar Sekarang</a>
                    </div>
                </div>
                @if($heroPkg)
                    <div class="hero-visual" aria-hidden="true">
                        <div class="signal"><span></span><span></span><span></span>@include('landing::site.partials.icon', ['name' => 'wifi', 'size' => 46])</div>
                        <div class="hero-card">
                            <span class="hero-card-label">{{ $heroPkg['name'] }}</span>
                            @if($heroPkg['download_speed'])<strong class="hero-card-speed">{{ $heroPkg['download_speed'] }}<small>Mbps</small></strong>@endif
                            <span class="hero-card-price">{{ $rp($heroPkg['monthly_price']) }} <small>/ bulan</small></span>
                            <span class="hero-card-meta">@include('landing::site.partials.icon', ['name' => 'infinity', 'size' => 18]) Unlimited tanpa FUP</span>
                        </div>
                        <div class="hero-chip hero-chip-a">@include('landing::site.partials.icon', ['name' => 'headset', 'size' => 18]) {{ $settings->get('support_hours') }}</div>
                        <div class="hero-chip hero-chip-b">@include('landing::site.partials.icon', ['name' => 'shield', 'size' => 18]) Teknisi lokal</div>
                    </div>
                @endif
            </div>
        </div>
    </section>
@endif

{{-- KEUNGGULAN CEPAT --}}
<div class="quick">
    <div class="container">
        <div class="quick-card">
            @foreach([
                ['infinity', 'Unlimited', 'Tanpa batasan kuota'],
                ['bolt', $packages->max('download_speed') ? 'Hingga '.$packages->max('download_speed').' Mbps' : 'Koneksi cepat', 'Untuk rumah & usaha'],
                ['headset', $settings->get('support_hours'), 'Penanganan gangguan'],
                ['tag', $minPrice ? 'Mulai '.$rp($minPrice) : 'Harga terjangkau', 'Per bulan'],
            ] as [$icon, $title, $text])
                <div class="quick-item">
                    <span class="quick-icon">@include('landing::site.partials.icon', ['name' => $icon])</span>
                    <div><strong>{{ $title }}</strong><span>{{ $text }}</span></div>
                </div>
            @endforeach
        </div>
    </div>
</div>

{{-- PROFIL --}}
<section class="section" id="tentang">
    <div class="container about">
        <div class="about-text">
            <span class="eyebrow">Tentang Kami</span>
            <h2 class="section-title">{{ $settings->get('about_title') }}</h2>
            @foreach(preg_split('/\R{2,}/', trim($settings->get('about_text'))) as $paragraph)
                @if(trim($paragraph) !== '')<p>{{ trim($paragraph) }}</p>@endif
            @endforeach
            @if($advantages)
                <div class="adv-list">
                    @foreach($advantages as [$title, $text])
                        <div class="adv">
                            <span class="adv-check" aria-hidden="true">✓</span>
                            <div><h3>{{ $title }}</h3>@if($text)<p>{{ $text }}</p>@endif</div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
        <div class="about-side">
        <div class="about-visual {{ $aboutPhotos->isNotEmpty() ? 'collage collage-'.$aboutPhotos->count() : 'is-empty' }}">
            @if($aboutPhotos->isNotEmpty())
                @foreach($aboutPhotos as $photo)
                    <figure class="collage-item"><img src="{{ $photo['src'] }}" alt="{{ $photo['alt'] ?: 'Dokumentasi '.$company['brand'] }}" loading="lazy" width="800" height="600"></figure>
                @endforeach
            @else
                <ul class="about-stats">
                    <li><strong>{{ $packages->count() ?: '—' }}</strong><span>Pilihan paket</span></li>
                    <li><strong>{{ count($areas) ?: '—' }}</strong><span>Area terjangkau</span></li>
                    <li><strong>{{ $packages->max('download_speed') ? $packages->max('download_speed').' Mbps' : '∞' }}</strong><span>Kecepatan hingga</span></li>
                    <li><strong class="is-text">{{ $settings->get('support_hours') }}</strong><span>Penanganan gangguan</span></li>
                </ul>
            @endif
        </div>
        <div class="about-caption">
            <span class="about-caption-icon">@include('landing::site.partials.icon', ['name' => 'pin', 'size' => 20])</span>
            <div><strong>{{ $company['name'] ?: $company['brand'] }}</strong>@if($company['address'])<span>{{ $company['address'] }}</span>@endif</div>
        </div>
        </div>
    </div>
</section>

{{-- PAKET --}}
<section class="section section-soft" id="paket">
    <div class="container">
        <div class="section-head">
            <span class="eyebrow">Paket Internet</span>
            <h2 class="section-title">Pilih kecepatan sesuai kebutuhan</h2>
            <p class="section-lead">Semua paket unlimited. Harga per bulan, langsung dari sistem billing kami.</p>
        </div>
        @if($packages->isEmpty())
            <div class="empty">Daftar paket sedang diperbarui. <a href="{{ $adminWhatsApp }}" target="_blank" rel="noopener">Tanyakan ke Admin via WhatsApp</a>.</div>
        @else
            <div class="packages">
                @foreach($packages->take(4) as $p)
                    @include('landing::site.partials.package-card', ['p' => $p, 'featured' => $p['slug'] === $featuredSlug])
                @endforeach
            </div>
            @if($packages->take(4)->count() > 1)<p class="scroll-hint">Geser untuk melihat paket lainnya →</p>@endif
            @if($packages->count() > 4)
                <div class="section-foot"><a href="{{ route('landing.site.packages') }}" class="btn btn-ghost">Lihat semua paket</a></div>
            @endif
        @endif
    </div>
</section>

{{-- PROMO --}}
@if($promos->isNotEmpty())
    <section class="section" id="promo">
        <div class="container">
            <div class="section-head">
                <span class="eyebrow">Promo</span>
                <h2 class="section-title">Penawaran yang sedang berlangsung</h2>
            </div>
            @foreach($promos as $row)
                @php($promo = $row['promo'])
                <article class="promo-card">
                    @if($promo->image_url)
                        <button type="button" class="promo-media promo-media-fit" data-full="{{ $promo->image_url }}" data-caption="{{ $promo->title }}" aria-label="Perbesar gambar {{ $promo->title }}">
                            <img class="promo-media-bg" src="{{ $promo->image_url }}" alt="" aria-hidden="true" loading="lazy">
                            <img class="promo-media-img" src="{{ $promo->image_url }}" alt="{{ $promo->title }}" loading="lazy">
                            <span class="cover-zoom" aria-hidden="true">
                                <svg viewBox="0 0 24 24" width="16" height="16"><path d="M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm10 2-4.35-4.35M11 8v6M8 11h6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>
                                Perbesar
                            </span>
                        </button>
                    @else
                        <div class="promo-media"></div>
                    @endif
                    <div class="promo-body">
                        <span class="promo-period">{{ $promo->ends_at ? 'Berlaku s/d '.$promo->ends_at->translatedFormat('d F Y') : 'Berlaku sekarang' }}</span>
                        <h3 class="section-title" style="font-size:1.6rem">{{ $promo->title }}</h3>
                        @if($promo->description)<p class="section-lead">{{ \Illuminate\Support\Str::limit(\Landing\Support\RichText::plainText($promo->description), 220) }}</p>@endif
                        <div class="promo-packages">
                            @foreach($row['packages'] as $p)
                                <div class="promo-chip"><strong>{{ $p['name'] }}</strong>{{ $rp($p['monthly_price']) }}/bulan</div>
                            @endforeach
                        </div>
                        <div class="hero-actions">
                            <a href="{{ route('landing.site.register', ['paket' => $row['packages']->first()['slug']]) }}" class="btn btn-accent">Ambil Promo</a>
                            <a href="{{ route('landing.site.promo', $promo->slug) }}" class="btn btn-ghost">Detail Promo</a>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
    </section>
@endif

{{-- AREA JANGKAUAN --}}
<section class="section section-dark" id="area">
    <div class="container coverage">
        <div>
            <span class="eyebrow">Area Jangkauan</span>
            <h2 class="section-title">Jaringan kami menjangkau</h2>
            @if($areas)
                <ul class="chips">@foreach($areas as $area)<li>{{ $area }}</li>@endforeach</ul>
            @endif
            <p class="section-lead">{{ $settings->get('coverage_note') }}</p>
            @if($adminWhatsApp)
                <a href="{{ \Landing\Support\WhatsAppLink::to(app(\Landing\Services\SiteContent::class)->whatsappNumber('admin'), 'Halo Admin '.$company['brand'].', apakah jaringan internet sudah tersedia di lokasi saya? Alamat: ') }}" class="btn btn-wa" target="_blank" rel="noopener">Cek jaringan di lokasi saya</a>
            @endif
        </div>
        <div class="coverage-map">
            @if($mapsUrl)
                <iframe src="{{ $mapsUrl }}" title="Peta lokasi kantor {{ $company['brand'] }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
            @else
                <div class="map-fallback"><div><strong>{{ $company['name'] ?: $company['brand'] }}</strong><br>{{ $company['address'] }}</div></div>
            @endif
        </div>
    </div>
</section>

{{-- LAYANAN TAMBAHAN --}}
@if($services->isNotEmpty())
    <section class="section" id="layanan">
        <div class="container">
            <div class="section-head">
                <span class="eyebrow">Layanan Lainnya</span>
                <h2 class="section-title">Solusi jaringan & teknologi untuk Anda</h2>
                <p class="section-lead">Selain internet rumah, kami juga melayani kebutuhan bisnis, sekolah, dan instansi.</p>
            </div>
            <div class="grid grid-3 scroll-x">
                @foreach($services as $service)
                    @include('landing::site.partials.service-card', ['service' => $service])
                @endforeach
            </div>
            <div class="section-foot"><a href="{{ route('landing.site.services') }}" class="btn btn-ghost">Semua layanan</a></div>
        </div>
    </section>
@endif

{{-- TESTIMONI --}}
@if($testimonials)
    <section class="section section-soft">
        <div class="container">
            <div class="section-head"><span class="eyebrow">Testimoni</span><h2 class="section-title">Kata pelanggan kami</h2></div>
            <div class="grid grid-3 scroll-x">
                @foreach($testimonials as [$name, $location, $text])
                    <blockquote class="quote">
                        <p>“{{ $text ?: $location }}”</p>
                        <footer>
                            <span class="quote-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim($name), 0, 1)) }}</span>
                            <span class="quote-who">{{ $name }}@if($text && $location)<small>{{ $location }}</small>@endif</span>
                        </footer>
                    </blockquote>
                @endforeach
            </div>
        </div>
    </section>
@endif

{{-- BERITA --}}
@if($posts->isNotEmpty())
    <section class="section" id="berita">
        <div class="container">
            <div class="section-head">
                <span class="eyebrow">Berita & Informasi</span>
                <h2 class="section-title">Kabar terbaru dari {{ $company['brand'] }}</h2>
            </div>
            <div class="grid grid-3 scroll-x">
                @foreach($posts as $post)
                    @include('landing::site.partials.post-card', ['post' => $post])
                @endforeach
            </div>
            <div class="section-foot"><a href="{{ route('landing.site.posts') }}" class="btn btn-ghost">Semua berita</a></div>
        </div>
    </section>
@endif

{{-- GALERI --}}
@if($gallery->isNotEmpty())
    <section class="section section-soft" id="galeri">
        <div class="container">
            <div class="section-head">
                <span class="eyebrow">Galeri</span>
                <h2 class="section-title">Dokumentasi di lapangan</h2>
            </div>
            <div class="gallery-grid">
                @foreach($gallery as $item)
                    <button type="button" data-full="{{ $item->image_url }}" data-caption="{{ $item->title ?: $item->category }}" aria-label="Perbesar foto {{ $item->title ?: $item->category }}">
                        <img src="{{ $item->image_url }}" alt="{{ $item->title ?: $item->category }}" loading="lazy" width="400" height="400">
                    </button>
                @endforeach
            </div>
            <div class="section-foot"><a href="{{ route('landing.site.gallery') }}" class="btn btn-ghost">Lihat galeri</a></div>
        </div>
    </section>
@endif

{{-- KONTAK & DAFTAR --}}
<section class="section" id="kontak">
    <div class="container contact">
        <div>
            <span class="eyebrow">Daftar & Kontak</span>
            <h2 class="section-title">Pasang internet sekarang</h2>
            <p class="section-lead">Isi formulir, tim kami akan menghubungi Anda melalui WhatsApp untuk pengecekan jaringan dan jadwal pemasangan.</p>
            @include('landing::site.partials.contact-list')
        </div>
        @include('landing::site.partials.register-form', ['packages' => $packages, 'selected' => ''])
    </div>
</section>

@endsection
