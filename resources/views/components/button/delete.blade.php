<button
    type="submit"
    {{ $attributes->merge([
        'class' => 'btn btn-danger'
    ]) }}>

    <i class="bx bx-trash me-1"></i>

    {{ $slot ?: 'Hapus' }}

</button>