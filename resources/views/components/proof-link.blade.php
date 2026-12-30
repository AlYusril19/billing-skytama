@props(['href', 'path' => null, 'title' => 'Bukti pembayaran'])
{{-- Tautan foto / bukti yang dibuka di popup <x-proof-viewer>. $path = nama berkas, untuk membedakan gambar dan PDF. --}}
<a href="{{ $href }}" data-proof-viewer data-proof-type="{{ str_ends_with(strtolower((string) $path), '.pdf') ? 'pdf' : 'image' }}" data-proof-title="{{ $title }}" {{ $attributes }}>{{ $slot }}</a>
