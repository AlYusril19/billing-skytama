@extends('landing::site.layout')

@section('content')
@include('landing::site.partials.page-hero', ['title' => 'Paket Internet', 'lead' => 'Internet unlimited untuk rumah, UMKM, dan sekolah. Harga per bulan, tanpa batas kuota.'])

<section class="section section-soft">
    <div class="container">
        @if($packages->isEmpty())
            <div class="empty">Daftar paket sedang diperbarui. Silakan hubungi Admin melalui WhatsApp.</div>
        @else
            <div class="packages">
                @foreach($packages as $p)
                    @include('landing::site.partials.package-card', ['p' => $p, 'featured' => filled($p['badge'])])
                @endforeach
            </div>
        @endif

        <div class="cta-band" style="margin-top:56px">
            <div>
                <h2>Bingung memilih paket?</h2>
                <p>Ceritakan kebutuhan Anda, Admin kami bantu rekomendasikan paket yang pas.</p>
            </div>
            @if($adminWhatsApp)<a href="{{ $adminWhatsApp }}" class="btn btn-light btn-lg" target="_blank" rel="noopener">Konsultasi via WhatsApp</a>@endif
        </div>
    </div>
</section>
@endsection
