{{-- Pencapaian vs Target 1/2. Param: $totals (percentage, collected, responsibility, target) --}}
@php
    $pct = $totals['percentage'];
    $t1 = $totals['target']['target_1'];
    $t2 = $totals['target']['target_2'];
    $sourceLabel = ['collector' => 'target khusus petugas', 'team' => 'target khusus tim', 'snapshot' => 'snapshot periode', 'company' => 'target umum'][$totals['target']['source']] ?? $totals['target']['source'];
    $color = $t2['achieved'] ? 'success' : ($t1['achieved'] ? 'info' : 'warning');
@endphp
<div>
    <div class="d-flex justify-content-between small mb-1">
        <span>Pencapaian <strong>{{ $pct === null ? '-' : number_format($pct, 1, ',', '.').'%' }}</strong></span>
        <span class="text-muted">T1 {{ rtrim(rtrim(number_format($t1['percentage'], 2, ',', '.'), '0'), ',') }}% · T2 {{ rtrim(rtrim(number_format($t2['percentage'], 2, ',', '.'), '0'), ',') }}%</span>
    </div>
    <div class="progress" style="height: 10px;" role="progressbar" aria-label="Pencapaian target" aria-valuenow="{{ (int) min(100, $pct ?? 0) }}" aria-valuemin="0" aria-valuemax="100">
        <div class="progress-bar bg-{{ $color }}" style="width: {{ min(100, $pct ?? 0) }}%"></div>
    </div>
    <div class="small text-muted mt-1">
        @if($t1['achieved'] && $t2['achieved'])
            Target 1 & 2 tercapai.
        @elseif($t1['achieved'])
            Target 1 tercapai · kurang @rupiah($t2['shortfall']) untuk Target 2.
        @else
            Kurang @rupiah($t1['shortfall']) untuk Target 1.
        @endif
        <span class="d-block">Sumber: {{ $sourceLabel }}</span>
    </div>
</div>
