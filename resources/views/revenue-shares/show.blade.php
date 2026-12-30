@extends('layouts.app')

@section('title', $share->number)

@section('content')

<x-page-header :title="'Revenue Share '.$share->number" :subtitle="$share->customer_name.' · '.$share->service_number">
    <x-slot:actions>
        <x-button.cancel :href="route('revenue-shares.index')">Daftar</x-button.cancel>
        <a href="{{ route('revenue-shares.document', $share) }}" class="btn btn-outline-primary"><i class="bx bx-printer me-1" aria-hidden="true"></i>Dokumen</a>
        @if($share->status === 'paid')
            @include('payment-cancellations._button', ['jenis' => 'revenue-share', 'id' => $share->id])
        @endif
    </x-slot:actions>
</x-page-header>

@if($errors->any())
    <div class="alert alert-danger" role="alert"><ul class="mb-0 ps-3">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-4">
    <div class="col-lg-6">
        <x-card title="Rincian" class="mb-4">
            <dl class="row small mb-0">
                <dt class="col-5 text-muted fw-normal">Status</dt>
                <dd class="col-7"><span class="badge bg-label-{{ ['pending' => 'warning', 'paid' => 'success', 'cancelled' => 'secondary'][$share->status] ?? 'secondary' }}">{{ $share->statusLabel() }}</span></dd>
                <dt class="col-5 text-muted fw-normal">Mitra</dt>
                <dd class="col-7">@if($share->customer)<a href="{{ route('customers.show', $share->customer) }}">{{ $share->customer_name }}</a>@else{{ $share->customer_name }}@endif</dd>
                <dt class="col-5 text-muted fw-normal">Dari tagihan</dt>
                <dd class="col-7">@if($share->billing)<a href="{{ route('billings.show', $share->billing) }}">{{ $share->invoice_number }}</a>@else{{ $share->invoice_number }}@endif
                    · @rupiah($share->billing_total) (lunas)</dd>
                <dt class="col-5 text-muted fw-normal">Periode</dt>
                <dd class="col-7">{{ $share->period_start?->format('d/m/Y') ?? '-' }} – {{ $share->period_end?->format('d/m/Y') ?? '-' }}</dd>
                <dt class="col-5 text-muted fw-normal">Cashback</dt>
                <dd class="col-7 fw-semibold">@rupiah($share->amount)</dd>
                <dt class="col-5 text-muted fw-normal">Tanggal cair</dt>
                <dd class="col-7">{{ $share->payout_date->format('d/m/Y') }}</dd>
                @if($share->paid_at)
                    <dt class="col-5 text-muted fw-normal">Dicairkan</dt>
                    <dd class="col-7">{{ $share->paid_at->format('d/m/Y H:i') }} · {{ \App\Models\RevenueShare::PAYOUT_METHODS[$share->payout_method] ?? $share->payout_method }}
                        @if($share->payout_reference) · {{ $share->payout_reference }} @endif · {{ $share->payer?->name ?? '-' }}
                        @if($share->sourceLabel())<span class="d-block">dari {{ $share->sourceLabel() }}</span>@endif
                        @if($share->proof_path)<x-proof-link :href="route('money-proof', 'revenue-share-'.$share->id)" :path="$share->proof_path" :title="'Bukti pencairan '.$share->number">Lihat bukti</x-proof-link>@endif</dd>
                @endif
                @if($share->cancelled_at)
                    <dt class="col-5 text-muted fw-normal">Dibatalkan</dt>
                    <dd class="col-7">{{ $share->cancelled_at->format('d/m/Y H:i') }} · {{ $share->canceller?->name ?? '-' }}<span class="d-block">{{ $share->cancel_reason }}</span></dd>
                @endif
                @if($share->notes)
                    <dt class="col-5 text-muted fw-normal">Catatan</dt>
                    <dd class="col-7 mb-0" style="white-space: pre-line">{{ $share->notes }}</dd>
                @endif
            </dl>
        </x-card>
    </div>

    @can('revenue-shares.manage')
    @if($share->isPending())
    <div class="col-lg-6">
        <form action="{{ route('revenue-shares.update', $share) }}" method="POST" novalidate class="mb-4">
            @csrf
            @method('PUT')
            <x-card title="Ubah nominal / tanggal cair">
                <div class="row">
                    <div class="col-md-6">
                        <x-form.input type="number" name="amount" label="Cashback (Rp)" min="0" step="1" required :value="(float) $share->amount" />
                    </div>
                    <div class="col-md-6">
                        <x-form.input type="date" name="payout_date" label="Tanggal cair" required :value="$share->payout_date->format('Y-m-d')" />
                    </div>
                </div>
                <x-form.textarea name="notes" label="Catatan" rows="2">{{ $share->notes }}</x-form.textarea>
                <x-slot:footer><x-button.save>Simpan</x-button.save></x-slot:footer>
            </x-card>
        </form>

        <form action="{{ route('revenue-shares.pay', $share) }}" method="POST" id="revenue-share-pay-form" enctype="multipart/form-data" novalidate class="mb-4"
              onsubmit="return confirm('Tandai revenue share {{ $share->number }} sudah dicairkan Rp {{ number_format((float) $share->amount, 0, ',', '.') }}?')">
            @csrf
            <x-card title="Cairkan">
                <div class="row">
                    <div class="col-md-6">
                        <x-form.input type="date" name="paid_at" label="Tanggal dicairkan" :value="now()->format('Y-m-d')" :max="now()->format('Y-m-d')" />
                    </div>
                    <div class="col-md-6">
                        <x-form.select name="payout_method" label="Metode" :options="\App\Models\RevenueShare::PAYOUT_METHODS" selected="transfer" :placeholder="null" required />
                    </div>
                </div>
                <x-form.input name="payout_reference" label="No. referensi transfer" />
                @include('finance._source-fields', ['form' => 'revenue-share-pay-form', 'methodField' => 'payout_method'])
                <p class="small text-muted mb-0">Metode "Dijadikan saldo" langsung menambah saldo deposit mitra. Tidak perlu mencatat deposit lagi.</p>
                <x-slot:footer><button type="submit" class="btn btn-success"><i class="bx bx-check me-1" aria-hidden="true"></i>Tandai Dicairkan</button></x-slot:footer>
            </x-card>
        </form>

        <form action="{{ route('revenue-shares.cancel', $share) }}" method="POST" onsubmit="return confirm('Batalkan revenue share {{ $share->number }}?')">
            @csrf
            <div class="input-group">
                <input type="text" name="reason" class="form-control" placeholder="Alasan pembatalan" aria-label="Alasan pembatalan" maxlength="500">
                <button type="submit" class="btn btn-outline-danger">Batalkan</button>
            </div>
        </form>
    </div>
    @endif
    @endcan
</div>

@endsection
