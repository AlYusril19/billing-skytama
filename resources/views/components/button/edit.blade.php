@props([
    'href' => '#'
])

<a
    href="{{ $href }}"
    {{ $attributes->merge([
        'class' => 'btn btn-warning'
    ]) }}>

    <i class="bx bx-edit me-1"></i>

    {{ $slot ?: 'Edit' }}

</a>