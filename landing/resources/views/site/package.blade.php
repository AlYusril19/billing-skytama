@extends('landing::site.layout')

@php($rp = fn ($v) => 'Rp'.number_format((float) $v, 0, ',', '.'))

@section('content')
@include('landing::site.partials.page-hero', ['title' => $package['name'], 'lead' => $package['tagline'], 'trail' => ['Paket' => route('landing.site.packages')]])

<section class="section">
    <div class="container detail">
        <div class="prose">
            @if($package['promo'])
                <p><a class="pkg-promo" href="{{ route('landing.site.promo', $package['promo']['slug']) }}">Termasuk promo: {{ $package['promo']['title'] }}</a></p>
            @endif

            @if($package['highlights'])
                <h2>Keunggulan paket</h2>
                <ul class="pkg-features">@foreach($package['highlights'] as $item)<li>{{ $item }}</li>@endforeach</ul>
            @endif

            @if($package['facilities'])
                <h2>Fasilitas yang Anda dapatkan</h2>
                <ul class="pkg-features">@foreach($package['facilities'] as $item)<li>{{ $item }}</li>@endforeach</ul>
            @endif

            @if($package['usage_note'])
                <h2>Cocok untuk</h2>
                @foreach(preg_split('/\R{2,}/', $package['usage_note']) as $para)<p>{{ trim($para) }}</p>@endforeach
            @endif

            @if($package['description'])
                <p>{{ $package['description'] }}</p>
            @endif

            @if($package['extra_info'])
                <h2>Informasi tambahan</h2>
                @foreach(preg_split('/\R{2,}/', $package['extra_info']) as $para)<p>{{ trim($para) }}</p>@endforeach
            @endif
        </div>

        <aside class="detail-aside">
            <div class="form-card">
                @if($package['download_speed'])<div class="pkg-speed">{{ $package['download_speed'] }}<small>Mbps</small></div>@endif
                <div class="pkg-price" style="border-top:0">
                    <strong>{{ $rp($package['monthly_price']) }}</strong> <span>/ bulan</span>
                </div>
                <ul class="spec">
                    @if($package['download_speed'])<li><span>Download</span><strong>{{ $package['download_speed'] }} Mbps</strong></li>@endif
                    @if($package['upload_speed'])<li><span>Upload</span><strong>{{ $package['upload_speed'] }} Mbps</strong></li>@endif
                    <li><span>Biaya pasang</span><strong>{{ $package['installation_fee'] > 0 ? $rp($package['installation_fee']) : 'Gratis' }}</strong></li>
                    @if($package['catalog'])<li><span>Kategori</span><strong>{{ $package['catalog'] }}</strong></li>@endif
                </ul>
                <div class="pkg-actions" style="margin-top:22px">
                    <a href="{{ route('landing.site.register', ['paket' => $package['slug']]) }}" class="btn btn-primary btn-lg btn-block">Daftar Paket Ini</a>
                    @if($adminWhatsApp)<a href="{{ $adminWhatsApp }}" class="btn btn-ghost btn-block" target="_blank" rel="noopener">Tanya Admin</a>@endif
                </div>
            </div>
        </aside>
    </div>
</section>

@if($others->isNotEmpty())
    <section class="section section-soft">
        <div class="container">
            <div class="section-head"><h2 class="section-title">Paket lainnya</h2></div>
            <div class="packages">
                @foreach($others as $p)@include('landing::site.partials.package-card', ['p' => $p])@endforeach
            </div>
        </div>
    </section>
@endif
@endsection
