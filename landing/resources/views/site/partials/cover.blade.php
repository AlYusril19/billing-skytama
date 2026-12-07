{{-- Gambar sampul halaman detail: tinggi dibatasi, klik untuk melihat ukuran penuh. Param: $src, $alt --}}
<button type="button" class="cover" data-full="{{ $src }}" data-caption="{{ $alt }}" aria-label="Perbesar gambar {{ $alt }}">
    <img src="{{ $src }}" alt="{{ $alt }}" width="1280" height="800">
    <span class="cover-zoom" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="16" height="16"><path d="M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm10 2-4.35-4.35M11 8v6M8 11h6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>
        Perbesar
    </span>
</button>
