@extends('layouts.app')

@section('title', 'Dashboard Jaringan')

@php
    $offlinePppoe = max(0, $stats['mapped'] - $stats['online']);
    $pppoeChart = [
        'labels' => ['Online', 'Tidak online', 'Belum dipetakan'],
        'series' => [$stats['online'], $offlinePppoe, $stats['unmapped']],
        'colors' => ['#71dd37', '#ffab00', '#a1acb8'],
    ];
@endphp

@section('content')

<x-page-header title="Dashboard Jaringan" subtitle="Status router MikroTik, PPPoE pelanggan, dan tindakan suspend / restore, diperbarui otomatis.">
    <x-slot:actions>
        <x-live-indicator interval="15" />
        @can('network.routers.manage')
        <a href="{{ route('network.routers.create') }}" class="btn btn-primary">
            <i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah Router
        </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<div data-live-region="stats">
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <x-stat label="Router Online" :value="$stats['routers_online'].' / '.$stats['routers']" icon="bx-server" live-key="routers"
                    :color="$stats['routers_offline'] > 0 ? 'danger' : 'success'"
                    :hint="$stats['routers_offline'] > 0 ? $stats['routers_offline'].' tidak dapat dihubungi' : 'semua router aktif terhubung'" :href="route('network.routers.index')" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat label="PPPoE Online" :value="$stats['online']" icon="bx-wifi" color="primary" live-key="online"
                    :hint="'dari '.$stats['mapped'].' terpetakan'" :href="route('network.mappings.index', ['state' => 'online'])" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat label="Belum Dipetakan" :value="$stats['unmapped']" icon="bx-unlink" color="secondary" live-key="unmapped"
                    hint="layanan aktif / suspend" :href="route('network.mappings.index', ['state' => 'unmapped'])" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat label="Menunggu Persetujuan" :value="$stats['pending_approval']" icon="bx-time" live-key="pending"
                    :color="$stats['pending_approval'] > 0 ? 'warning' : 'secondary'"
                    :hint="$stats['in_progress'].' antri / berjalan'" :href="route('network.actions.index', ['status' => 'pending_approval'])" />
        </div>
    </div>

    @if($stats['routers_offline'] > 0 || $stats['failed_24h'] > 0 || $stats['missing'] > 0)
        <div class="alert alert-warning d-flex gap-2" role="alert">
            <i class="bx bx-error fs-4" aria-hidden="true"></i>
            <ul class="mb-0 ps-3">
                @if($stats['routers_offline'] > 0)
                    <li>{{ $stats['routers_offline'] }} router tidak dapat dihubungi. Cek listrik / koneksi VPN router, lalu tekan <strong>Cek sekarang</strong>.</li>
                @endif
                @if($stats['failed_24h'] > 0)
                    <li><a href="{{ route('network.actions.index', ['status' => 'failed']) }}">{{ $stats['failed_24h'] }} tindakan gagal</a> dalam 24 jam terakhir.</li>
                @endif
                @if($stats['missing'] > 0)
                    <li><a href="{{ route('network.mappings.index', ['state' => 'missing']) }}">{{ $stats['missing'] }} layanan</a> secret PPPoE-nya tidak ditemukan di router.</li>
                @endif
            </ul>
        </div>
    @endif
</div>

