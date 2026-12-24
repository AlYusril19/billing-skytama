@extends('layouts.app')

@section('title', $deposit->deposit_number)

@section('content')

<x-page-header :title="$deposit->deposit_number" subtitle="{{ $deposit->customer?->name }} · {{ $deposit->sourceLabel() }}">
    <x-slot:actions>
        <x-button.cancel :href="route('customers.deposits', $deposit->customer_id)">Saldo Customer</x-button.cancel>
        @if($deposit->is_cash && ! $deposit->online_payment_id)
            @include('payment-cancellations._button', ['jenis' => 'deposit', 'id' => $deposit->id])
        @endif
    </x-slot:actions>
</x-page-header>

<div class="row g-3 mb-4">
    <div class="col-sm-4"><x-stat label="Nominal" :value="$deposit->amount" money icon="bx-wallet" color="primary" /></div>
    <div class="col-sm-4"><x-stat label="Dialokasikan / Refund" :value="(float) $deposit->allocated_amount + (float) $deposit->refunded_amount" money icon="bx-transfer" color="info" /></div>
    <div class="col-sm-4"><x-stat label="Sisa Saldo" :value="$deposit->remainingAmount()" money icon="bx-coin-stack" :color="$deposit->remainingAmount() > 0 ? 'success' : 'secondary'" /></div>
</div>

<div class="row g-4">
    <div class="col-lg-5">
        <x-card title="Informasi" class="mb-4">
            <dl class="row small mb-0">
                <dt class="col-5 text-muted fw-normal">Tanggal diterima</dt>
                <dd class="col-7">{{ $deposit->received_date->format('d/m/Y') }}</dd>
                <dt class="col-5 text-muted fw-normal">Metode</dt>
                <dd class="col-7">{{ $deposit->methodLabel() }}@unless($deposit->is_cash) <span class="badge bg-label-secondary">non-kas</span>@endunless</dd>
                <dt class="col-5 text-muted fw-normal">Referensi</dt>
                <dd class="col-7">{{ $deposit->reference_number ?: '-' }}</dd>
                <dt class="col-5 text-muted fw-normal">Berlaku untuk</dt>
                <dd class="col-7">{{ $deposit->service ? 'Layanan '.$deposit->service->service_number : 'Semua layanan customer' }}</dd>
                <dt class="col-5 text-muted fw-normal">Dicatat oleh</dt>
                <dd class="col-7">{{ $deposit->creator?->name ?? 'Sistem' }} · {{ $deposit->created_at->format('d/m/Y H:i') }}</dd>
                @if($deposit->notes)
                    <dt class="col-5 text-muted fw-normal">Catatan</dt>
                    <dd class="col-7 mb-0">{{ $deposit->notes }}</dd>
                @endif
            </dl>
        </x-card>

        @can('deposits.refund')
        @if($deposit->remainingAmount() > 0)
        <x-card title="Refund Saldo">
            <form action="{{ route('deposits.refund', $deposit) }}" method="POST" id="deposit-refund-form" enctype="multipart/form-data" novalidate
                  onsubmit="return confirm('Catat refund saldo ini? Bila salah catat, pembatalannya perlu persetujuan superadmin / owner.')">
                @csrf
                <x-form.input type="number" name="amount" label="Nominal (Rp)" required min="1" :max="$deposit->remainingAmount()" step="1" :value="(int) $deposit->remainingAmount()" />
                <x-form.input type="date" name="refund_date" label="Tanggal Refund" required :value="now()->toDateString()" :max="now()->toDateString()" />
                <x-form.select name="payment_method" label="Metode" :options="\App\Models\Payment::METHODS" selected="transfer" :placeholder="null" required />
                @include('finance._source-fields', ['form' => 'deposit-refund-form'])
                <x-form.input name="reference_number" label="No. Referensi" />
                <x-form.textarea name="reason" label="Alasan" required rows="2"></x-form.textarea>
                <button type="submit" class="btn btn-outline-danger">Catat Refund</button>
            </form>
        </x-card>
        @endif
        @endcan
    </div>

    <div class="col-lg-7">
        <x-card title="Pemakaian Saldo" class="mb-4">
            @if($deposit->allocations->isEmpty())
                <x-empty text="Belum dialokasikan ke tagihan." />
            @else
                <table class="table table-sm mb-0">
                    <caption class="visually-hidden">Alokasi ke tagihan</caption>
                    <thead><tr><th scope="col">Tanggal</th><th scope="col">Tagihan</th><th scope="col">Oleh</th><th scope="col" class="text-end">Nominal</th></tr></thead>
                    <tbody>
                        @foreach($deposit->allocations as $allocation)
                            <tr>
                                <td>{{ $allocation->created_at?->format('d/m/Y') }}</td>
                                <td><a href="{{ route('billings.show', $allocation->billing_id) }}">{{ $allocation->billing?->invoice_number }}</a></td>
                                <td>{{ $allocation->automatic ? 'Otomatis' : ($allocation->creator?->name ?? '-') }}</td>
                                <td class="text-end">@rupiah($allocation->amount)</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </x-card>

        <x-card title="Refund">
            @if($deposit->refunds->isEmpty())
                <x-empty text="Belum ada refund." />
            @else
                <table class="table table-sm mb-0">
                    <caption class="visually-hidden">Riwayat refund</caption>
                    <thead><tr><th scope="col">Tanggal</th><th scope="col">Alasan</th><th scope="col">Oleh</th><th scope="col" class="text-end">Nominal</th></tr></thead>
                    <tbody>
                        @foreach($deposit->refunds as $refund)
                            <tr>
                                <td>{{ $refund->refund_date->format('d/m/Y') }}</td>
                                <td>{{ $refund->reason }}@if($refund->reference_number)<small class="text-muted d-block">{{ $refund->reference_number }}</small>@endif</td>
                                <td>{{ $refund->creator?->name ?? '-' }}</td>
                                <td class="text-end">@rupiah($refund->amount)
                                    <span class="d-block mt-1">@include('payment-cancellations._button', $refund->service_refund_id
                                        ? ['jenis' => 'refund-layanan', 'id' => $refund->service_refund_id]
                                        : ['jenis' => 'refund', 'id' => $refund->id])</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </x-card>
    </div>
</div>

@endsection
