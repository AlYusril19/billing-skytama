@extends('layouts.app')

@section('title', 'Monitoring Jaringan')

@php
    $states = \App\Services\Network\ClientMonitoringService::STATES;
    $stateColors = [
        'online' => 'success', 'down' => 'danger', 'reconnecting' => 'warning',
        'never_online' => 'secondary', 'unknown' => 'dark', 'not_monitored' => 'light',
    ];
    $c = $summary['clients'];
    $time = fn ($at) => $at?->timezone('Asia/Jakarta')->format('d/m H:i') ?? '-';
    $groupLink = fn ($key) => route('network.monitoring.index', array_filter([
        'group' => $group,
        'state' => $filters['state'],
        $group === 'router' ? 'router_id' : 'village' => $group === 'router' ? $key : ($key === '' ? '-' : $key),
    ], fn ($v) => $v !== null && $v !== ''));
@endphp

@section('content')

<x-page-header title="Monitoring Jaringan"
               subtitle="Client PPPoE yang dipetakan & layanan dedicated/mitra (ping IP): siapa yang down, per router dan per desa. Suspend/isolir tidak dihitung down.">
    <x-slot:actions>
        <x-live-indicator interval="30" />
    </x-slot:actions>
</x-page-header>

<div data-live-region="monitoring-alerts">
    @if($summary['stale'])
        <div class="alert alert-warning" role="alert">
            <i class="bx bx-time-five me-1" aria-hidden="true"></i>
            Data monitoring belum diperbarui lebih dari {{ \App\Services\Network\ClientMonitoringService::STALE_MINUTES }} menit
            (cek terakhir {{ $time($summary['last_checked_at']) }}). Pastikan scheduler berjalan, atau klik <strong>Cek sekarang</strong> di
            <a href="{{ route('network.dashboard') }}">Dashboard Jaringan</a>.
        </div>
    @endif

    @foreach($outages as $outage)
        <div class="alert alert-danger d-flex justify-content-between align-items-center gap-2" role="alert">
            <span>
                <i class="bx bx-error-circle me-1" aria-hidden="true"></i>
                @if($outage->kind === 'router')
                    Router <strong>{{ $outage->label }}</strong> tidak merespons sejak {{ $time($outage->started_at) }}.
                @else
                    Kemungkinan gangguan {{ $outage->group_type === 'router' ? 'router' : 'Desa' }} <strong>{{ $outage->label }}</strong>:
                    {{ $outage->details['down'] ?? 0 }} dari {{ $outage->details['total'] ?? 0 }} client down sejak {{ $time($outage->started_at) }}.
                @endif
            </span>
            <a class="btn btn-sm btn-outline-danger text-nowrap" href="{{ route('network.monitoring.index', $outage->group_type === 'village'
                    ? ['group' => 'village', 'village' => $outage->group_key === '' ? '-' : $outage->group_key]
                    : ['router_id' => $outage->network_router_id]) }}">Lihat client</a>
        </div>
    @endforeach
</div>

