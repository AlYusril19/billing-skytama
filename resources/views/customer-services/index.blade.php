@extends('layouts.app')

@section('title', 'Layanan '.$customer->name)

@section('content')

<x-page-header title="Layanan Customer" subtitle="{{ $customer->customer_code }} — {{ $customer->name }}">
    <x-slot:actions>
        <x-button.back-to-customers />
        @if($services->total() === 0)
        @can('services.create')
        <a href="{{ route('customers.services.create', $customer) }}" class="btn btn-primary">
            <i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah Layanan
        </a>
        @endcan
        @endif
    </x-slot:actions>
</x-page-header>

<x-table>
    <caption class="visually-hidden">Daftar layanan {{ $customer->name }}</caption>
    <thead>
        <tr>
            <th scope="col">No. Layanan</th>
            <th scope="col">Paket</th>
            <th scope="col" class="text-end">Harga / bulan</th>
            <th scope="col">Mulai Ditagih</th>
            <th scope="col">Status</th>
            <th scope="col" class="text-end">Aksi</th>
        </tr>
    </thead>
    <tbody>
        @forelse($services as $service)
            <tr>
                <td class="fw-semibold">{{ $service->service_number }}</td>
                <td>
                    {{ $service->package?->name ?? '-' }}
                    <small class="text-muted d-block">{{ $service->package?->catalog?->name }}</small>
                </td>
                <td class="text-end">Rp {{ number_format((float) $service->monthly_price, 0, ',', '.') }}</td>
                <td>
                    {{ $service->billing_start_date?->format('d/m/Y') ?? '-' }}
                    @if($service->billing_day)
                        <small class="text-muted d-block">tagih tgl {{ $service->billing_day }}</small>
                    @endif
                </td>
                <td>
                    <x-status-badge type="service" :status="$service->status" />
                    @if($service->suspension_tolerance_until?->isFuture())
                        <small class="text-muted d-block">toleransi s/d {{ $service->suspension_tolerance_until->format('d/m/Y') }}</small>
                    @endif
                    @include('customer-services._status-history', ['service' => $service, 'entries' => $statusHistory[$service->id] ?? []])
                </td>
                <td>
                    <x-button.action class="justify-content-end" aria-label="Aksi untuk layanan {{ $service->service_number }}">
                        <x-button.icon :href="route('customers.show', $customer)" icon="bx-user" label="Detail customer" variant="info" />
                        @can('services.update')
                        @can('services.change-package')
                        @if($service->status === 'active')
                        <x-button.icon :href="route('customers.services.change-package', [$customer, $service])" icon="bx-transfer-alt" label="Ubah paket" variant="primary" />
                        @endif
                        @endcan
                        <x-button.icon :href="route('customers.services.edit', [$customer, $service])" icon="bx-edit" label="Edit" variant="warning" />
                        @endcan
                        @can('services.delete')
                        <form action="{{ route('customers.services.destroy', [$customer, $service]) }}" method="POST" class="d-inline"
                              onsubmit="return confirm('Hapus layanan {{ $service->service_number }}? Gunakan status &quot;Diputus&quot; bila hanya ingin menghentikan layanan.')">
                            @csrf
                            @method('DELETE')
                            <x-button.icon type="submit" icon="bx-trash" label="Hapus" variant="danger" />
                        </form>
                        @endcan
                    </x-button.action>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6">
                    <x-empty text="Customer ini belum punya layanan." />
                    <div class="text-center">
                        <a href="{{ route('customers.show', $customer) }}" class="small">Lihat detail customer</a>
                    </div>
                </td>
            </tr>
        @endforelse
    </tbody>
</x-table>

<div class="mt-3">
    {{ $services->links() }}
</div>

@endsection
