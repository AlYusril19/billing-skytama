{{--
    Badge status yang konsisten di semua halaman.
    <x-status-badge type="customer" :status="$customer->status" />
    type: customer | service | billing
--}}
@props([
    'type',
    'status',
    'overdue' => false,
])

@php
    $map = [
        'customer' => [
            'prospect' => ['Prospek', 'info'],
            'active' => ['Aktif', 'success'],
            'inactive' => ['Nonaktif', 'secondary'],
        ],
        'service' => [
            'pending' => ['Pending', 'warning'],
            'active' => ['Aktif', 'success'],
            'suspended' => ['Suspend', 'danger'],
            'terminated' => ['Diputus', 'secondary'],
        ],
        'billing' => [
            'unpaid' => ['Belum Lunas', 'warning'],
            'paid' => ['Lunas', 'success'],
            'cancelled' => ['Dibatalkan', 'secondary'],
        ],
    ];

    [$label, $color] = $map[$type][$status] ?? [ucfirst((string) $status), 'secondary'];

    if ($type === 'billing' && $overdue) {
        [$label, $color] = ['Lewat Jatuh Tempo', 'danger'];
    }
@endphp

<span {{ $attributes->merge(['class' => "badge bg-label-{$color}"]) }}>{{ $label }}</span>
