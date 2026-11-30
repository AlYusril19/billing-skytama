{{-- Kembali ke tabel customer (filter, pencarian & halaman terakhir tetap). --}}
<a href="{{ session('customers.list_url', route('customers.index')) }}"
   {{ $attributes->merge(['class' => 'btn btn-secondary']) }}>
    <i class="bx bx-arrow-back me-1" aria-hidden="true"></i>{{ $slot->isEmpty() ? 'Kembali' : $slot }}
</a>
