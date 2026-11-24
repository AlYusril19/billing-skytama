<a
    href="{{ $href }}"
    {{ $attributes->merge([
        'class' => 'btn btn-primary'
    ]) }}>

    <i class="bx bx-plus me-1"></i>

    {{ $slot }}

</a>