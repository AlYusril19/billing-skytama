@props([
    'label',
    'name',
    'rows'=>3,
])

<div class="mb-3">

    <label
        class="form-label">

        {{ $label }}

    </label>

    <textarea

        name="{{ $name }}"

        rows="{{ $rows }}"

        {{ $attributes->merge([
            'class'=>'form-control '.($errors->has($name)?'is-invalid':'')
        ]) }}

    >{{ old($name,$slot) }}</textarea>

    @error($name)

        <div class="invalid-feedback">

            {{ $message }}

        </div>

    @enderror

</div>