<div class="row g-4 mb-4">
    <div class="col-xl-8">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h2 class="h5 mb-0">Router</h2>
            <small class="text-muted">Data router dibaca pemantau jaringan tiap 2 menit (satu koneksi API tetap), atau saat <strong>Cek sekarang</strong>.</small>
        </div>
        <div data-live-region="routers">
            <div class="row g-3">
                @forelse($routers as $router)
                    @php
                        $health = (array) $router->health;
                        $cpu = isset($health['cpu_load']) ? (int) $health['cpu_load'] : null;
                        $memory = isset($health['total_memory'], $health['free_memory']) && $health['total_memory'] > 0
                            ? (int) round((1 - $health['free_memory'] / $health['total_memory']) * 100) : null;
                        $barColor = fn (?int $v) => $v === null ? 'secondary' : ($v >= 85 ? 'danger' : ($v >= 65 ? 'warning' : 'success'));
                    @endphp
                    <div class="col-md-6">
                        <div class="card h-100 router-card router-{{ $router->is_active ? $router->last_status : 'inactive' }}">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                    <div class="min-w-0">
                                        <a href="{{ route('network.routers.show', $router) }}" class="fw-semibold">{{ $router->name }}</a>
                                        <small class="text-muted d-block text-truncate">{{ $router->identity ?: $router->host }} · RouterOS {{ $router->routeros_version ?: '-' }}</small>
                                    </div>
                                    @if($router->is_active)
                                        <x-status-badge type="router" :status="$router->last_status" />
                                    @else
                                        <span class="badge bg-label-secondary">Nonaktif</span>
                                    @endif
                                </div>

                                @if($router->last_error)
                                    <p class="small text-danger mb-2">{{ \Illuminate\Support\Str::limit($router->last_error, 120) }}</p>
                                @endif

                                <div class="row g-2 small mb-2">
                                    <div class="col-6">
                                        <div class="d-flex justify-content-between"><span class="text-muted">CPU</span><span data-live-value="cpu-{{ $router->id }}">{{ $cpu !== null ? $cpu.'%' : '-' }}</span></div>
                                        <div class="progress" role="progressbar" aria-label="CPU {{ $router->name }}" aria-valuenow="{{ $cpu ?? 0 }}" aria-valuemin="0" aria-valuemax="100">
                                            <div class="progress-bar bg-{{ $barColor($cpu) }}" style="width: {{ $cpu ?? 0 }}%"></div>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="d-flex justify-content-between"><span class="text-muted">Memori</span><span>{{ $memory !== null ? $memory.'%' : '-' }}</span></div>
                                        <div class="progress" role="progressbar" aria-label="Memori {{ $router->name }}" aria-valuenow="{{ $memory ?? 0 }}" aria-valuemin="0" aria-valuemax="100">
                                            <div class="progress-bar bg-{{ $barColor($memory) }}" style="width: {{ $memory ?? 0 }}%"></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="d-flex flex-wrap justify-content-between gap-2 small">
                                    <span><i class="bx bx-wifi text-primary" aria-hidden="true"></i> <strong data-live-value="sessions-{{ $router->id }}">{{ $router->active_sessions ?? '-' }}</strong> sesi aktif</span>
                                    <span><i class="bx bx-user" aria-hidden="true"></i> {{ $router->connections_count }} layanan</span>
                                    <span class="text-muted" title="Uptime router"><i class="bx bx-time-five" aria-hidden="true"></i> {{ \App\Support\RouterOsUptime::days($health['uptime'] ?? null) ?? '-' }}</span>
                                </div>

                                <div class="d-flex justify-content-between align-items-center mt-3">
                                    <small class="text-muted">Dicek <x-time :at="$router->last_checked_at" /></small>
                                    @if($router->is_active)
                                        <button type="button" class="btn btn-sm btn-outline-primary"
                                                data-live-action="{{ route('network.routers.poll', $router) }}" data-busy-text="Mengecek…">
                                            <i class="bx bx-pulse me-1" aria-hidden="true"></i>Cek sekarang<span class="visually-hidden"> {{ $router->name }}</span>
                                        </button>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="col-12"><x-card><x-empty text="Belum ada router. Tambahkan router MikroTik untuk memulai." /></x-card></div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <x-card title="PPPoE pelanggan" class="h-100">
            <div data-chart="donut" data-chart-height="260">
                <div data-live-region="pppoe-chart" hidden>
                    <script type="application/json" data-chart-data>@json($pppoeChart)</script>
                </div>
                <div data-chart-canvas class="chart-placeholder" role="img" aria-label="Komposisi status PPPoE pelanggan">
                    <ul class="list-unstyled small mb-0">
                        <li>Online: {{ $stats['online'] }}</li>
                        <li>Tidak online: {{ $offlinePppoe }}</li>
                        <li>Belum dipetakan: {{ $stats['unmapped'] }}</li>
                    </ul>
                </div>
            </div>
            <p class="small text-muted mb-0 mt-2">"Tidak online" = sudah dipetakan tetapi tidak ada sesi PPPoE saat sinkron terakhir (modem mati, terputus, atau diisolir).</p>
        </x-card>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h2 class="h5 mb-0">Tindakan Terbaru</h2>
        <a href="{{ route('network.actions.index') }}" class="btn btn-sm btn-outline-primary">Semua tindakan</a>
    </div>
    <div data-live-region="actions">
        @include('network.actions._table', ['actions' => $recentActions])
    </div>
</div>

@endsection

@push('scripts')
<script src="{{ asset('assets/vendor/libs/apex-charts/apexcharts.js') }}"></script>
<script src="{{ asset('assets/js/live-charts.js') }}?v={{ @filemtime(public_path('assets/js/live-charts.js')) }}"></script>
@endpush
