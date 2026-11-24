<button
    type="{{ $type ?? 'submit' }}"
    {{ $attributes->merge([
        'class' => 'btn btn-primary'
    ]) }}>

    <i class="bx bx-save me-1"></i>

    {{ $slot ?: 'Simpan' }}

</button>