{{-- Wadah tombol aksi per baris tabel. --}}
<div {{ $attributes->merge(['class' => 'd-flex flex-wrap gap-1', 'role' => 'group', 'aria-label' => 'Aksi']) }}>
    {{ $slot }}
</div>
