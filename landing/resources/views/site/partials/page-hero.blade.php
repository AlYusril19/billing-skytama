<section class="page-hero">
    <div class="container">
        <div class="breadcrumb"><a href="{{ route('landing.site.home') }}">Beranda</a>@foreach($trail ?? [] as $label => $url) / <a href="{{ $url }}">{{ $label }}</a>@endforeach</div>
        <h1>{{ $title }}</h1>
        @if(! empty($lead))<p>{{ $lead }}</p>@endif
    </div>
</section>
