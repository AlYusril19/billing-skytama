@props([
    'label',
    'name',
    'options' => [],
    'selected' => '',
    'placeholder' => '-- Pilih --',
])

<div class="mb-3">

    <label
        for="{{ $name }}"
        class="form-label">

        {{ $label }}

    </label>

    <select
        id="{{ $name }}"
        name="{{ $name }}"
        {{ $attributes->merge([
            'class' => 'form-select '.($errors->has($name) ? 'is-invalid' : '')
        ]) }}>

        @if ($slot->isNotEmpty())

            {{ $slot }}

        @else

            <option value="">
                {{ $placeholder }}
            </option>

            @foreach($options as $value => $text)

                <option
                    value="{{ $value }}"
                    @selected(old($name, $selected) == $value)>

                    {{ $text }}

                </option>

            @endforeach

        @endif

    </select>

    @error($name)

        <div class="invalid-feedback">

            {{ $message }}

        </div>

    @enderror

</div>