<div data-live-region="monitoring-stats">
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl">
            <x-stat label="Client Down" :value="$c['down']" icon="bx-wifi-off" color="danger" live-key="down"
                    :href="route('network.monitoring.index', ['state' => 'down', 'group' => $group])"
                    :hint="'terputus ≥ '.$summary['down_grace_minutes'].' menit'" />
        </div>
        <div class="col-sm-6 col-xl">
            <x-stat label="Baru Terputus" :value="$c['reconnecting']" icon="bx-loader-circle" color="warning" live-key="reconnecting"
                    :href="route('network.monitoring.index', ['state' => 'reconnecting', 'group' => $group])" />
        </div>
        <div class="col-sm-6 col-xl">
            <x-stat label="Client Online" :value="$c['online'].' / '.$c['monitored']" icon="bx-wifi" color="success" live-key="online"
                    :href="route('network.monitoring.index', ['state' => 'online', 'group' => $group])" hint="dari client terpantau" />
        </div>
        <div class="col-sm-6 col-xl">
            <x-stat label="Tidak Diketahui" :value="$c['unknown']" icon="bx-help-circle" color="secondary" live-key="unknown"
                    :href="route('network.monitoring.index', ['state' => 'unknown', 'group' => $group])" hint="router-nya tidak merespons" />
        </div>
        <div class="col-sm-6 col-xl">
            <x-stat label="Dedicated Down" :value="$summary['dedicated']['down'].' / '.$summary['dedicated']['monitored']" icon="bx-broadcast"
                    :color="$summary['dedicated']['down'] > 0 ? 'danger' : 'success'" live-key="dedicated"
                    :href="route('network.monitoring.index', ['type' => 'dedicated', 'state' => 'monitored', 'group' => $group])"
                    hint="prioritas tinggi · ping IP" />
        </div>
        <div class="col-sm-6 col-xl">
            <x-stat label="Router Online" :value="$summary['routers']['online'].' / '.$summary['routers']['total']" icon="bx-server"
                    :color="$summary['routers']['offline'] > 0 ? 'danger' : 'success'" live-key="routers" :href="route('network.dashboard')" />
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h2 class="h5 mb-0">Per {{ $group === 'router' ? 'Router' : 'Desa' }}</h2>
        <div class="btn-group btn-group-sm" role="group" aria-label="Kelompokkan">
            <a href="{{ route('network.monitoring.index', ['group' => 'router', 'state' => $filters['state']]) }}"
               class="btn {{ $group === 'router' ? 'btn-primary' : 'btn-outline-primary' }}" @if($group === 'router') aria-current="true" @endif>Router</a>
            <a href="{{ route('network.monitoring.index', ['group' => 'village', 'state' => $filters['state']]) }}"
               class="btn {{ $group === 'village' ? 'btn-primary' : 'btn-outline-primary' }}" @if($group === 'village') aria-current="true" @endif>Desa</a>
        </div>
    </div>
    <div class="table-responsive" data-live-region="monitoring-groups">
        <table class="table table-sm table-hover mb-0">
            <caption class="visually-hidden">Ringkasan client per {{ $group === 'router' ? 'router' : 'desa' }}</caption>
            <thead>
                <tr>
                    <th scope="col">{{ $group === 'router' ? 'Router' : 'Desa' }}</th>
                    <th scope="col" class="text-end">Terpantau</th>
                    <th scope="col" class="text-end">Online</th>
                    <th scope="col" class="text-end">Down</th>
                    <th scope="col" class="text-end">Baru terputus</th>
                    <th scope="col" class="text-end">Tidak diketahui</th>
                    <th scope="col" class="text-end">% Down</th>
                </tr>
            </thead>
            <tbody>
                @forelse($groups as $g)
                    <tr>
                        <th scope="row" class="fw-normal">
                            <a href="{{ $groupLink((string) $g['key']) }}" class="fw-semibold">{{ $g['label'] }}</a>
                            @if($group === 'router' && ($g['router_status'] ?? null) === 'offline')
                                <span class="badge bg-label-danger ms-1">Router tidak merespons</span>
                            @endif
                            @if($g['outage_since'])
                                <span class="badge bg-label-danger ms-1">Gangguan sejak {{ $time($g['outage_since']) }}</span>
                            @endif
                        </th>
                        <td class="text-end">{{ $g['total'] }}</td>
                        <td class="text-end text-success">{{ $g['online'] }}</td>
                        <td class="text-end {{ $g['down'] ? 'text-danger fw-semibold' : '' }}">{{ $g['down'] }}</td>
                        <td class="text-end">{{ $g['reconnecting'] }}</td>
                        <td class="text-end">{{ $g['unknown'] }}</td>
                        <td class="text-end">{{ $g['down_percent'] }}%</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty text="Belum ada client terpantau." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<x-filter :action="route('network.monitoring.index')">
    <input type="hidden" name="group" value="{{ $group }}">
    <x-form.search label="Cari" placeholder="Nama, kode, no. layanan, username, IP" col="col-md-3" />
    <div class="col-md-2">
        <label for="filter-type" class="form-label">Jenis</label>
        <select id="filter-type" name="type" class="form-select">
            <option value="">Semua</option>
            @foreach(\App\Services\Network\ClientMonitoringService::TYPES as $value => $label)
                <option value="{{ $value }}" @selected(($filters['type'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2">
        <label for="filter-state" class="form-label">Status</label>
        <select id="filter-state" name="state" class="form-select">
            <option value="monitored" @selected($filters['state'] === 'monitored')>Semua terpantau</option>
            @foreach($states as $value => $label)
                <option value="{{ $value }}" @selected($filters['state'] === $value)>{{ $label }}</option>
            @endforeach
            <option value="all" @selected($filters['state'] === 'all')>Semua</option>
        </select>
    </div>
    <div class="col-md-2">
        <label for="filter-router" class="form-label">Router</label>
        <select id="filter-router" name="router_id" class="form-select">
            <option value="">Semua</option>
            @foreach($routers as $router)
                <option value="{{ $router->id }}" @selected((string) ($filters['router_id'] ?? '') === (string) $router->id)>{{ $router->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-3">
        <label for="filter-village" class="form-label">Desa</label>
        <input id="filter-village" name="village" class="form-control" value="{{ $filters['village'] ?? '' }}" placeholder="Nama desa, - = tanpa desa">
    </div>
</x-filter>

<div data-live-region="monitoring-clients">
<x-table>
    <caption class="visually-hidden">Daftar client PPPoE & dedicated</caption>
    <thead>
        <tr>
            <th scope="col">Pelanggan / Layanan</th>
            <th scope="col">Desa</th>
            <th scope="col">PPPoE / Router / IP</th>
            <th scope="col">Status</th>
            <th scope="col">Terakhir online</th>
        </tr>
    </thead>
    <tbody>
        @forelse($clients as $row)
            <tr>
                <td>
                    <span class="fw-semibold">{{ $row['customer_name'] }}{{ $row['customer_alias'] ? ' ('.$row['customer_alias'].')' : '' }}</span>
                    <small class="text-muted d-block">{{ $row['service_number'] }}
                        @if($row['priority'] === 'high')<span class="badge bg-label-danger ms-1" title="Gangguan layanan ini menjadi tiket prioritas tinggi">Prioritas tinggi</span>@endif
                        @if($row['type'] === 'dedicated')<span class="badge bg-label-warning ms-1">Dedicated</span>@endif
                    </small>
                </td>
                <td class="small">{{ $row['village'] ?? '-' }}</td>
                <td class="small">
                    @if($row['type'] === 'dedicated')
                        <span class="fw-semibold">{{ $row['ip_address'] }}</span>
                        <span class="text-muted d-block">{{ $row['monitor_method'] === 'tcp' ? 'TCP :'.$row['monitor_port'] : 'Ping ICMP' }}
                            @if($row['latency_ms'] !== null) · {{ $row['latency_ms'] }} ms @endif
                            @if($row['loss_percent'] !== null) · loss {{ $row['loss_percent'] }}% @endif</span>
                    @else
                        <span class="fw-semibold">{{ $row['pppoe_username'] }}</span>
                        <span class="text-muted d-block">{{ $row['router_name'] ?? '-' }}</span>
                    @endif
                </td>
                <td>
                    <span class="badge bg-label-{{ $stateColors[$row['state']] ?? 'secondary' }}">{{ $states[$row['state']] ?? $row['state'] }}</span>
                    @if($row['down_since'])
                        <small class="text-muted d-block">sejak {{ $time($row['down_since']) }} · {{ \App\Models\NetworkMonitorEvent::humanDuration($row['down_minutes'] * 60) }}</small>
                    @elseif($row['ppp_address'])
                        <small class="text-muted d-block">{{ $row['ppp_address'] }} · {{ $row['ppp_uptime'] }}</small>
                    @endif
                </td>
                <td class="small text-nowrap">{{ $time($row['last_seen_at']) }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="5"><x-empty :text="$filters['state'] === 'down' ? 'Tidak ada client down.' : 'Client tidak ditemukan.'" /></td>
            </tr>
        @endforelse
    </tbody>
</x-table>

<div class="mt-3">
    {{ $clients->links() }}
</div>
</div>

@endsection
