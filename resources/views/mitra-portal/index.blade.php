@extends('layouts.app')

@section('title', 'Halaman Mitra')

@php
    $statusLabels = ['active' => 'Aktif', 'suspended' => 'Suspend', 'terminated' => 'Putus', 'pending' => 'Pending'];
    $invoiceColors = ['paid' => 'success', 'unpaid' => 'warning', 'cancelled' => 'secondary'];
    $invoiceLabels = ['paid' => 'Lunas', 'unpaid' => 'Belum lunas', 'cancelled' => 'Dibatalkan'];
    $shareColors = ['pending' => 'warning', 'paid' => 'success', 'cancelled' => 'secondary'];
    $percent = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',').'%';
    $state = $service->connection?->ipMonitorState() ?? 'not_monitored';
    $states = \App\Services\Network\ClientMonitoringService::STATES;
    $unpaid = $invoices->getCollection()->where('status', 'unpaid');
@endphp

@section('content')

<x-page-header :title="$service->customer->name"
               :subtitle="'Mitra SKYTAMA · '.$service->customer->customer_code.' · '.($statusLabels[$service->status] ?? $service->status)" />

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Bandwidth" :value="$service->bandwidthLabel() ?? '-'" icon="bx-transfer" color="primary" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Status Koneksi" :value="$states[$state] ?? $state" icon="bx-pulse"
                :color="$state === 'online' ? 'success' : ($state === 'down' ? 'danger' : 'secondary')"
                :hint="$service->connection?->ip_address" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Tagihan Belum Lunas" :value="'Rp '.number_format((float) $unpaid->sum('total_amount'), 0, ',', '.')" icon="bx-receipt"
                :color="$unpaid->isNotEmpty() ? 'warning' : 'success'" :hint="$unpaid->count().' invoice'" />
    </div>
    <div class="col-sm-6 col-xl-3">
        <x-stat label="Cashback Menunggu Cair" :value="'Rp '.number_format((float) $shares->where('status', 'pending')->sum('amount'), 0, ',', '.')"
                icon="bx-wallet" color="info" />
    </div>
</div>

<x-card title="Rincian tarif" subtitle="Tiap bulan dua invoice: tagihan internet (bandwidth prorata per hari + komponen di bawah, dihitung dari pokok tagihan) dan tagihan pokok." class="mb-4">
    <table class="table table-sm mb-0">
        <thead><tr><th scope="col">Komponen</th><th scope="col">Tarif</th><th scope="col">Dasar</th></tr></thead>
        <tbody>
            @forelse($components as $c)
                <tr>
                    <td>{{ $c['name'] }}</td>
                    <td>{{ $c['type'] === 'fixed' ? 'Rp '.number_format($c['value'], 0, ',', '.') : $percent($c['value']) }}</td>
                    <td class="small text-muted">{{ \App\Services\CustomerService\DedicatedPricing::basisLabel($c, $components) }}</td>
                </tr>
            @empty
                <tr><td colspan="3" class="text-muted">Tanpa biaya admin / BHP USO.</td></tr>
            @endforelse
        </tbody>
    </table>
    <p class="mb-0 mt-3 small">Harga internet Rp {{ number_format((float) $service->price_per_mbps, 0, ',', '.') }} per Mbps per bulan.
        Cashback tiap bulan = tagihan pokok − tagihan internet (harga internet × bandwidth prorata & gangguan + biaya admin + BHP USO),
        dibuat saat kedua invoice lunas{{ $service->cashback_payout_day ? ' dan dicairkan tanggal '.$service->cashback_payout_day : '' }}.</p>
</x-card>

<x-card title="Invoice" class="mb-4">
    <x-table>
        <caption class="visually-hidden">Invoice mitra</caption>
        <thead>
            <tr>
                <th scope="col">Invoice</th>
                <th scope="col">Pemakaian</th>
                <th scope="col">Rincian</th>
                <th scope="col" class="text-end">Total</th>
                <th scope="col" class="text-end">Cashback</th>
                <th scope="col">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($invoices as $invoice)
                @php($breakdown = $invoice->price_breakdown ?? [])
                <tr>
                    <td>
                        <a href="{{ route('mitra-portal.invoice', $invoice) }}" class="fw-semibold" target="_blank" rel="noopener">{{ $invoice->invoice_number }}</a>
                        <small class="text-muted d-block">jatuh tempo {{ $invoice->due_date?->format('d/m/Y') }}</small>
                    </td>
                    <td class="text-nowrap">{{ $invoice->period_start?->translatedFormat('F Y') }}
                        @if($invoice->billingPeriod)<small class="text-muted d-block">ditagih {{ \Illuminate\Support\Carbon::create($invoice->billingPeriod->year, $invoice->billingPeriod->month, 1)->translatedFormat('F Y') }}</small>@endif</td>
                    <td class="small">
                        @foreach($invoice->mitraInvoiceRows() ?? [] as $row)
                            <span class="d-block">{{ $row['description'] }}: @rupiah($row['amount'])</span>
                        @endforeach
                        @if($invoice->mitraInternetRows() !== null)
                            <details class="mt-1">
                                <summary class="text-muted">Rincian tagihan internet (informasi): @rupiah($invoice->mitraInternetTotal())</summary>
                                @foreach($invoice->mitraInternetRows() as $row)
                                    <span class="d-block">{{ $row['description'] }}: {{ $row['amount'] < 0 ? '−' : '' }}@rupiah(abs($row['amount']))</span>
                                @endforeach
                            </details>
                        @endif
                    </td>
                    <td class="text-end fw-semibold">@rupiah($invoice->total_amount)</td>
                    <td class="text-end">
                        @if(isset($breakdown['cashback']))
                            @rupiah($invoice->mitraCashback())
                        @else
                            -
                        @endif
                    </td>
                    <td><span class="badge bg-label-{{ $invoiceColors[$invoice->status] ?? 'secondary' }}">{{ $invoiceLabels[$invoice->status] ?? $invoice->status }}</span></td>
                </tr>
            @empty
                <tr><td colspan="6"><x-empty text="Belum ada invoice." /></td></tr>
            @endforelse
        </tbody>
    </x-table>
    <div class="mt-3">{{ $invoices->links() }}</div>
</x-card>

<x-card title="Cashback (revenue share)" subtitle="Dibuat saat invoice lunas, dicairkan SKYTAMA sesuai tanggal cair.">
    <x-table>
        <caption class="visually-hidden">Cashback mitra</caption>
        <thead><tr><th scope="col">Dokumen</th><th scope="col">Dari invoice</th><th scope="col" class="text-end">Cashback</th><th scope="col">Tanggal cair</th><th scope="col">Status</th></tr></thead>
        <tbody>
            @forelse($shares as $share)
                <tr>
                    <td>{{ $share->number }}</td>
                    <td>{{ $share->invoice_number }}</td>
                    <td class="text-end">@rupiah($share->amount)</td>
                    <td>{{ $share->payout_date->format('d/m/Y') }}</td>
                    <td><span class="badge bg-label-{{ $shareColors[$share->status] ?? 'secondary' }}">{{ $share->statusLabel() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="5"><x-empty text="Belum ada cashback." /></td></tr>
            @endforelse
        </tbody>
    </x-table>
</x-card>

@endsection
