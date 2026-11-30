{{--
    Waktu relatif yang berjalan sendiri ("baru saja", "5 menit lalu") — assets/js/live.js.
    Tanpa JavaScript tampil sebagai tanggal biasa; tanggal lengkap ada di tooltip.

    <x-time :at="$payment->created_at" />
--}}
@props(['at' => null])

@if($at)
    @php($at = \Illuminate\Support\Carbon::parse($at))
    <time datetime="{{ $at->toIso8601String() }}" data-relative title="{{ $at->translatedFormat('l, d F Y H:i') }}" {{ $attributes }}>{{ $at->format('d/m/Y H:i') }}</time>
@else
    <span class="text-muted">-</span>
@endif
