{{--
    Kartu angka ringkasan.
    <x-stat label="Sisa Tagihan" :value="$total" money icon="bx-wallet" color="warning" :href="route(...)" hint="12 billing" />
--}}
@props([
    'label',
    'value',
    'money' => false,
    'icon' => null,
    'color' => 'primary',
    'hint' => null,
    'href' => null,
    // Nama nilai untuk pemantauan langsung: angka yang berubah disorot (assets/js/live.js).
    'liveKey' => null,
])

<div {{ $attributes->merge(['class' => 'card h-100']) }}>
    {{-- Kartu sempit: teks pindah ke bawah ikon (flex-wrap + basis), bukan keluar kartu. --}}
    <div class="card-body d-flex flex-wrap align-items-start gap-2 gap-sm-3">
        @if($icon)
            <span class="avatar flex-shrink-0">
                <span class="avatar-initial rounded bg-label-{{ $color }}"><i class="bx {{ $icon }}" aria-hidden="true"></i></span>
            </span>
        @endif
        <div class="min-w-0" style="flex: 1 1 7.5rem;">
            <p class="text-muted small mb-1">{{ $label }}</p>
            {{-- Nominal panjang di kartu sempit (HP / banyak kartu sebaris) boleh turun baris
                 di antara "Rp" dan angka; angkanya sendiri tidak pernah terpotong. --}}
            <p class="h5 mb-0" style="font-size: clamp(.95rem, .6rem + .9vw, 1.125rem); line-height: 1.25;" @if($liveKey) data-live-value="{{ $liveKey }}" @endif>
                @if($money)
                    <span class="text-nowrap">Rp</span> <span class="text-nowrap">{{ number_format((float) $value, 0, ',', '.') }}</span>
                @elseif(is_numeric($value))
                    <span class="text-nowrap">{{ number_format((float) $value, 0, ',', '.') }}</span>
                @else
                    <span class="text-nowrap">{{ $value }}</span>
                @endif
            </p>
            @if($hint || $href)
                <small class="text-muted">
                    {{ $hint }}
                    @if($href)
                        <a href="{{ $href }}" class="ms-1">Lihat<span class="visually-hidden"> {{ $label }}</span> →</a>
                    @endif
                </small>
            @endif
        </div>
    </div>
</div>
