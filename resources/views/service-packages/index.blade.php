@extends('layouts.app')

@section('title', 'Paket Layanan')

@section('content')

<x-page-header
    title="Paket Layanan"
    subtitle="Kelola master paket layanan">

    <x-slot:actions>
        
        @can('catalog.manage')
        <a href="{{ route('service-packages.create') }}"
           class="btn btn-primary">

            <i class="bx bx-plus"></i>

            Tambah Paket

        </a>
        @endcan

    </x-slot:actions>

</x-page-header>

<x-card>

    @if ($packages->isEmpty())

        <x-empty
            title="Belum ada paket"
            subtitle="Silakan tambahkan paket layanan pertama." />

    @else

        <x-table>

            <x-slot:head>

                <tr>

                    <th>Katalog</th>
                    <th>Kode</th>
                    <th>Nama Paket</th>
                    <th>Kecepatan</th>
                    <th>Harga</th>
                    <th>Status</th>
                    <th width="120">Aksi</th>

                </tr>

            </x-slot:head>
            {{-- {{ dd($packages->toArray()) }} --}}

            @foreach($packages as $package)

                <tr>

                    <td>

                        {{ $package->catalog->name }}

                    </td>

                    <td>

                        {{ $package->package_code }}

                    </td>

                    <td>

                        {{ $package->name }}

                    </td>

                    <td>

                        {{ $package->download_speed }}/{{ $package->upload_speed }} Mbps

                    </td>

                    <td>

                        Rp {{ number_format($package->monthly_price, 0, ',', '.') }}

                    </td>

                    <td>

                        @if($package->is_active)

                            <span class="badge bg-label-success">

                                Aktif

                            </span>

                        @else

                            <span class="badge bg-label-danger">

                                Nonaktif

                            </span>

                        @endif

                    </td>

                    <td>

                        @can('catalog.manage')
                        <x-button.action>

                            <x-button.edit
                                :href="route('service-packages.edit', $package)" />

                            <form
                                action="{{ route('service-packages.destroy', $package) }}"
                                method="POST"
                                class="d-inline"
                                onsubmit="return confirm('Yakin ingin menghapus paket layanan ini?')"
                            >
                                @csrf
                                @method('DELETE')

                                <x-button.delete />

                            </form>

                        </x-button.action>
                        @endcan

                    </td>

                </tr>

            @endforeach

        </x-table>

        <div class="mt-3">

            {{ $packages->links() }}

        </div>

    @endif

</x-card>

@endsection