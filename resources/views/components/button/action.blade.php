{{-- <div
    class="btn-group">

    {{ $slot }}

</div> --}}
@props([
    'href' => '#'
])

<a
    href="{{ $href }}"
    {{ $attributes->merge([
        'class' => 'btn btn-primary'
    ]) }}>

    <i class="bx bx-plus me-1"></i>

    {{ $slot ?: 'Edit' }}

</a>