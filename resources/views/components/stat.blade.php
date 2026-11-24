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
])

<div {{ $attributes->merge(['class' => 'card h-100']) }}>
    <div class="card-body d-flex align-items-start gap-3">
        @if($icon)
            <span class="avatar flex-shrink-0">
                <span class="avatar-initial rounded bg-label-{{ $color }}"><i class="bx {{ $icon }}" aria-hidden="true"></i></span>
            </span>
        @endif
        <div class="min-w-0">
            <p class="text-muted small mb-1">{{ $label }}</p>
            <p class="h5 mb-0 text-nowrap">
                @if($money)
                    @rupiah($value)
                @else
                    {{ number_format((float) $value, 0, ',', '.') }}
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
