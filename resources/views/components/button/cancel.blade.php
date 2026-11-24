@props([
    'href' => url()->previous(),
])

<a
    href="{{ $href }}"
    {{ $attributes->merge([
        'class' => 'btn btn-secondary'
    ]) }}>

    <i class="bx bx-arrow-back me-1"></i>

    {{ $slot ?: 'Batal' }}

</a>