@extends('layouts.app')

@section('title', 'Pemetaan PPPoE')

@section('content')

@php($back = \App\Services\Network\NetworkQueryService::mappingReturnQuery(request()->query()))

<x-page-header title="Pemetaan PPPoE"
               subtitle="Hubungkan setiap layanan ke router & PPPoE secret-nya. Status Billing dan status jaringan ditampilkan terpisah.">
    @can('network.mapping')
        <x-slot:actions>
            <a href="{{ route('network.mappings.suggestions') }}" class="btn btn-sm btn-primary">
                <i class="bx bx-git-compare me-1" aria-hidden="true"></i>Saran pasangan otomatis
            </a>
        </x-slot:actions>
    @endcan
</x-page-header>

<x-filter :action="route('network.mappings.index')">
    <x-form.search label="Cari" placeholder="Nama, kode, no. layanan, username" col="col-md-4" />
    <div class="col-md-2">
        <label for="filter-state" class="form-label">Jaringan</label>
        <select id="filter-state" name="state" class="form-select">
            <option value="">Semua</option>
            @foreach(\App\Services\Network\NetworkQueryService::MAPPING_STATES as $value => $label)
                <option value="{{ $value }}" @selected(request('state') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2">
        <label for="filter-router" class="form-label">Router</label>
        <select id="filter-router" name="router_id" class="form-select">
            <option value="">Semua</option>
            @foreach($routers as $router)
                <option value="{{ $router->id }}" @selected((string) request('router_id') === (string) $router->id)>{{ $router->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2">
        <label for="filter-status" class="form-label">Status Billing</label>
        <select id="filter-status" name="status" class="form-select">
            <option value="">Aktif / suspend / pending</option>
            @foreach(['pending' => 'Pending', 'active' => 'Aktif', 'suspended' => 'Suspend', 'terminated' => 'Diputus'] as $value => $label)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
</x-filter>

<x-table>
    <caption class="visually-hidden">Layanan dan pemetaan PPPoE</caption>
    <thead>
        <tr>
            <th scope="col">Pelanggan / Layanan</th>
            <th scope="col">Status Billing</th>
            <th scope="col">PPPoE / Router</th>
            <th scope="col">Status Jaringan</th>
            <th scope="col">Sync</th>
            <th scope="col" class="text-end">Aksi</th>
        </tr>
    </thead>
    <tbody>
        @forelse($services as $service)
            @php($connection = $service->connection)
            <tr>
                <td>
                    <a href="{{ route('customers.show', $service->customer) }}" class="fw-semibold">{{ $service->customer->name }}</a>
                    <small class="text-muted d-block">{{ $service->service_number }} · {{ $service->package?->name ?? '-' }}</small>
                </td>
                <td><x-status-badge type="service" :status="$service->status" /></td>
                <td class="small">
                    @if($service->isDedicated())
                        <span class="badge bg-label-warning">{{ $service->isMitra() ? 'Mitra' : 'Dedicated' }} · tanpa PPPoE</span>
                        <span class="text-muted d-block">{{ $connection?->hasIpMonitor() ? 'IP '.$connection->ip_address : 'IP belum diatur' }}</span>
                    @elseif($connection?->isMapped())
                        <span class="fw-semibold">{{ $connection->pppoe_username }}</span>
                        <span class="text-muted d-block">{{ $connection->router?->name ?? '-' }} · {{ $connection->secret_profile ?? '-' }}</span>
                    @else
                        <span class="text-muted">-</span>
                    @endif
                </td>
                <td>
                    @if($service->isDedicated())
                        @php($ipState = $connection ? $connection->ipMonitorState() : 'not_monitored')
                        <span class="badge bg-label-{{ ['online' => 'success', 'down' => 'danger', 'reconnecting' => 'warning'][$ipState] ?? 'secondary' }}">
                            {{ \App\Services\Network\ClientMonitoringService::STATES[$ipState] ?? $ipState }}</span>
                    @else
                    <x-status-badge type="network" :status="$connection ? $connection->networkState() : 'unmapped'" />
                    @if($connection?->ppp_online && $connection->ppp_address)
                        <small class="text-muted d-block">{{ $connection->ppp_address }} · {{ \App\Support\RouterOsUptime::days($connection->ppp_uptime) }}</small>
                    @endif
                    @if($connection?->onlineStatusStale())
                        <small class="text-warning d-block" title="Health check router belum berjalan lagi; pastikan scheduler aktif atau klik Cek sekarang di dashboard jaringan.">
                            Dicek {{ $connection->router?->last_checked_at?->format('d/m H:i') ?? 'belum pernah' }}
                        </small>
                    @endif
                    @endif
                </td>
                <td class="small text-nowrap">{{ $connection?->last_synced_at?->format('d/m H:i') ?? '-' }}</td>
                <td class="text-end text-nowrap">
                    @can('network.mapping')
                        @if($service->isDedicated())
                        <a href="{{ route('network.dedicated.edit', ['service' => $service] + $back) }}" class="btn btn-sm btn-outline-primary">
                            Atur IP<span class="visually-hidden"> {{ $service->service_number }}</span>
                        </a>
                        @else
                        <a href="{{ route('network.mappings.edit', ['service' => $service] + $back) }}" class="btn btn-sm btn-outline-primary">
                            {{ $connection?->isMapped() ? 'Ubah' : 'Petakan' }}<span class="visually-hidden"> {{ $service->service_number }}</span>
                        </a>
                        @endif
                    @endcan
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6"><x-empty text="Layanan tidak ditemukan." /></td>
            </tr>
        @endforelse
    </tbody>
</x-table>

<div class="mt-3">
    {{ $services->links() }}
</div>

@endsection
