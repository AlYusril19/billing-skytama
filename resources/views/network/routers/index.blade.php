@extends('layouts.app')

@section('title', 'Router MikroTik')

@section('content')

<x-page-header title="Router MikroTik" subtitle="Router PPPoE yang diakses Billing lewat API (disarankan API-SSL melalui VPN / jaringan manajemen).">
    <x-slot:actions>
        @can('network.routers.manage')
        <a href="{{ route('network.routers.create') }}" class="btn btn-primary">
            <i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah Router
        </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<x-table>
    <caption class="visually-hidden">Daftar router MikroTik</caption>
    <thead>
        <tr>
            <th scope="col">Router</th>
            <th scope="col">Alamat API</th>
            <th scope="col">Profile Isolir</th>
            <th scope="col">Status</th>
            <th scope="col" class="text-end">Layanan</th>
            <th scope="col">Sync Terakhir</th>
            <th scope="col" class="text-end">Aksi</th>
        </tr>
    </thead>
    <tbody>
        @forelse($routers as $router)
            <tr>
                <td>
                    <a href="{{ route('network.routers.show', $router) }}" class="fw-semibold">{{ $router->name }}</a>
                    <small class="text-muted d-block">{{ $router->location ?: ($router->identity ?: '') }}</small>
                </td>
                <td class="small">
                    {{ $router->host }}:{{ $router->port }}
                    <span class="d-block">
                        @if($router->use_ssl)
                            <span class="badge bg-label-success">API-SSL</span>
                        @else
                            <span class="badge bg-label-warning">API tanpa TLS</span>
                        @endif
                    </span>
                </td>
                <td>{{ $router->isolation_profile ?: 'disable secret' }}</td>
                <td>
                    @if($router->is_active)
                        <x-status-badge type="router" :status="$router->last_status" />
                    @else
                        <span class="badge bg-label-secondary">Nonaktif</span>
                    @endif
                </td>
                <td class="text-end">{{ $router->connections_count }}</td>
                <td class="small text-nowrap">{{ $router->last_synced_at?->format('d/m/Y H:i') ?? '-' }}</td>
                <td class="text-end text-nowrap">
                    <a href="{{ route('network.routers.show', $router) }}" class="btn btn-sm btn-outline-secondary">Detail<span class="visually-hidden"> {{ $router->name }}</span></a>
                    @can('network.routers.manage')
                        <x-button.icon :href="route('network.routers.edit', $router)" icon="bx-edit" label="Ubah router {{ $router->name }}" variant="warning" />
                    @endcan
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="7"><x-empty text="Belum ada router." /></td>
            </tr>
        @endforelse
    </tbody>
</x-table>

@endsection
