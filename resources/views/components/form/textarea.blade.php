@props([
    'label',
    'name',
    'rows' => 3,
    'required' => false,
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

    <textarea
        id="{{ $id }}"
        name="{{ $name }}"
        rows="{{ $rows }}"
        @if($required) required aria-required="true" @endif
        @if($hasError) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
        {{ $attributes->except('id')->merge([
            'class' => 'form-control'.($hasError ? ' is-invalid' : ''),
        ]) }}
    >@if(old($dot) !== null){{ old($dot) }}@else{!! trim((string) $slot) /* slot sudah di-escape oleh pemanggil */ !!}@endif</textarea>

    @error($dot)
        <div id="{{ $id }}-error" class="invalid-feedback">{{ $message }}</div>
    @enderror

</div>
