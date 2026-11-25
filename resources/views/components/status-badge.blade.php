{{--
    Badge status yang konsisten di semua halaman.
    <x-status-badge type="customer" :status="$customer->status" />
    type: customer | service | billing | notification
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
        'notification' => [
            'pending' => ['Menunggu', 'warning'],
            'sending' => ['Mengirim', 'info'],
            'sent' => ['Terkirim', 'success'],
            'failed' => ['Gagal', 'danger'],
        ],
        'online' => [
            'pending' => ['Menunggu bayar', 'warning'],
            'paid' => ['Dibayar', 'success'],
            'failed' => ['Gagal', 'danger'],
            'expired' => ['Kedaluwarsa', 'secondary'],
        ],
    ];

    [$label, $color] = $map[$type][$status] ?? [ucfirst((string) $status), 'secondary'];

    if ($type === 'billing' && $overdue) {
        [$label, $color] = ['Lewat Jatuh Tempo', 'danger'];
    }
@endphp

<span {{ $attributes->merge(['class' => "badge bg-label-{$color}"]) }}>{{ $label }}</span>
