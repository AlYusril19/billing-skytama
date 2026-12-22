@extends('layouts.app')

@section('title', 'Customer')

@section('content')

<x-page-header title="Customer" subtitle="Kelola data customer, layanan, dan tagihannya">
    <x-slot:actions>
        @can('customers.archive')
        <a href="{{ route('customers.archived') }}" class="btn btn-outline-secondary">
            <i class="bx bx-archive me-1" aria-hidden="true"></i>Arsip
        </a>
        @endcan
        @can('customers.update')
        <a href="{{ route('customers.alias') }}" class="btn btn-outline-secondary">
            <i class="bx bx-rename me-1" aria-hidden="true"></i>Isi Nama Alias
        </a>
        @endcan
        @can('customers.create')
        <a href="{{ route('customers.import') }}" class="btn btn-outline-primary">
            <i class="bx bx-import me-1" aria-hidden="true"></i>Import Excel
        </a>
        <a href="{{ route('customers.create') }}" class="btn btn-primary">
            <i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah Customer
        </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<x-filter :action="route('customers.index')">
    <x-form.search col="col-12 col-xl-3" label="Cari customer" placeholder="Kode, nama, atau no. HP" />

    <div class="col-md-4 col-xl-2">
        <label for="filter-status" class="form-label">Status</label>
        <select id="filter-status" name="status" class="form-select">
            <option value="">Semua status</option>
            @foreach($statuses as $value => $label)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>

    <div class="col-md-4 col-xl-3">
        <label for="filter-package" class="form-label">Layanan</label>
        <select id="filter-package" name="package" class="form-select">
            <option value="">Semua layanan</option>
            <option value="none" @selected(request('package') === 'none')>Belum ada layanan</option>
            @foreach($catalogs as $catalog)
                <optgroup label="{{ $catalog->name }}">
                    @if($catalog->packages->count() > 1)
                        <option value="catalog-{{ $catalog->id }}" @selected(request('package') === 'catalog-'.$catalog->id)>Semua {{ $catalog->name }}</option>
                    @endif
                    @foreach($catalog->packages as $package)
                        <option value="{{ $package->id }}" @selected(request('package') === (string) $package->id)>{{ $package->name }}@unless($package->is_active) (nonaktif)@endunless</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>
    </div>

    <div class="col-md-4 col-xl-2">
        <label for="filter-village" class="form-label">Desa</label>
        <select id="filter-village" name="village" class="form-select">
            <option value="">Semua desa</option>
            @foreach($villages as $key => $name)
                <option value="{{ $key }}" @selected(request('village') === (string) $key)>{{ $name }}</option>
            @endforeach
        </select>
    </div>
</x-filter>

<x-table>
    <caption class="visually-hidden">Daftar customer</caption>
    <thead>
        <tr>
            <th scope="col">Customer</th>
            <th scope="col">No. HP</th>
            <th scope="col">Layanan</th>
            <th scope="col">Tagihan</th>
            <th scope="col">Status</th>
            <th scope="col" class="text-end">Aksi</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($customers as $customer)
            @php($service = $customer->services->first())
            <tr>
                <td>
                    <a href="{{ route('customers.show', $customer) }}" class="fw-semibold d-block">
                        <x-customer-name :customer="$customer" />
                    </a>
                    <small class="text-muted">{{ $customer->customer_code }}@if($customer->village) · {{ $customer->village }}@endif</small>
                </td>
                <td>
                    <a href="tel:{{ $customer->phone }}" class="text-body">{{ $customer->phone }}</a>
                </td>
                <td>
                    {{-- 1 customer = 1 layanan: tampilkan paket yang dipakai. --}}
                    @if($service)
                        <span class="d-block">{{ $service->package?->name ?? '-' }}</span>
                        @if($service->status !== 'active')
                            <x-status-badge type="service" :status="$service->status" />
                        @endif
                    @else
                        <span class="text-muted small">Belum ada</span>
                    @endif
                </td>
                <td>
                    @if($customer->unpaid_billings_count > 0)
                        <a href="{{ route('customers.outstanding', $customer) }}" class="badge bg-label-warning">
                            {{ $customer->unpaid_billings_count }} belum lunas
                        </a>
                    @else
                        <span class="text-muted small">Lunas</span>
                    @endif
                </td>
                <td><x-status-badge type="customer" :status="$customer->status" /></td>
                <td>
                    <x-button.action class="justify-content-end" aria-label="Aksi untuk {{ $customer->name }}">
                        <x-button.icon :href="route('customers.show', $customer)" icon="bx-show" label="Detail" variant="primary" />
                        @if(! $service)
                        @can('services.create')
                        <x-button.icon :href="route('customers.services.create', $customer)" icon="bx-plus-circle" label="Tambah layanan" variant="success" />
                        @endcan
                        @endif
                        @can('services.view')
                        <x-button.icon :href="route('customers.services.index', $customer)" icon="bx-wifi" label="Daftar layanan" variant="info" />
                        @endcan
                        <x-button.icon :href="route('customers.billing-history', $customer)" icon="bx-receipt" label="Riwayat tagihan" variant="secondary" />
                        @can('customers.update')
                        <x-button.icon :href="route('customers.edit', $customer)" icon="bx-edit" label="Edit" variant="warning" />
                        @endcan
                        @can('customers.archive')
                        <form action="{{ route('customers.destroy', $customer) }}" method="POST" class="d-inline"
                              onsubmit="return confirm('Arsipkan {{ addslashes($customer->name) }}?\n\nSemua layanannya akan diputus. Histori tagihan tetap tersimpan dan customer bisa dipulihkan dari menu Arsip.')">
                            @csrf
                            @method('DELETE')
                            <x-button.icon type="submit" icon="bx-archive" label="Arsipkan" variant="danger" />
                        </form>
                        @endcan
                    </x-button.action>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6">
                    @if(request()->filled('search') || request()->filled('status'))
                        <x-empty text="Tidak ada customer yang cocok dengan filter." />
                    @else
                        <x-empty text="Belum ada data customer." />
                    @endif
                </td>
            </tr>
        @endforelse
    </tbody>
</x-table>

<div class="mt-3">
    {{ $customers->links() }}
</div>

@endsection
