@props([
    'title',
    'subtitle' => null,
])

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">

    <div>
        <h1 class="h4 fw-bold mb-1">{{ $title }}</h1>

        @if($subtitle)
            <p class="text-muted small mb-0">{{ $subtitle }}</p>
        @endif
    </div>

    @isset($actions)
        <div class="d-flex flex-wrap gap-2 d-print-none">
            {{ $actions }}
        </div>
    @endisset

</div>
