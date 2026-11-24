@extends('layouts.app')

@section('title', 'Layanan Pelanggan')

@section('content')

<x-page-header
    title="Customer Services"
    subtitle="Kelola seluruh services customer">

    <div class="d-flex justify-content-between align-items-center">
        <h5 class="mb-0">
            Layanan Pelanggan
        </h5>
        <x-slot:actions>
            <a href="{{ route('customers.services.create', $customer) }}"
            class="btn btn-primary">
                <i class="bx bx-plus"></i>
                Tambah Layanan
            </a>
        </x-slot:actions>
    </div>
</x-page-header>

<x-filter>

    <x-form.search />

</x-filter>

<x-table>
    <thead>
        <tr>
            <th>No</th>
            <th>No. Layanan</th>
            <th>Customer</th>
            <th>Katalog</th>
            <th>Paket</th>
            <th>Harga</th>
            <th>Status</th>
            <th width="120">Aksi</th>
        </tr>
    </thead>
    <tbody>
        @forelse($services as $service)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td>
                    {{ $service->service_number }}
                </td>
                <td>
                    {{ $service->customer->name }}
                </td>
                <td>
                    {{ $service->package->catalog->name }}
                </td>
                <td>
                    {{ $service->package->name }}
                </td>
                <td>
                    Rp {{ number_format($service->monthly_price,0,',','.') }}
                </td>
                <td>
                    @if($service->status=='active')
                        <span class="badge bg-success">
                            Active
                        </span>
                    @elseif($service->status=='pending')
                        <span class="badge bg-warning">
                            Pending
                        </span>
                    @elseif($service->status=='suspended')
                        <span class="badge bg-danger">
                            Suspended
                        </span>
                    @else
                        <span class="badge bg-secondary">
                            Terminated
                        </span>
                    @endif
                </td>
                <td>
                    <x-button.action>
                        <x-button.edit
                            :href="route('customers.services.edit', [$customer, $service])" 
                        />
                        <form
                            action="{{ route('customers.services.destroy',[$customer, $service]) }}"
                            method="POST"
                            class="d-inline"
                            onsubmit="return confirm('Yakin ingin menghapus layanan ini?')"
                        >
                            @csrf
                            @method('DELETE')
                            <x-button.delete />
                        </form>
                    </x-button.action>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="8" class="text-center">
                    Belum ada data.
                </td>
            </tr>
        @endforelse
    </tbody>
</x-table>

@endsection