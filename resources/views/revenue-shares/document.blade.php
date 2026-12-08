@extends('layouts.app')

@section('title', 'Revenue Share '.$share->number)

@section('content')

<div class="d-flex justify-content-end gap-2 mb-3 no-print">
    <x-button.cancel :href="route('revenue-shares.show', $share)">Kembali</x-button.cancel>
    <button type="button" onclick="window.print()" class="btn btn-primary">Cetak / Simpan PDF</button>
</div>

{{-- Dokumen revenue share mitra: TERPISAH dari invoice tagihan pelanggan. --}}
<div class="card">
    <div class="card-body p-5">
        <div class="d-flex justify-content-between flex-wrap gap-3 mb-5">
            <div>
                @if($company['company_logo'] ?? null)
                    <img src="{{ \Illuminate\Support\Str::startsWith($company['company_logo'], ['http://', 'https://']) ? $company['company_logo'] : asset('storage/'.$company['company_logo']) }}"
                         alt="{{ $company['company_name'] ?? '' }}" style="max-height: 70px; max-width: 220px;" class="mb-3">
                @endif
                <h3 class="mb-1">{{ $company['company_name'] ?? config('app.name') }}</h3>
                <div class="small">{{ $company['company_address'] ?? '' }}</div>
                <div class="small">{{ collect([$company['company_phone'] ?? null, $company['company_email'] ?? null])->filter()->implode(' · ') }}</div>
            </div>
            <div class="text-end">
                <h4 class="mb-1">REVENUE SHARE MITRA</h4>
                <div class="fw-semibold">{{ $share->number }}</div>
                <div class="small text-muted">Tanggal cair: {{ $share->payout_date->format('d/m/Y') }}</div>
                <div class="small">Status: {{ $share->statusLabel() }}</div>
            </div>
        </div>

        <div class="mb-4">
            <div class="text-muted small">Kepada mitra</div>
            <div class="fw-semibold">{{ $share->customer_name }}</div>
            <div class="small">{{ $share->customer?->customer_code }} · Layanan {{ $share->service_number }}</div>
        </div>

        <table class="table table-bordered">
            <thead>
                <tr><th scope="col">Keterangan</th><th scope="col" class="text-end">Jumlah</th></tr>
            </thead>
            <tbody>
                <tr>
                    <td>Tagihan {{ $share->invoice_number }} (lunas)
                        @if($share->period_start)<span class="text-muted d-block small">Periode {{ $share->period_start->format('d/m/Y') }} – {{ $share->period_end?->format('d/m/Y') }}</span>@endif
                    </td>
                    <td class="text-end">@rupiah($share->billing_total)</td>
                </tr>
                <tr class="fw-semibold">
                    <td>Cashback / revenue share untuk mitra</td>
                    <td class="text-end">@rupiah($share->amount)</td>
                </tr>
            </tbody>
        </table>

        @if($share->paid_at)
            <p class="small mb-0">Dicairkan {{ $share->paid_at->format('d/m/Y') }} via {{ \App\Models\RevenueShare::PAYOUT_METHODS[$share->payout_method] ?? $share->payout_method }}
                @if($share->payout_reference) (ref. {{ $share->payout_reference }})@endif.</p>
        @endif
        <p class="small text-muted mt-3 mb-0">Dokumen ini bukan invoice tagihan dan tidak mengurangi tagihan layanan mitra.</p>
    </div>
</div>

@endsection

@push('styles')
<style>
    @media print {
        @page { size: A4; margin: 15mm; }
        body { background: #fff !important; }
        .no-print, .layout-menu, .layout-navbar, footer { display: none !important; }
        .card { border: none !important; box-shadow: none !important; }
        .card-body { padding: 0 !important; }
    }
</style>
@endpush
