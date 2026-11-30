@extends('layouts.app')

@section('title', 'Layanan Pelanggan')

@section('content')

<x-page-header title="Layanan Pelanggan" subtitle="Semua layanan internet milik pelanggan">
    <x-slot:actions>
        @can('services.create')
        <a href="{{ route('services.create') }}" class="btn btn-primary">
            <i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah Layanan
        </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<x-filter :action="route('services.index')">
    <x-form.search label="Cari" placeholder="No. layanan, kode, atau nama pelanggan" col="col-md-4" />

    <div class="col-md-3">
        <label for="filter-status" class="form-label">Status</label>
        <select id="filter-status" name="status" class="form-select">
            <option value="">Semua status</option>
            @foreach(['pending' => 'Pending', 'active' => 'Aktif', 'suspended' => 'Suspend', 'terminated' => 'Diputus'] as $value => $label)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>

    <div class="col-md-3">
        <label for="filter-package" class="form-label">Paket</label>
        <select id="filter-package" name="service_package_id" class="form-select">
            <option value="">Semua paket</option>
            @foreach($packages as $package)
                <option value="{{ $package->id }}" @selected((string) request('service_package_id') === (string) $package->id)>{{ $package->name }}</option>
            @endforeach
        </select>
    </div>
</x-filter>

<x-table>
    <caption class="visually-hidden">Daftar layanan pelanggan</caption>
    <thead>
        <tr>
            <th scope="col">No. Layanan</th>
            <th scope="col">Pelanggan</th>
            <th scope="col">Paket</th>
            <th scope="col" class="text-end">Harga / bulan</th>
            <th scope="col">Status</th>
            <th scope="col" class="text-end">Aksi</th>
        </tr>
    </thead>
    <tbody>
        @forelse($services as $service)
            <tr>
                <td class="fw-semibold">{{ $service->service_number }}</td>
                <td>
                    <a href="{{ route('customers.show', $service->customer) }}">{{ $service->customer->name }}</a>
                    <small class="text-muted d-block">{{ $service->customer->customer_code }}</small>
                </td>
                <td>
                    {{ $service->package?->name ?? '-' }}
                    <small class="text-muted d-block">{{ $service->package?->catalog?->name }}</small>
                </td>
                <td class="text-end">Rp {{ number_format((float) $service->monthly_price, 0, ',', '.') }}</td>
                <td><x-status-badge type="service" :status="$service->status" /></td>
                <td>
                    <x-button.action class="justify-content-end" aria-label="Aksi untuk layanan {{ $service->service_number }}">
                        <x-button.icon :href="route('customers.show', $service->customer)" icon="bx-user" label="Lihat pelanggan" variant="primary" />
                        @can('services.update')
                        @can('services.change-package')
                        @if($service->status === 'active')
                        <x-button.icon :href="route('customers.services.change-package', [$service->customer, $service])" icon="bx-transfer-alt" label="Ubah paket" variant="primary" />
                        @endif
                        @endcan
                        <x-button.icon :href="route('customers.services.edit', [$service->customer, $service])" icon="bx-edit" label="Edit layanan" variant="warning" />
                        @endcan
                    </x-button.action>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6">
                    <x-empty text="{{ request()->hasAny(['search', 'status', 'service_package_id']) ? 'Tidak ada layanan yang cocok dengan filter.' : 'Belum ada layanan.' }}" />
                </td>
            </tr>
        @endforelse
    </tbody>
</x-table>

<div class="mt-3">
    {{ $services->links() }}
</div>

@endsection
