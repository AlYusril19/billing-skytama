@extends('layouts.app')

@section('title', 'Slider / Banner')

@section('content')

<x-page-header title="Slider / Banner" subtitle="Gambar besar di bagian atas halaman utama. Urutan kecil tampil lebih dulu.">
    <x-slot:actions>
        <a href="{{ route('landing.admin.index') }}" class="btn btn-outline-secondary"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Landing Page</a>
        @can('landing.banners')
            <a href="{{ route('landing.admin.banners.create') }}" class="btn btn-primary"><i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah Banner</a>
        @endcan
    </x-slot:actions>
</x-page-header>

<x-table>
    <caption class="visually-hidden">Daftar banner landing page</caption>
    <thead>
        <tr>
            <th scope="col" style="width: 140px;">Gambar</th>
            <th scope="col">Judul</th>
            <th scope="col">Tombol</th>
            <th scope="col">Periode tayang</th>
            <th scope="col">Urutan</th>
            <th scope="col">Status</th>
            @can('landing.banners')<th scope="col" class="text-end">Aksi</th>@endcan
        </tr>
    </thead>
    <tbody>
        @forelse($banners as $banner)
            @php($label = $banner->scheduleLabel())
            <tr>
                <td><img src="{{ $banner->image_url }}" alt="" class="rounded" style="width: 120px; height: 56px; object-fit: cover;" loading="lazy"></td>
                <td>
                    <span class="fw-semibold">{{ $banner->title }}</span>
                    @if($banner->subtitle)<small class="text-muted d-block">{{ \Illuminate\Support\Str::limit($banner->subtitle, 80) }}</small>@endif
                </td>
                <td class="small">{{ $banner->button_label ? $banner->button_label.' → '.$banner->button_url : '-' }}</td>
                <td class="small text-nowrap">
                    {{ $banner->starts_at?->format('d/m/Y H:i') ?? 'Sekarang' }}<br>
                    s/d {{ $banner->ends_at?->format('d/m/Y H:i') ?? 'tanpa batas' }}
                </td>
                <td>{{ $banner->sort_order }}</td>
                <td><span class="badge bg-label-{{ ['Tayang' => 'success', 'Terjadwal' => 'info', 'Selesai' => 'secondary', 'Nonaktif' => 'secondary'][$label] }}">{{ $label }}</span></td>
                @can('landing.banners')
                    <td>
                        <x-button.action class="justify-content-end" aria-label="Aksi banner {{ $banner->title }}">
                            <x-button.icon :href="route('landing.admin.banners.edit', $banner)" icon="bx-edit" label="Edit banner {{ $banner->title }}" variant="warning" />
                            <form action="{{ route('landing.admin.banners.destroy', $banner) }}" method="POST" class="d-inline" onsubmit="return confirm('Hapus banner ini? Gambar ikut dihapus.')">
                                @csrf @method('DELETE')
                                <x-button.icon type="submit" icon="bx-trash" label="Hapus banner {{ $banner->title }}" variant="danger" />
                            </form>
                        </x-button.action>
                    </td>
                @endcan
            </tr>
        @empty
            <tr><td colspan="7"><x-empty text="Belum ada banner. Halaman utama memakai judul hero dari pengaturan." /></td></tr>
        @endforelse
    </tbody>
</x-table>

@endsection
