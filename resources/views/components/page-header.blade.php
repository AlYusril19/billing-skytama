@props([
    'title',
    'subtitle' => null,
])

<div class="d-flex justify-content-between align-items-center mb-4">

    <div>

        <h4 class="fw-bold mb-1">

            {{ $title }}

        </h4>

        @if($subtitle)

            <small class="text-muted">

                {{ $subtitle }}

            </small>

        @endif

    </div>

    <div>

        {{ $actions ?? '' }}

    </div>

</div>