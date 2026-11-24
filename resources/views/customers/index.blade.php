@extends('layouts.app')

@section('title', 'Customer')

@section('content')

<x-page-header
    title="Customer"
    subtitle="Kelola seluruh data customer">

    <x-slot:actions>

        <a href="{{ route('customers.archived') }}"
           class="btn btn-outline-secondary">

            <i class="bx bx-archive"></i>

            Arsip Customer

        </a>

        <a href="{{ route('customers.create') }}"
           class="btn btn-primary">

            <i class="bx bx-plus"></i>

            Tambah Customer

        </a>

    </x-slot:actions>

</x-page-header>

<x-filter>

    <x-form.search />

</x-filter>

<x-table>

    <thead>

        <tr>

            <th width="60">No</th>
            <th>Kode</th>
            <th>Nama</th>
            <th>No. HP</th>
            <th>Status</th>
            <th width="150">Aksi</th>

        </tr>

    </thead>

    <tbody>

        @forelse ($customers as $customer)

            <tr>

                <td>
                    {{ $loop->iteration + ($customers->firstItem() ?? 1) - 1 }}
                </td>

                <td>{{ $customer->customer_code }}</td>

                <td>{{ $customer->name }}</td>

                <td>{{ $customer->phone }}</td>

                <td>

                    @switch($customer->status)

                        @case('active')
                            <span class="badge bg-label-success">Aktif</span>
                            @break

                        @case('pending')
                            <span class="badge bg-label-warning">Pending</span>
                            @break

                        @case('terminated')
                            <span class="badge bg-label-danger">Berhenti</span>
                            @break

                        @default
                            <span class="badge bg-label-secondary">
                                {{ ucfirst($customer->status) }}
                            </span>

                    @endswitch

                </td>

                <td>

                    <x-button.action>

                        <a
                            href="{{ route('customers.services.index', $customer) }}"
                            class="btn btn-info btn-sm">

                            <i class="bx bx-wifi"></i>

                        </a>

                        <x-button.edit
                            :href="route('customers.edit', $customer)" />

                        <form
                            action="{{ route('customers.destroy', $customer) }}"
                            method="POST"
                            class="d-inline">

                            @csrf
                            @method('DELETE')

                            <x-button.delete
                                onclick="return confirm('Arsipkan customer ini? Seluruh layanannya akan diputus, histori billing tetap tersimpan.')" />

                        </form>

                        <a
                            href="{{ route('customers.billing-history', $customer) }}"
                            class="btn btn-outline-primary"
                        >
                            Billing History
                        </a>

                    </x-button.action>

                </td>

            </tr>

        @empty

            <tr>

                <td colspan="6">

                    <x-empty
                        text="Belum ada data customer." />

                </td>

            </tr>

        @endforelse

    </tbody>

</x-table>

<div class="mt-3">

    {{ $customers->links() }}

</div>

@endsection