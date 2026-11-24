@props([
    'name' => 'search',
    'label' => 'Pencarian',
    'placeholder' => 'Cari data…',
])

<div {{ $attributes->merge(['class' => 'col-md-5']) }}>
    <label for="filter-{{ $name }}" class="form-label">{{ $label }}</label>
    <input
        id="filter-{{ $name }}"
        type="search"
        name="{{ $name }}"
        value="{{ request($name) }}"
        class="form-control"
        placeholder="{{ $placeholder }}">
</div>
