{{--
    Tombol ikon kecil yang tetap aksesibel: label dibaca screen reader
    dan muncul sebagai tooltip.
    <x-button.icon :href="..." icon="bx-edit" label="Edit" variant="warning" />
    <x-button.icon type="submit" icon="bx-archive" label="Arsipkan" variant="danger" />
--}}
@props([
    'href' => null,
    'icon',
    'label',
    'variant' => 'secondary',
    'type' => 'button',
])

@php($classes = "btn btn-sm btn-icon btn-outline-{$variant}")

@if($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes, 'title' => $label, 'aria-label' => $label]) }}>
        <i class="bx {{ $icon }}" aria-hidden="true"></i>
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes, 'title' => $label, 'aria-label' => $label]) }}>
        <i class="bx {{ $icon }}" aria-hidden="true"></i>
    </button>
@endif
