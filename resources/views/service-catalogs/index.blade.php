@extends('layouts.app')

@section('title', 'Katalog Layanan')

@section('content')

<x-page-header title="Katalog Layanan" subtitle="Kelompok layanan (mis. Broadband Rumah, Dedicated) yang menjadi induk paket">
    <x-slot:actions>
        <a href="{{ route('service-packages.index') }}" class="btn btn-outline-secondary">
            <i class="bx bx-package me-1" aria-hidden="true"></i>Paket Layanan
        </a>
        @can('catalog.manage')
            <a href="{{ route('service-catalogs.create') }}" class="btn btn-primary">
                <i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah Katalog
            </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<x-table>
    <caption class="visually-hidden">Daftar katalog layanan, terbaru di atas</caption>
    <thead>
        <tr>
            <th scope="col">Katalog</th>
            <th scope="col">Deskripsi</th>
            <th scope="col">Status</th>
            <th scope="col">Dibuat</th>
            @can('catalog.manage')
                <th scope="col" class="text-end">Aksi</th>
            @endcan
        </tr>
    </thead>
    <tbody>
        @forelse($catalogs as $catalog)
            <tr>
                <td>
                    <span class="fw-semibold">{{ $catalog->name }}</span>
                    <small class="text-muted d-block">{{ $catalog->code }}
                        @if($catalog->isDedicated())<span class="badge bg-label-warning ms-1">Dedicated</span>@endif
                    </small>
                </td>
                <td class="small text-muted" style="max-width: 320px;">
                    {{ $catalog->description ? \Illuminate\Support\Str::limit($catalog->description, 90) : '-' }}
                </td>
                <td>
                    <span class="badge bg-label-{{ $catalog->is_active ? 'success' : 'secondary' }}">
                        {{ $catalog->is_active ? 'Aktif' : 'Nonaktif' }}
                    </span>
                </td>
                <td class="text-nowrap small">{{ $catalog->created_at?->format('d/m/Y') }}</td>
                @can('catalog.manage')
                    <td>
                        <x-button.action class="justify-content-end" aria-label="Aksi untuk katalog {{ $catalog->name }}">
                            <x-button.icon :href="route('service-catalogs.edit', $catalog)" icon="bx-edit" label="Edit katalog {{ $catalog->name }}" variant="warning" />
                            <form action="{{ route('service-catalogs.destroy', $catalog) }}" method="POST" class="d-inline"
                                  onsubmit="return confirm('Hapus katalog {{ addslashes($catalog->name) }}?')">
                                @csrf
                                @method('DELETE')
                                <x-button.icon type="submit" icon="bx-trash" label="Hapus katalog {{ $catalog->name }}" variant="danger" />
                            </form>
                        </x-button.action>
                    </td>
                @endcan
            </tr>
        @empty
            <tr>
                <td colspan="5">
                    <x-empty text="Belum ada katalog layanan." />
                </td>
            </tr>
        @endforelse
    </tbody>
</x-table>

<div class="mt-3">
    {{ $catalogs->links() }}
</div>

@endsection
