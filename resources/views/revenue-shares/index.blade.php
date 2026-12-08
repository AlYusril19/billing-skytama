@extends('layouts.app')

@section('title', 'Revenue Share Mitra')

@php
    $statusColors = ['pending' => 'warning', 'paid' => 'success', 'cancelled' => 'secondary'];
@endphp

@section('content')

<x-page-header title="Revenue Share Mitra"
               subtitle="Cashback pelanggan mitra (reseller). Dibuat otomatis saat tagihan mitra lunas, terpisah dari invoice tagihan, dicairkan admin sesuai tanggal cair." />

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-4">
        <x-stat label="Jatuh Tempo Cair" :value="'Rp '.number_format($summary['due_amount'], 0, ',', '.')" icon="bx-calendar-exclamation"
                :color="$summary['due_count'] > 0 ? 'danger' : 'success'" :hint="$summary['due_count'].' dokumen, tanggal cair sudah tiba'"
                :href="route('revenue-shares.index', ['status' => 'due'])" />
    </div>
    <div class="col-sm-6 col-xl-4">
        <x-stat label="Menunggu Dicairkan" :value="'Rp '.number_format($summary['pending_amount'], 0, ',', '.')" icon="bx-time-five" color="warning"
                :hint="$summary['pending_count'].' dokumen'" :href="route('revenue-shares.index', ['status' => 'pending'])" />
    </div>
    <div class="col-sm-6 col-xl-4">
        <x-stat label="Sudah Dicairkan" :value="'Rp '.number_format($summary['paid_amount'], 0, ',', '.')" icon="bx-check-circle" color="success"
                :href="route('revenue-shares.index', ['status' => 'paid'])" />
    </div>
</div>

<x-filter :action="route('revenue-shares.index')">
    <x-form.search label="Cari" placeholder="No. dokumen, nama mitra, invoice, no. layanan" col="col-md-4" />
    <div class="col-md-2">
        <label for="filter-status" class="form-label">Status</label>
        <select id="filter-status" name="status" class="form-select">
            <option value="due" @selected($filters['status'] === 'due')>Jatuh tempo cair</option>
            @foreach(\App\Models\RevenueShare::STATUSES as $value => $label)
                <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-3">
        <label for="filter-from" class="form-label">Tanggal cair dari</label>
        <input type="date" id="filter-from" name="payout_from" class="form-control" value="{{ $filters['payout_from'] ?? '' }}">
    </div>
    <div class="col-md-3">
        <label for="filter-to" class="form-label">sampai</label>
        <input type="date" id="filter-to" name="payout_to" class="form-control" value="{{ $filters['payout_to'] ?? '' }}">
    </div>
</x-filter>

<x-table>
    <caption class="visually-hidden">Daftar revenue share mitra</caption>
    <thead>
        <tr>
            <th scope="col">Dokumen</th>
            <th scope="col">Mitra</th>
            <th scope="col">Dari tagihan</th>
            <th scope="col" class="text-end">Cashback</th>
            <th scope="col">Tanggal cair</th>
            <th scope="col">Status</th>
        </tr>
    </thead>
    <tbody>
        @forelse($shares as $share)
            <tr>
                <td><a href="{{ route('revenue-shares.show', $share) }}" class="fw-semibold">{{ $share->number }}</a></td>
                <td>{{ $share->customer_name }}<small class="text-muted d-block">{{ $share->service_number }}</small></td>
                <td class="small">{{ $share->invoice_number }}<span class="text-muted d-block">@rupiah($share->billing_total)
                    @if($share->period_start) · {{ $share->period_start->format('d/m/Y') }} – {{ $share->period_end?->format('d/m/Y') }}@endif</span></td>
                <td class="text-end fw-semibold">@rupiah($share->amount)</td>
                <td class="text-nowrap {{ $share->isDue() ? 'text-danger fw-semibold' : '' }}">{{ $share->payout_date->format('d/m/Y') }}</td>
                <td>
                    <span class="badge bg-label-{{ $statusColors[$share->status] ?? 'secondary' }}">{{ $share->statusLabel() }}</span>
                    @if($share->paid_at)<small class="text-muted d-block">{{ $share->paid_at->format('d/m/Y') }}</small>@endif
                </td>
            </tr>
        @empty
            <tr><td colspan="6"><x-empty text="Belum ada revenue share untuk filter ini." /></td></tr>
        @endforelse
    </tbody>
</x-table>

<div class="mt-3">{{ $shares->links() }}</div>

@endsection
