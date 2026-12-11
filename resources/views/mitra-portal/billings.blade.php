@extends('layouts.app')

@section('title', 'Tagihan Mitra')

@php
    $invoiceColors = ['paid' => 'success', 'unpaid' => 'warning', 'cancelled' => 'secondary'];
    $invoiceLabels = ['paid' => 'Lunas', 'unpaid' => 'Belum lunas', 'cancelled' => 'Dibatalkan'];
    $percent = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',').'%';
@endphp

@section('content')

<x-page-header title="Tagihan" :subtitle="$service->customer->name.' · bayar di akhir: pemakaian satu bulan ditagih di bulan berikutnya'" />

<x-card title="Invoice" class="mb-4">
    <x-table>
        <caption class="visually-hidden">Invoice mitra</caption>
        <thead>
            <tr>
                <th scope="col">Invoice</th>
                <th scope="col">Pemakaian</th>
                <th scope="col" class="text-end">Total</th>
                <th scope="col" class="text-end">Sisa</th>
                <th scope="col" class="text-end">Cashback</th>
                <th scope="col">Status</th>
                <th scope="col"></th>
            </tr>
        </thead>
        <tbody>
            @forelse($invoices as $invoice)
                <tr>
                    <td>
                        <a href="{{ route('mitra-portal.billings.show', $invoice) }}" class="fw-semibold">{{ $invoice->invoice_number }}</a>
                        <small class="text-muted d-block">jatuh tempo {{ $invoice->due_date?->format('d/m/Y') }}</small>
                    </td>
                    <td class="text-nowrap">{{ $invoice->period_start?->translatedFormat('F Y') }}</td>
                    <td class="text-end fw-semibold">@rupiah($invoice->total_amount)</td>
                    <td class="text-end">@rupiah($invoice->outstandingAmount())</td>
                    <td class="text-end">{{ $invoice->isMitraInvoice() ? 'Rp '.number_format($invoice->mitraCashback(), 0, ',', '.') : '-' }}</td>
                    <td>
                        <span class="badge bg-label-{{ $invoiceColors[$invoice->status] ?? 'secondary' }}">{{ $invoiceLabels[$invoice->status] ?? $invoice->status }}</span>
                        @if(in_array($invoice->id, $pendingIds, true))<span class="badge bg-label-info d-block mt-1">Bukti sedang dicek</span>@endif
                    </td>
                    <td class="text-end text-nowrap">
                        @if(($commentCounts[$invoice->id] ?? 0) > 0)
                            <a href="{{ route('mitra-portal.billings.show', $invoice) }}#diskusi" class="btn btn-sm btn-icon btn-text-secondary" title="Pertanyaan tagihan" aria-label="Pertanyaan tagihan {{ $invoice->invoice_number }}">
                                <i class="bx bx-message-rounded-dots" aria-hidden="true"></i><small>{{ $commentCounts[$invoice->id] }}</small></a>
                        @endif
                        <a href="{{ route('mitra-portal.invoice', $invoice) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">Cetak</a>
                        @if($invoice->status === 'unpaid' && ! in_array($invoice->id, $pendingIds, true))
                            <a href="{{ route('mitra-portal.billings.show', $invoice) }}#bayar" class="btn btn-sm btn-primary">Bayar</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-empty text="Belum ada invoice." /></td></tr>
            @endforelse
        </tbody>
    </x-table>
    <div class="mt-3">{{ $invoices->links() }}</div>
</x-card>

<x-card title="Rincian tarif" subtitle="Invoice 1 (yang dibayar) = pokok tagihan + komponen di bawah. Invoice 2 = rincian tagihan internet, hanya informasi.">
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
    <p class="mb-0 mt-3 small">Harga internet Rp {{ number_format((float) $service->price_per_mbps, 0, ',', '.') }} per Mbps per bulan ({{ $service->bandwidthLabel() ?? '-' }}).
        Cashback tiap bulan = invoice 1 − invoice 2, dibuat setelah invoice lunas{{ $service->cashback_payout_day ? ' dan dicairkan tanggal '.$service->cashback_payout_day : '' }}.</p>
</x-card>

@endsection
