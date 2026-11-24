@props([
    'label',
    'name',
    'options' => [],
    'selected' => '',
    'placeholder' => '-- Pilih --',
    'required' => false,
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

    <select
        id="{{ $id }}"
        name="{{ $name }}"
        @if($required) required aria-required="true" @endif
        @if($hasError) aria-invalid="true" @endif
        @if($hasError || $help) aria-describedby="{{ $hasError ? $id.'-error' : $id.'-help' }}" @endif
        {{ $attributes->except('id')->merge([
            'class' => 'form-select'.($hasError ? ' is-invalid' : ''),
        ]) }}>

        @if ($slot->isNotEmpty())
            {{ $slot }}
        @else
            @if($placeholder)
                <option value="">{{ $placeholder }}</option>
            @endif

            @foreach($options as $value => $text)
                <option value="{{ $value }}" @selected((string) old($dot, $selected) === (string) $value)>
                    {{ $text }}
                </option>
            @endforeach
        @endif

    </select>

    @if($help && ! $hasError)
        <div id="{{ $id }}-help" class="form-text">{{ $help }}</div>
    @endif

    @error($dot)
        <div id="{{ $id }}-error" class="invalid-feedback">{{ $message }}</div>
    @enderror

</div>
