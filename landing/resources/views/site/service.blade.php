@extends('landing::site.layout')

@php($wa = app(\Landing\Services\SiteContent::class)->serviceWhatsAppUrl($service))

@section('content')
@include('landing::site.partials.page-hero', ['title' => $service->name, 'lead' => $service->summary, 'trail' => ['Layanan' => route('landing.site.services')]])

<section class="section">
    <div class="container detail">
        <div class="prose">
            @if($service->image_url)<div class="cover"><img src="{{ $service->image_url }}" alt="{{ $service->name }}" width="1280" height="800"></div>@endif
            @foreach(preg_split('/\R{2,}/', (string) $service->description) as $para)
                @if(trim($para) !== '')<p>{!! nl2br(e(trim($para))) !!}</p>@endif
            @endforeach
        </div>
        <aside class="detail-aside">
            <div class="form-card">
                <div class="card-meta">{{ $service->category }}</div>
                <h2 style="font-size:1.2rem">Tertarik dengan layanan ini?</h2>
                <p class="section-lead" style="font-size:.95rem">Hubungi {{ \Landing\Models\AddonService::TARGETS[$service->contact_target] ?? 'Admin' }} kami untuk konsultasi, survei lokasi, dan penawaran harga.</p>
                @if($wa)<a href="{{ $wa }}" class="btn btn-wa btn-lg btn-block" target="_blank" rel="noopener">{{ $service->button_label ?: 'Hubungi via WhatsApp' }}</a>@endif
            </div>
        </aside>
    </div>
</section>
@endsection
