@php($map = ['paid' => ['success', 'Lunas'], 'partial' => ['warning', 'Bayar sebagian'], 'unpaid' => ['danger', 'Belum bayar']])
<span class="badge bg-label-{{ $map[$state][0] ?? 'secondary' }}">{{ $map[$state][1] ?? $state }}</span>
