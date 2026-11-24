<div class="mb-4">

    <label
        for="{{ $configuration->key }}"
        class="form-label">

        {{ $configuration->description }}

    </label>

    <input
        id="{{ $configuration->key }}"
        type="{{ $configuration->type == 'integer' ? 'number' : 'text' }}"
        name="configurations[{{ $configuration->key }}]"
        value="{{ old('configurations.'.$configuration->key, $configuration->value) }}"
        class="form-control">

</div>