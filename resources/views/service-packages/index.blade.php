@extends('layouts.app')

@section('title', 'Paket Layanan')

@section('content')

<x-page-header title="Paket Layanan" subtitle="Paket internet beserta kecepatan dan harga yang dipakai saat membuat layanan pelanggan">
    <x-slot:actions>
        <a href="{{ route('service-catalogs.index') }}" class="btn btn-outline-secondary">
            <i class="bx bx-category me-1" aria-hidden="true"></i>Katalog Layanan
        </a>
        @can('catalog.manage')
            <a href="{{ route('service-packages.create') }}" class="btn btn-primary">
                <i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah Paket
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<x-table>
    <caption class="visually-hidden">Daftar paket layanan, terbaru di atas</caption>
    <thead>
        <tr>
            <th scope="col">Paket</th>
            <th scope="col">Katalog</th>
            <th scope="col">Kecepatan</th>
            <th scope="col" class="text-end">Harga / bulan</th>
            <th scope="col" class="text-end">Biaya Instalasi</th>
            <th scope="col">Status</th>
            @can('catalog.manage')
                <th scope="col" class="text-end">Aksi</th>
            @endcan
        </tr>
    </thead>
    <tbody>
        @forelse($packages as $package)
            <tr>
                <td>
                    <span class="fw-semibold">{{ $package->name }}</span>
                    <small class="text-muted d-block">{{ $package->package_code }}</small>
                </td>
                <td>{{ $package->catalog?->name ?? '-' }}</td>
                <td class="text-nowrap">
                    <i class="bx bx-down-arrow-alt text-success" aria-hidden="true"></i>{{ $package->download_speed }}
                    <i class="bx bx-up-arrow-alt text-primary ms-1" aria-hidden="true"></i>{{ $package->upload_speed }} Mbps
                    <span class="visually-hidden">(unduh {{ $package->download_speed }}, unggah {{ $package->upload_speed }} Mbps)</span>
                </td>
                <td class="text-end text-nowrap fw-semibold">@rupiah($package->monthly_price)</td>
                <td class="text-end text-nowrap">
                    @if((float) $package->installation_fee > 0)
                        @rupiah($package->installation_fee)
                    @else
                        <span class="text-muted">Gratis</span>
                    @endif
                </td>
                <td>
                    <span class="badge bg-label-{{ $package->is_active ? 'success' : 'secondary' }}">
                        {{ $package->is_active ? 'Aktif' : 'Nonaktif' }}
                    </span>
                </td>
                @can('catalog.manage')
                    <td>
                        <x-button.action class="justify-content-end" aria-label="Aksi untuk paket {{ $package->name }}">
                            <x-button.icon :href="route('service-packages.edit', $package)" icon="bx-edit" label="Edit paket {{ $package->name }}" variant="warning" />
                            <form action="{{ route('service-packages.destroy', $package) }}" method="POST" class="d-inline"
                                  onsubmit="return confirm('Hapus paket {{ addslashes($package->name) }}?')">
                                @csrf
                                @method('DELETE')
                                <x-button.icon type="submit" icon="bx-trash" label="Hapus paket {{ $package->name }}" variant="danger" />
                            </form>
                        </x-button.action>
                    </td>
                @endcan
            </tr>
        @empty
            <tr>
                <td colspan="7">
                    <x-empty text="Belum ada paket layanan." />
                </td>
            </tr>
        @endforelse
    </tbody>
</x-table>

<div class="mt-3">
    {{ $packages->links() }}
</div>

@endsection
