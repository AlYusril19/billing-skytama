@extends('layouts.app')

@section('title', 'Deposit Pelanggan')

@section('content')

<x-page-header title="Deposit Pelanggan" subtitle="Pembayaran yang diterima sebelum tagihan tersedia, kelebihan bayar, dan pemakaiannya.">
    <x-slot:actions>
        @can('deposits.create')
        <a href="{{ route('deposits.create') }}" class="btn btn-primary">
            <i class="bx bx-plus me-1" aria-hidden="true"></i>Catat Deposit
        </a>
        @endcan
    </x-slot:actions>
</x-page-header>

<x-filter :action="route('deposits.index')">
    <x-form.search label="Cari" placeholder="No. deposit, referensi, nama customer" col="col-md-4" />
    <div class="col-md-2">
        <label for="filter-source" class="form-label">Sumber</label>
        <select id="filter-source" name="source" class="form-select">
            <option value="">Semua</option>
            @foreach($sources as $value => $label)
                <option value="{{ $value }}" @selected(request('source') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2">
        <label for="filter-start" class="form-label">Dari</label>
        <input type="date" id="filter-start" name="start_date" value="{{ request('start_date') }}" class="form-control">
    </div>
    <div class="col-md-2">
        <label for="filter-end" class="form-label">Sampai</label>
        <input type="date" id="filter-end" name="end_date" value="{{ request('end_date') }}" class="form-control">
    </div>
    <div class="col-md-2 d-flex align-items-end">
        <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" name="available_only" value="1" id="filter-available" @checked(request('available_only'))>
            <label class="form-check-label" for="filter-available">Masih bersaldo</label>
        </div>
    </div>
</x-filter>

<x-table>
    <caption class="visually-hidden">Daftar deposit</caption>
    <thead>
        <tr>
            <th scope="col">No. Deposit</th>
            <th scope="col">Customer</th>
            <th scope="col">Sumber</th>
            <th scope="col" class="text-end">Nominal</th>
            <th scope="col" class="text-end">Terpakai</th>
            <th scope="col" class="text-end">Sisa Saldo</th>
        </tr>
    </thead>
    <tbody>
        @forelse($deposits as $deposit)
            <tr>
                <td>
                    <a href="{{ route('deposits.show', $deposit) }}" class="fw-semibold">{{ $deposit->deposit_number }}</a>
                    <small class="text-muted d-block">{{ $deposit->received_date->format('d/m/Y') }} · {{ $deposit->methodLabel() }}</small>
                </td>
                <td>
                    <a href="{{ route('customers.deposits', $deposit->customer_id) }}"><x-customer-name :customer="$deposit->customer" /></a>
                    @if($deposit->service)<small class="text-muted d-block">Khusus {{ $deposit->service->service_number }}</small>@endif
                </td>
                <td>
                    {{ $deposit->sourceLabel() }}
                    @unless($deposit->is_cash)<span class="badge bg-label-secondary ms-1">non-kas</span>@endunless
                </td>
                <td class="text-end text-nowrap">@rupiah($deposit->amount)</td>
                <td class="text-end text-nowrap">@rupiah((float) $deposit->allocated_amount + (float) $deposit->refunded_amount)</td>
                <td class="text-end text-nowrap fw-semibold">@rupiah($deposit->remainingAmount())</td>
            </tr>
        @empty
            <tr><td colspan="6"><x-empty text="Belum ada deposit." /></td></tr>
        @endforelse
    </tbody>
</x-table>

<div class="mt-3">{{ $deposits->links() }}</div>

@endsection
