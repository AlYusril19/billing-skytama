{{--
    Indikator & pengatur pemantauan langsung. Halaman diminta ulang tiap `interval` detik
    (header X-Live-Refresh → layout hanya merender konten), lalu setiap elemen
    [data-live-region="nama"] yang berubah diganti. Lihat public/assets/js/live.js.

    <x-live-indicator interval="15" />
--}}
@props(['interval' => 20, 'url' => null])

<div class="live-indicator" data-live-page data-interval="{{ (int) $interval }}" @if($url) data-url="{{ $url }}" @endif
     {{ $attributes }}>
    <span class="live-dot live-dot-ok" data-live-dot aria-hidden="true"></span>
    <span data-live-text class="live-clock">Live</span>
    <span data-live-age class="text-muted small d-none d-sm-inline" aria-hidden="true"></span>
    <span class="visually-hidden">Halaman diperbarui otomatis setiap {{ (int) $interval }} detik.</span>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-live-now title="Perbarui sekarang" data-no-loading>
        <i class="bx bx-refresh" aria-hidden="true"></i><span class="visually-hidden">Perbarui sekarang</span>
    </button>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-live-toggle aria-pressed="false" data-no-loading>
        <i class="bx bx-pause" aria-hidden="true"></i><span class="visually-hidden">Jeda pemantauan</span>
    </button>
</div>
