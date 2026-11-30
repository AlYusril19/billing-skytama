@extends('layouts.app')

@section('title', 'Promo Paket')

@section('content')

<x-page-header title="Promo Paket" subtitle="Promo menampilkan paket Billing di bagian Promo website. Harga tetap mengikuti Billing.">
    <x-slot:actions>
        <a href="{{ route('landing.admin.index') }}" class="btn btn-outline-secondary"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Landing Page</a>
        @can('landing.promos')
            <a href="{{ route('landing.admin.promos.create') }}" class="btn btn-primary"><i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah Promo</a>
        @endcan
    </x-slot:actions>
</x-page-header>

<x-table>
    <caption class="visually-hidden">Daftar promo</caption>
    <thead>
        <tr>
            <th scope="col">Promo</th>
            <th scope="col">Paket</th>
            <th scope="col">Periode</th>
            <th scope="col">Status</th>
            @can('landing.promos')<th scope="col" class="text-end">Aksi</th>@endcan
        </tr>
    </thead>
    <tbody>
        @forelse($promos as $promo)
            @php($label = $promo->periodLabel())
            <tr>
                <td>
                    <span class="fw-semibold">{{ $promo->title }}</span>
                    @if($promo->description)<small class="text-muted d-block">{{ \Illuminate\Support\Str::limit($promo->description, 80) }}</small>@endif
                </td>
                <td class="small">{{ $promo->packages->pluck('name')->join(', ') ?: '-' }}</td>
                <td class="small text-nowrap">{{ $promo->starts_at->format('d/m/Y') }} – {{ $promo->ends_at?->format('d/m/Y') ?? 'tanpa batas' }}</td>
                <td><span class="badge bg-label-{{ ['Berjalan' => 'success', 'Terjadwal' => 'info', 'Berakhir' => 'secondary', 'Draft' => 'secondary', 'Arsip' => 'dark'][$label] ?? 'secondary' }}">{{ $label }}</span></td>
                @can('landing.promos')
                    <td>
                        <x-button.action class="justify-content-end" aria-label="Aksi promo {{ $promo->title }}">
                            <x-button.icon :href="route('landing.admin.promos.edit', $promo)" icon="bx-edit" label="Edit promo {{ $promo->title }}" variant="warning" />
                            <form action="{{ route('landing.admin.promos.destroy', $promo) }}" method="POST" class="d-inline" onsubmit="return confirm('Hapus promo ini? Untuk menyimpan riwayat, pilih status Arsip saja.')">
                                @csrf @method('DELETE')
                                <x-button.icon type="submit" icon="bx-trash" label="Hapus promo {{ $promo->title }}" variant="danger" />
                            </form>
                        </x-button.action>
                    </td>
                @endcan
            </tr>
        @empty
            <tr><td colspan="5"><x-empty text="Belum ada promo." /></td></tr>
        @endforelse
    </tbody>
</x-table>

@endsection
