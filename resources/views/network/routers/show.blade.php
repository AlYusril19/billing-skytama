@extends('layouts.app')

@section('title', 'Router '.$router->name)

@section('content')

<x-page-header :title="$router->name" :subtitle="$router->host.':'.$router->port.($router->location ? ' · '.$router->location : '')">
    <x-slot:actions>
        <a href="{{ route('network.routers.index') }}" class="btn btn-outline-secondary">
            <i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Kembali
        </a>
        @can('network.routers.manage')
            <form action="{{ route('network.routers.test', $router) }}" method="POST" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-outline-primary"><i class="bx bx-plug me-1" aria-hidden="true"></i>Tes Koneksi</button>
            </form>
        @endcan
        @can('network.mapping')
            <form action="{{ route('network.routers.sync', $router) }}" method="POST" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-primary" @disabled(! $router->is_active)><i class="bx bx-refresh me-1" aria-hidden="true"></i>Sinkronkan PPPoE</button>
            </form>
        @endcan
        @can('network.routers.manage')
            <a href="{{ route('network.routers.edit', $router) }}" class="btn btn-warning"><i class="bx bx-edit me-1" aria-hidden="true"></i>Ubah</a>
        @endcan
    </x-slot:actions>
</x-page-header>

@unless($router->use_ssl)
    <div class="alert alert-warning" role="note">
        Koneksi API tanpa TLS. Pastikan router hanya diakses lewat VPN / jaringan manajemen, atau aktifkan API-SSL (port 8729).
    </div>
@endunless

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <x-card>
            <p class="text-muted small mb-1">Status</p>
            @if($router->is_active)
                <x-status-badge type="router" :status="$router->last_status" class="fs-6" />
            @else
                <span class="badge bg-label-secondary fs-6">Nonaktif</span>
            @endif
            <small class="text-muted d-block mt-1">dicek {{ $router->last_checked_at?->diffForHumans() ?? 'belum pernah' }}</small>
        </x-card>
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-card>
            <p class="text-muted small mb-1">RouterOS</p>
            <p class="h5 mb-0">{{ $router->routeros_version ?: '-' }}</p>
            <small class="text-muted">{{ $router->identity ?: '' }} {{ $router->health['board_name'] ?? '' }}</small>
        </x-card>
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-card>
            <p class="text-muted small mb-1">CPU / Uptime</p>
            <p class="h5 mb-0">{{ isset($router->health['cpu_load']) ? $router->health['cpu_load'].'%' : '-' }}</p>
            <small class="text-muted">{{ \App\Support\RouterOsUptime::days($router->health['uptime'] ?? null) }}</small>
        </x-card>
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-card>
            <p class="text-muted small mb-1">Sesi PPPoE Aktif</p>
            <p class="h5 mb-0">{{ $router->active_sessions ?? '-' }}</p>
            <small class="text-muted">{{ $router->connections_count }} layanan dipetakan</small>
        </x-card>
    </div>
</div>

@if($router->last_error)
    <div class="alert alert-danger" role="alert">{{ $router->last_error }}</div>
@endif

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><h2 class="h5 mb-0">Riwayat Sync &amp; Health Check</h2></div>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <caption class="visually-hidden">Riwayat sinkronisasi dan health check</caption>
                    <thead>
                        <tr>
                            <th scope="col">Waktu</th>
                            <th scope="col">Jenis</th>
                            <th scope="col">Hasil</th>
                            <th scope="col">Oleh</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($logs as $log)
                            <tr>
                                <td class="small text-nowrap">{{ $log->created_at?->format('d/m/Y H:i') }}</td>
                                <td>{{ $log->type === 'sync' ? 'Sync PPPoE' : 'Health' }}</td>
                                <td class="small">
                                    @if($log->status === 'succeeded')
                                        <span class="badge bg-label-success">OK</span>
                                        @if($log->type === 'sync')
                                            {{ $log->secrets_count }} secret · {{ $log->matched_count }} cocok · {{ $log->unmatched_secrets_count }} belum dipetakan · {{ $log->missing_secrets_count }} hilang
                                        @else
                                            {{ $log->active_count }} sesi aktif
                                        @endif
                                    @else
                                        <span class="badge bg-label-danger">Gagal</span> {{ $log->error }}
                                    @endif
                                </td>
                                <td class="small">{{ $log->trigger?->name ?? 'Jadwal' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4"><x-empty text="Belum ada riwayat." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <x-card title="Secret Belum Dipetakan" subtitle="Dari sinkronisasi terakhir. Petakan lewat menu Pemetaan PPPoE.">
            @if($unmatched === [])
                <p class="text-muted mb-0">Tidak ada (atau belum pernah sinkronisasi).</p>
            @else
                <ul class="list-unstyled mb-0" style="max-height: 360px; overflow-y: auto;">
                    @foreach(array_slice($unmatched, 0, 200) as $secret)
                        <li class="d-flex justify-content-between border-bottom py-1 small">
                            <span>{{ $secret['name'] }}</span>
                            <span class="text-muted">{{ $secret['profile'] ?? '-' }}@if($secret['disabled']) · disabled @endif</span>
                        </li>
                    @endforeach
                </ul>
                @if(count($unmatched) > 200)
                    <small class="text-muted">dan {{ count($unmatched) - 200 }} lainnya.</small>
                @endif
            @endif
        </x-card>
    </div>
</div>

@endsection
