@extends('landing::site.layout')

@section('content')
@include('landing::site.partials.page-hero', ['title' => 'Layanan Lainnya', 'lead' => 'Solusi jaringan dan teknologi untuk rumah, bisnis, sekolah, dan instansi. Hubungi kami untuk konsultasi dan penawaran.'])

<section class="section">
    <div class="container">
        @if($services->isEmpty())
            <div class="empty">Belum ada layanan yang ditampilkan.</div>
        @else
            <div class="grid grid-3">
                @foreach($services as $service)@include('landing::site.partials.service-card', ['service' => $service])@endforeach
            </div>
        @endif
    </div>
</section>
@endsection
