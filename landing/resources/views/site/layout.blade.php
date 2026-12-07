@php
    $asset = fn (string $file) => asset('landing/'.$file).'?v='.(@filemtime(public_path('landing/'.$file)) ?: '1');
    $nav = [
        ['Beranda', route('landing.site.home'), 'landing.site.home'],
        ['Paket', route('landing.site.packages'), 'landing.site.package*'],
        ['Layanan', route('landing.site.services'), 'landing.site.service*'],
        ['Berita', route('landing.site.posts'), 'landing.site.post*'],
        ['Galeri', route('landing.site.gallery'), 'landing.site.gallery'],
        ['Kontak', route('landing.site.home').'#kontak', null],
    ];
    $phoneDigits = preg_replace('/\D+/', '', (string) $company['phone']);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $seo['title'] }}</title>
    <meta name="description" content="{{ $seo['description'] }}">
    @if(! empty($noindex))<meta name="robots" content="noindex">@endif
    <link rel="canonical" href="{{ $seo['canonical'] }}">
    <meta property="og:type" content="{{ $seo['type'] }}">
    <meta property="og:site_name" content="{{ $company['brand'] }}">
    <meta property="og:title" content="{{ $seo['title'] }}">
    <meta property="og:description" content="{{ $seo['description'] }}">
    <meta property="og:url" content="{{ $seo['canonical'] }}">
    @if($seo['image'])<meta property="og:image" content="{{ $seo['image'] }}">@endif
    <meta name="twitter:card" content="summary_large_image">
    <meta name="theme-color" content="#0b1736">
    @if($company['logo'])<link rel="icon" href="{{ $company['logo'] }}">@endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ $asset('site.css') }}">
    @stack('head')
    <script type="application/ld+json">{!! json_encode(array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'InternetServiceProvider',
        'name' => $company['name'] ?: $company['brand'],
        'alternateName' => $company['brand'],
        'url' => route('landing.site.home'),
        'logo' => $company['logo'],
        'telephone' => $company['phone'],
        'email' => $company['email'],
        'address' => $company['address'] ? ['@type' => 'PostalAddress', 'streetAddress' => $company['address'], 'addressCountry' => 'ID'] : null,
        'areaServed' => $settings->lines('coverage_areas') ?: null,
    ]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
</head>
<body>
<a class="skip-link" href="#konten">Lewati ke konten</a>

@isset($preview)
    <div class="preview-bar" role="status">
        <div class="container preview-bar-inner">
            <span class="preview-pill">Mode pratinjau</span>
            <span class="preview-text">Ini simulasi dari isian form yang <strong>belum disimpan</strong>. Tautan & tombol di halaman ini tidak mengubah apa pun.@if($preview['warning'])<br><span class="preview-warn">{{ $preview['warning'] }}</span>@endif</span>
            <span class="preview-actions">
                <button type="button" class="preview-btn" data-preview-mobile aria-pressed="false">Lihat di HP</button>
            </span>
        </div>
    </div>
@endisset

<header class="site-header" data-header>
    <div class="container header-inner">
        <a href="{{ route('landing.site.home') }}" class="brand" aria-label="{{ $company['brand'] }} — beranda">
            @if($company['logo'])
                <img src="{{ $company['logo'] }}" alt="{{ $company['brand'] }}" width="150" height="40" class="brand-logo" data-logo>
                <span class="brand-fallback" hidden><span class="brand-mark" aria-hidden="true">{{ mb_substr($company['brand'], 0, 1) }}</span><span class="brand-text">{{ $company['brand'] }}</span></span>
            @else
                <span class="brand-mark" aria-hidden="true">{{ mb_substr($company['brand'], 0, 1) }}</span><span class="brand-text">{{ $company['brand'] }}</span>
            @endif
        </a>

        <nav class="main-nav" id="main-nav" aria-label="Menu utama" data-nav>
            <ul>
                @foreach($nav as [$label, $url, $pattern])
                    <li><a href="{{ $url }}" @if($pattern && request()->routeIs($pattern)) aria-current="page" @endif>{{ $label }}</a></li>
                @endforeach
            </ul>
            <div class="nav-cta">
                <a href="{{ $portalUrl }}" class="btn btn-ghost">Login Pelanggan</a>
                <a href="{{ route('landing.site.register') }}" class="btn btn-primary">Daftar Sekarang</a>
            </div>
        </nav>

        <button type="button" class="nav-toggle" aria-controls="main-nav" aria-expanded="false" aria-label="Buka menu" data-nav-toggle>
            <span></span><span></span><span></span>
        </button>
    </div>
</header>

<main id="konten">
    @yield('content')
</main>

<footer class="site-footer">
    <div class="container footer-grid">
        <div>
            <div class="footer-brand"><span class="brand-mark" aria-hidden="true">{{ mb_substr($company['brand'], 0, 1) }}</span>{{ $company['brand'] }}</div>
            <p class="footer-about">{{ $settings->get('hero_subtitle') }}</p>
            @php($social = array_filter(['Facebook' => $settings->get('social_facebook'), 'Instagram' => $settings->get('social_instagram'), 'TikTok' => $settings->get('social_tiktok'), 'YouTube' => $settings->get('social_youtube')]))
            @if($social)
                <ul class="social">
                    @foreach($social as $name => $url)<li><a href="{{ $url }}" target="_blank" rel="noopener">{{ $name }}</a></li>@endforeach
                </ul>
            @endif
        </div>
        <div>
            <h2 class="footer-title">Jelajahi</h2>
            <ul class="footer-links">
                <li><a href="{{ route('landing.site.packages') }}">Paket Internet</a></li>
                <li><a href="{{ route('landing.site.services') }}">Layanan Lainnya</a></li>
                <li><a href="{{ route('landing.site.posts') }}">Berita & Karir</a></li>
                <li><a href="{{ route('landing.site.gallery') }}">Galeri</a></li>
                <li><a href="{{ route('landing.site.register') }}">Daftar Pasang Baru</a></li>
                <li><a href="{{ $portalUrl }}">Login Pelanggan</a></li>
            </ul>
        </div>
        <div>
            <h2 class="footer-title">Hubungi Kami</h2>
            <ul class="footer-contact">
                @if($company['address'])<li>{{ $company['address'] }}</li>@endif
                @if($company['phone'])<li><a href="tel:+{{ str_starts_with($phoneDigits, '0') ? '62'.substr($phoneDigits, 1) : $phoneDigits }}">{{ $company['phone'] }}</a></li>@endif
                @if($company['email'])<li><a href="mailto:{{ $company['email'] }}">{{ $company['email'] }}</a></li>@endif
                <li>Kantor: {{ $settings->get('office_hours') }}</li>
                <li>Gangguan: {{ $settings->get('support_hours') }}</li>
            </ul>
        </div>
    </div>
    <div class="container footer-bottom">
        <span>© {{ now()->year }} {{ $company['name'] ?: $company['brand'] }}. Hak cipta dilindungi.</span>
    </div>
</footer>

<nav class="mobile-cta" aria-label="Aksi cepat">
    <a href="{{ route('landing.site.packages') }}" class="mobile-cta-link">@include('landing::site.partials.icon', ['name' => 'tag'])<span>Paket</span></a>
    @if($adminWhatsApp)<a href="{{ $adminWhatsApp }}" class="mobile-cta-link" target="_blank" rel="noopener">@include('landing::site.partials.icon', ['name' => 'chat'])<span>WhatsApp</span></a>@endif
    <a href="{{ route('landing.site.register') }}" class="btn btn-primary mobile-cta-main">Daftar Sekarang</a>
</nav>

@if($adminWhatsApp)
    <a href="{{ $adminWhatsApp }}" class="wa-float" target="_blank" rel="noopener" aria-label="Chat WhatsApp Admin">
        <svg viewBox="0 0 24 24" width="28" height="28" aria-hidden="true"><path fill="currentColor" d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38a9.9 9.9 0 0 0 4.74 1.21h.01c5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.82 9.82 0 0 0 12.04 2Zm0 18.15h-.01a8.2 8.2 0 0 1-4.19-1.15l-.3-.18-3.12.82.83-3.04-.2-.31a8.2 8.2 0 0 1-1.26-4.38c0-4.54 3.7-8.24 8.25-8.24a8.2 8.2 0 0 1 8.24 8.25c0 4.54-3.7 8.23-8.24 8.23Zm4.52-6.16c-.25-.12-1.46-.72-1.69-.81-.23-.08-.39-.12-.56.13-.16.25-.64.81-.79.97-.14.17-.29.19-.54.06-.25-.12-1.05-.39-1.99-1.23-.74-.66-1.23-1.47-1.38-1.72-.14-.25-.02-.38.11-.51.11-.11.25-.29.37-.43.13-.15.17-.25.25-.42.08-.17.04-.31-.02-.43-.06-.13-.56-1.34-.76-1.84-.2-.48-.41-.42-.56-.43h-.48c-.17 0-.43.06-.66.31-.23.25-.87.85-.87 2.07 0 1.22.89 2.4 1.01 2.56.12.17 1.75 2.67 4.24 3.74.59.26 1.05.41 1.41.52.59.19 1.13.16 1.56.1.48-.07 1.46-.6 1.67-1.18.21-.58.21-1.07.14-1.18-.06-.1-.22-.16-.47-.28Z"/></svg>
    </a>
@endif

@include('landing::site.partials.lightbox')

<script src="{{ $asset('site.js') }}" defer></script>
@stack('scripts')
</body>
</html>
