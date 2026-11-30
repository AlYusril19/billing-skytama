@extends('landing::site.layout')

@section('content')
@include('landing::site.partials.page-hero', [
    'title' => $promo->title,
    'lead' => $promo->ends_at ? 'Berlaku '.$promo->starts_at->translatedFormat('d F Y').' – '.$promo->ends_at->translatedFormat('d F Y') : 'Berlaku mulai '.$promo->starts_at->translatedFormat('d F Y'),
])

<section class="section">
    <div class="container">
        <div class="detail">
            <div class="prose">
                @if($promo->image_url)<div class="cover"><img src="{{ $promo->image_url }}" alt="{{ $promo->title }}" width="1280" height="720"></div>@endif
                @foreach(preg_split('/\R{2,}/', (string) $promo->description) as $para)
                    @if(trim($para) !== '')<p>{{ trim($para) }}</p>@endif
                @endforeach
            </div>
            <aside class="detail-aside">
                <div class="form-card">
                    <h2 style="font-size:1.15rem">Paket dalam promo</h2>
                    <ul class="spec">
                        @foreach($packages as $p)
                            <li><a href="{{ route('landing.site.package', $p['slug']) }}">{{ $p['name'] }}</a><strong>Rp{{ number_format($p['monthly_price'], 0, ',', '.') }}</strong></li>
                        @endforeach
                    </ul>
                    <a href="{{ route('landing.site.register', ['paket' => $packages->first()['slug']]) }}" class="btn btn-accent btn-lg btn-block" style="margin-top:22px">Ambil Promo</a>
                </div>
            </aside>
        </div>
    </div>
</section>
@endsection
