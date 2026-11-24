@props([
    'label',
    'name',
    'type' => 'text',
    'value' => '',
    'required' => false,
    'placeholder' => '',
    'help' => null,
])

@php($id = $attributes->get('id', str_replace(['[', ']'], ['_', ''], $name)))
@php($dot = trim(str_replace(['[', ']'], ['.', ''], $name), '.'))
@php($hasError = $errors->has($dot))

<div class="mb-3">

    <label for="{{ $id }}" class="form-label">
        {{ $label }}
        @if($required)
            <span class="text-danger" aria-hidden="true">*</span>
        @endif
    </label>

    <input
        id="{{ $id }}"
        type="{{ $type }}"
        name="{{ $name }}"
        value="{{ old($dot, $value) }}"
        @if($placeholder) placeholder="{{ $placeholder }}" @endif
        @if($required) required aria-required="true" @endif
        @if($hasError) aria-invalid="true" @endif
        @if($hasError || $help) aria-describedby="{{ $hasError ? $id.'-error' : $id.'-help' }}" @endif
        {{ $attributes->except('id')->merge([
            'class' => 'form-control'.($hasError ? ' is-invalid' : ''),
        ]) }}
    >

    @if($help && ! $hasError)
        <div id="{{ $id }}-help" class="form-text">{{ $help }}</div>
    @endif

    @error($dot)
        <div id="{{ $id }}-error" class="invalid-feedback">{{ $message }}</div>
    @enderror

</div>
