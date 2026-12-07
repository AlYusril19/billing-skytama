@php($wa = app(\Landing\Services\SiteContent::class)->serviceWhatsAppUrl($service))
<article class="card">
    @if($service->image_url)
        <a href="{{ route('landing.site.service', $service->slug) }}" class="card-media" aria-label="Lihat detail {{ $service->name }}"><img src="{{ $service->image_url }}" alt="{{ $service->name }}" loading="lazy" width="640" height="400"></a>
    @else
        <span class="card-icon" aria-hidden="true">{{ mb_strtoupper(mb_substr($service->name, 0, 1)) }}</span>
    @endif
    <div class="card-body">
        <div class="card-meta">{{ $service->category }}</div>
        <h3 class="card-title"><a href="{{ route('landing.site.service', $service->slug) }}">{{ $service->name }}</a></h3>
        <p class="card-text">{{ $service->summary ?: \Illuminate\Support\Str::limit(\Landing\Support\RichText::plainText($service->description), 140) }}</p>
        <div class="card-foot card-foot-split">
            <a href="{{ route('landing.site.service', $service->slug) }}" class="card-link">Lihat detail →</a>
            @if($wa)
                <a href="{{ $wa }}" class="btn btn-wa" target="_blank" rel="noopener">{{ $service->button_label ?: 'Hubungi '.(\Landing\Models\AddonService::TARGETS[$service->contact_target] ?? 'Admin') }}</a>
            @endif
        </div>
    </div>
</article>
