@extends('layouts.app')

@section('title', 'Katalog Layanan')

@section('content')

<x-page-header
    title="Katalog Layanan"
    subtitle="Kelola master katalog layanan">

    <x-slot:actions>

        @can('catalog.manage')
        <a href="{{ route('service-catalogs.create') }}"
           class="btn btn-primary">

            <i class="bx bx-plus"></i>

            Tambah Katalog

        </a>
        @endcan

    </x-slot:actions>

</x-page-header>

<x-card>

    @if ($catalogs->isEmpty())

        <x-empty
            title="Belum ada katalog"
            subtitle="Silakan tambahkan katalog layanan pertama." />

    @else

        <x-table>

            <x-slot:head>

                <tr>
                    <th>Kode</th>
                    <th>Nama</th>
                    <th>Status</th>
                    <th>Dibuat</th>
                    <th width="120">Aksi</th>
                </tr>

            </x-slot:head>

            @foreach ($catalogs as $catalog)

                <tr>

                    <td>{{ $catalog->code }}</td>

                    <td>{{ $catalog->name }}</td>

                    <td>

                        @if($catalog->is_active)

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

                        {{ $catalog->created_at->format('d M Y') }}

                    </td>

                    <td>

                        @can('catalog.manage')
                        <x-button.action>

                            <x-button.edit
                                :href="route('service-catalogs.edit', $catalog)" />

                            <form
                                action="{{ route('service-catalogs.destroy', $catalog) }}"
                                method="POST"
                                class="d-inline">

                                @csrf
                                @method('DELETE')

                                <x-button.delete
                                    onclick="return confirm('Hapus katalog ini?')" />

                            </form>

                        </x-button.action>
                        @endcan

                    </td>

                </tr>

            @endforeach

        </x-table>

        <div class="mt-3">

            {{ $catalogs->links() }}

        </div>

    @endif

</x-card>

@endsection