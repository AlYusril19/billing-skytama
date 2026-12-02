@extends('layouts.app')

@section('title', 'Kesehatan Server')

@section('content')

@php
    $badge = ['ok' => ['success', 'bx-check-circle', 'OK'], 'warn' => ['warning', 'bx-error', 'Perlu dicek'], 'fail' => ['danger', 'bx-x-circle', 'Bermasalah']];
@endphp

<x-page-header title="Kesehatan Server"
               :subtitle="'Paket & pengaturan yang kurang di server ini agar semua fitur berjalan maksimal · diperiksa '.$checkedAt->format('d/m/Y H:i:s')">
    <x-slot:actions>
        <a href="{{ route('system.server-health') }}" class="btn btn-outline-primary"><i class="bx bx-refresh me-1" aria-hidden="true"></i>Periksa ulang</a>
    </x-slot:actions>
</x-page-header>

<div class="row g-3 mb-4">
    <div class="col-4"><x-stat label="Bermasalah" :value="$summary['fail']" icon="bx-x-circle" color="danger" /></div>
    <div class="col-4"><x-stat label="Perlu dicek" :value="$summary['warn']" icon="bx-error" color="warning" /></div>
    <div class="col-4"><x-stat label="OK" :value="$summary['ok']" icon="bx-check-circle" color="success" /></div>
</div>

@if($summary['fail'] === 0 && $summary['warn'] === 0)
    <div class="alert alert-success" role="status"><i class="bx bx-check-circle me-1" aria-hidden="true"></i>Semua pemeriksaan lulus. Server siap dipakai penuh.</div>
@else
    <div class="alert alert-info small" role="note">
        <strong>Bermasalah</strong> = fungsi utama tidak jalan; <strong>Perlu dicek</strong> = fitur tertentu tidak jalan atau kurang optimal.
        Setelah memasang paket / mengubah php.ini, <strong>restart web server</strong> (Apache / php-fpm) lalu klik <em>Periksa ulang</em>.
    </div>
@endif

@foreach($groups as $group)
    @php($problems = collect($group['items'])->where('status', '!=', 'ok')->count())
    <div class="card mb-4">
        <div class="card-header d-flex align-items-center justify-content-between">
            <h5 class="mb-0">{{ $group['title'] }}</h5>
            @if($problems)
                <span class="badge bg-label-warning">{{ $problems }} perlu perhatian</span>
            @else
                <span class="badge bg-label-success">semua OK</span>
            @endif
        </div>
        <div class="table-responsive">
            <table class="table mb-0">
                <caption class="visually-hidden">{{ $group['title'] }}</caption>
                <thead>
                    <tr><th scope="col" style="width: 26%">Pemeriksaan</th><th scope="col" style="width: 18%">Kondisi</th><th scope="col">Dampak &amp; cara memperbaiki</th></tr>
                </thead>
                <tbody>
                    @foreach($group['items'] as $item)
                        @php([$color, $icon, $text] = $badge[$item['status']])
                        <tr class="{{ $item['status'] === 'fail' ? 'table-danger' : '' }}">
                            <td class="fw-semibold"><code class="text-body">{{ $item['label'] }}</code></td>
                            <td>
                                <span class="badge bg-label-{{ $color }}"><i class="bx {{ $icon }} me-1" aria-hidden="true"></i>{{ $text }}</span>
                                <small class="d-block text-muted mt-1">{{ $item['value'] }}</small>
                            </td>
                            <td class="small">
                                @if($item['impact'])<div>{{ $item['impact'] }}</div>@endif
                                @if($item['fix'])<div class="text-muted mt-1"><i class="bx bx-wrench me-1" aria-hidden="true"></i>{{ $item['fix'] }}</div>@endif
                                @if(! $item['impact'] && ! $item['fix'])<span class="text-muted">-</span>@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endforeach

<p class="small text-muted">PHP yang diperiksa adalah PHP yang melayani web ({{ PHP_SAPI }}). PHP untuk cron/scheduler (CLI) bisa berbeda; periksa dengan <code>php -m</code> di terminal server.</p>
@endsection
