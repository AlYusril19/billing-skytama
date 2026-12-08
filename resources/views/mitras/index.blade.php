@extends('layouts.app')

@section('title', 'Mitra Reseller')

@php
    $statusColors = ['active' => 'success', 'suspended' => 'warning', 'terminated' => 'secondary', 'pending' => 'info'];
    $statusLabels = ['active' => 'Aktif', 'suspended' => 'Suspend', 'terminated' => 'Putus', 'pending' => 'Pending'];
@endphp

@section('content')

<x-page-header title="Mitra Reseller"
               subtitle="Satu layanan Mitra Reseller untuk semua mitra. Invoice dihitung per mitra tiap bulan: harga pokok (penjualan mitra) + biaya admin + BHP USO, dan cashback dicairkan terpisah.">
    @can('mitras.manage')
        <x-slot:actions>
            <x-button.create :href="route('mitras.create')">Daftarkan Mitra</x-button.create>
        </x-slot:actions>
    @endcan
</x-page-header>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-4">
        <x-stat label="Mitra Aktif" :value="number_format($summary['active'])" icon="bx-store-alt" color="primary" />
    </div>
    <div class="col-sm-6 col-xl-4">
        <x-stat label="Invoice Mitra Belum Lunas" :value="'Rp '.number_format($summary['unpaid_total'], 0, ',', '.')" icon="bx-receipt"
                :color="$summary['unpaid_invoices'] > 0 ? 'warning' : 'success'" :hint="$summary['unpaid_invoices'].' invoice'" />
    </div>
    <div class="col-sm-6 col-xl-4">
        <x-stat label="Cashback Menunggu Cair" :value="'Rp '.number_format($summary['cashback_pending'], 0, ',', '.')" icon="bx-wallet" color="info"
                :href="auth()->user()?->can('revenue-shares.view') ? route('revenue-shares.index', ['status' => 'pending']) : null" />
    </div>
</div>

<x-filter :action="route('mitras.index')">
    <x-form.search label="Cari" placeholder="Nama / kode mitra, no. layanan" col="col-md-6" />
    <div class="col-md-3">
        <label for="filter-status" class="form-label">Status</label>
        <select id="filter-status" name="status" class="form-select">
            <option value="">Semua</option>
            @foreach($statusLabels as $value => $label)
                <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
</x-filter>

<x-table>
    <caption class="visually-hidden">Daftar mitra reseller</caption>
    <thead>
        <tr>
            <th scope="col">Mitra</th>
            <th scope="col">Bandwidth</th>
            <th scope="col">Tarif</th>
            <th scope="col" class="text-end">Harga / Mbps</th>
            <th scope="col">Invoice terakhir</th>
            <th scope="col" class="text-end">Belum lunas</th>
            <th scope="col">Status</th>
        </tr>
    </thead>
    <tbody>
        @forelse($mitras as $mitra)
            @php
                $rates = collect(app(\App\Services\CustomerService\DedicatedPricing::class)->normalize($mitra->price_components === null ? null : (array) $mitra->price_components))
                    ->map(fn ($c) => $c['name'].' '.($c['type'] === 'fixed' ? 'Rp '.number_format($c['value'], 0, ',', '.') : rtrim(rtrim(number_format($c['value'], 2, ',', '.'), '0'), ',').'%'));
            @endphp
            <tr>
                <td>
                    <a href="{{ route('mitras.show', $mitra) }}" class="fw-semibold">{{ $mitra->customer->name }}</a>
                    <small class="text-muted d-block">{{ $mitra->customer->customer_code }} · {{ $mitra->service_number }}</small>
                </td>
                <td class="text-nowrap">{{ $mitra->bandwidthLabel() ?? '-' }}</td>
                <td class="small">{{ $rates->implode(', ') ?: 'Tanpa komponen' }}</td>
                <td class="text-end">{{ $mitra->price_per_mbps !== null ? 'Rp '.number_format((float) $mitra->price_per_mbps, 0, ',', '.') : '-' }}</td>
                <td class="text-nowrap">{{ $mitra->last_period_end ? \Illuminate\Support\Carbon::parse($mitra->last_period_end)->translatedFormat('F Y') : 'Belum ada' }}</td>
                <td class="text-end {{ $mitra->unpaid_invoices > 0 ? 'text-danger fw-semibold' : '' }}">
                    {{ $mitra->unpaid_invoices > 0 ? 'Rp '.number_format((float) $mitra->unpaid_total, 0, ',', '.') : '-' }}
                </td>
                <td><span class="badge bg-label-{{ $statusColors[$mitra->status] ?? 'secondary' }}">{{ $statusLabels[$mitra->status] ?? $mitra->status }}</span></td>
            </tr>
        @empty
            <tr><td colspan="7"><x-empty text="Belum ada mitra reseller." /></td></tr>
        @endforelse
    </tbody>
</x-table>

<div class="mt-3">{{ $mitras->links() }}</div>

@endsection
