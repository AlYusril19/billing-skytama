@extends('layouts.app')

@section('title', 'Arsip Customer')

@section('content')

<x-page-header
    title="Arsip Customer"
    subtitle="Customer yang diarsipkan beserta histori tagihannya">

    <x-slot:actions>

        <x-button.cancel
            :href="route('customers.index')" />

    </x-slot:actions>

</x-page-header>

<form method="GET" action="{{ route('customers.archived') }}">

    <x-filter>

        <x-form.search />

        <div class="col-md-2 d-flex align-items-end">

            <button type="submit" class="btn btn-primary">

                <i class="bx bx-search"></i>

                Cari

            </button>

        </div>

    </x-filter>

</form>

<x-table>

    <thead>

        <tr>

            <th width="60">No</th>
            <th>Kode</th>
            <th>Nama</th>
            <th>No. HP</th>
            <th>Diarsipkan</th>
            <th>Tagihan Belum Lunas</th>
            <th width="220">Aksi</th>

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

                <td>{{ $customer->deleted_at?->format('d/m/Y H:i') }}</td>

                <td>

                    @if ($customer->unpaid_billings_count > 0)
                        <span class="badge bg-label-danger">
                            {{ $customer->unpaid_billings_count }} tagihan
                        </span>
                    @else
                        <span class="badge bg-label-success">Tidak ada</span>
                    @endif

                </td>

                <td>

                    <x-button.action>

                        <a
                            href="{{ route('customers.billing-history', $customer) }}"
                            class="btn btn-outline-primary btn-sm">

                            Billing History

                        </a>

                        <a
                            href="{{ route('customers.outstanding', $customer) }}"
                            class="btn btn-outline-danger btn-sm">

                            Outstanding

                        </a>

                        <form
                            action="{{ route('customers.restore', $customer) }}"
                            method="POST"
                            class="d-inline">

                            @csrf
                            @method('PATCH')

                            <button
                                type="submit"
                                class="btn btn-success btn-sm"
                                onclick="return confirm('Pulihkan customer ini dari arsip? Layanan tetap berstatus terminated sampai diaktifkan kembali.')">

                                <i class="bx bx-undo"></i>

                                Pulihkan

                            </button>

                        </form>

                    </x-button.action>

                </td>

            </tr>

        @empty

            <tr>

                <td colspan="7">

                    <x-empty
                        text="Belum ada customer yang diarsipkan." />

                </td>

            </tr>

        @endforelse

    </tbody>

</x-table>

<div class="mt-3">

    {{ $customers->links() }}

</div>

@endsection
