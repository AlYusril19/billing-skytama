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
        @can('customers.create')
        <a href="{{ route('customers.create') }}" class="btn btn-primary">
            <i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah Customer
        </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<x-filter :action="route('customers.index')">
    <x-form.search label="Cari customer" placeholder="Kode, nama, atau no. HP" />

    <div class="col-md-3">
        <label for="filter-status" class="form-label">Status</label>
        <select id="filter-status" name="status" class="form-select">
            <option value="">Semua status</option>
            @foreach($statuses as $value => $label)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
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
            @php($activeServices = $customer->services->where('status', 'active')->count())
            <tr>
                <td>
                    <a href="{{ route('customers.show', $customer) }}" class="fw-semibold d-block">
                        {{ $customer->name }}
                    </a>
                    <small class="text-muted">{{ $customer->customer_code }}@if($customer->village) · {{ $customer->village }}@endif</small>
                </td>
                <td>
                    <a href="tel:{{ $customer->phone }}" class="text-body">{{ $customer->phone }}</a>
                </td>
                <td>
                    @if($customer->services->isEmpty())
                        <span class="text-muted small">Belum ada</span>
                    @else
                        <span class="small">{{ $activeServices }} aktif dari {{ $customer->services->count() }}</span>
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
                        @can('services.create')
                        <x-button.icon :href="route('customers.services.create', $customer)" icon="bx-plus-circle" label="Tambah layanan" variant="success" />
                        @endcan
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
