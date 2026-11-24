@props([
    'title' => null,
    'subtitle' => null,
])

<div {{ $attributes->merge(['class' => 'card']) }}>

    @if($title || $subtitle)
        <div class="card-header">

            @if($title)
                <h5 class="card-title mb-1">{{ $title }}</h5>
            @endif

            @if($subtitle)
                <small class="text-muted">
                    {{ $subtitle }}
                </small>
            @endif

        </div>
    @endif

    <div class="card-body">

        {{ $slot }}

    </div>

    @isset($footer)

        <div class="card-footer text-end">

            {{ $footer }}

        </div>

    @endisset

</div>