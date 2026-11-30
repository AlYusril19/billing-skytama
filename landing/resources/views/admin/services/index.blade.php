@extends('layouts.app')

@section('title', 'Layanan Tambahan')

@section('content')

<x-page-header title="Layanan Tambahan" subtitle="Katalog informasi (CCTV, hosting, dedicated, dll.). Pengunjung diarahkan ke WhatsApp Admin / Sales — tanpa transaksi.">
    <x-slot:actions>
        <a href="{{ route('landing.admin.index') }}" class="btn btn-outline-secondary"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Landing Page</a>
        @can('landing.services')
            <a href="{{ route('landing.admin.services.create') }}" class="btn btn-primary"><i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah Layanan</a>
        @endcan
    </x-slot:actions>
</x-page-header>

<x-table>
    <caption class="visually-hidden">Daftar layanan tambahan</caption>
    <thead>
        <tr>
            <th scope="col" style="width: 90px;">Gambar</th>
            <th scope="col">Layanan</th>
            <th scope="col">Kategori</th>
            <th scope="col">Hubungi</th>
            <th scope="col">Urutan</th>
            <th scope="col">Status</th>
            @can('landing.services')<th scope="col" class="text-end">Aksi</th>@endcan
        </tr>
    </thead>
    <tbody>
        @forelse($services as $service)
            <tr>
                <td>
                    @if($service->image_url)
                        <img src="{{ $service->image_url }}" alt="" class="rounded" style="width: 72px; height: 48px; object-fit: cover;" loading="lazy">
                    @else
                        <span class="text-muted small">-</span>
                    @endif
                </td>
                <td>
                    <span class="fw-semibold">{{ $service->name }}</span>
                    @if($service->summary)<small class="text-muted d-block">{{ \Illuminate\Support\Str::limit($service->summary, 80) }}</small>@endif
                </td>
                <td class="small">{{ $service->category }}</td>
                <td class="small">{{ \Landing\Models\AddonService::TARGETS[$service->contact_target] ?? $service->contact_target }}</td>
                <td>{{ $service->sort_order }}</td>
                <td><span class="badge bg-label-{{ $service->is_active ? 'success' : 'secondary' }}">{{ $service->is_active ? 'Tampil' : 'Disembunyikan' }}</span></td>
                @can('landing.services')
                    <td>
                        <x-button.action class="justify-content-end" aria-label="Aksi layanan {{ $service->name }}">
                            <x-button.icon :href="route('landing.admin.services.edit', $service)" icon="bx-edit" label="Edit {{ $service->name }}" variant="warning" />
                            <form action="{{ route('landing.admin.services.destroy', $service) }}" method="POST" class="d-inline" onsubmit="return confirm('Hapus layanan ini?')">
                                @csrf @method('DELETE')
                                <x-button.icon type="submit" icon="bx-trash" label="Hapus {{ $service->name }}" variant="danger" />
                            </form>
                        </x-button.action>
                    </td>
                @endcan
            </tr>
        @empty
            <tr><td colspan="7"><x-empty text="Belum ada layanan tambahan." /></td></tr>
        @endforelse
    </tbody>
</x-table>

@endsection
