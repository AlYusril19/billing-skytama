@extends('layouts.app')

@section('title', 'Batch '.$batch->code)

@section('content')

<x-page-header :title="'Batch saldo awal '.$batch->code" :subtitle="'Cut-over '.$batch->cutover_date->translatedFormat('d F Y').' · '.$batch->file_name">
    <x-slot:actions>
        <a href="{{ route('opening-balances.index') }}" class="btn btn-outline-secondary">
            <i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Saldo Awal
        </a>
    </x-slot:actions>
</x-page-header>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><x-stat label="Tagihan saldo awal" :value="$batch->billing_amount" money icon="bx-receipt" color="warning" :hint="$batch->billing_count.' tagihan'" /></div>
    <div class="col-sm-6 col-xl-3"><x-stat label="Saldo / bayar di muka" :value="$batch->deposit_amount" money icon="bx-wallet" color="info" :hint="$batch->deposit_count.' pelanggan'" /></div>
    <div class="col-sm-6 col-xl-3"><x-stat label="Status" :value="\App\Models\OpeningBalanceBatch::STATUSES[$batch->status] ?? $batch->status" icon="bx-check-shield" :color="$batch->isPosted() ? 'success' : 'secondary'" /></div>
    <div class="col-sm-6 col-xl-3"><x-stat label="Diposting" :value="$batch->posted_at?->format('d/m/Y H:i')" icon="bx-user" :hint="$batch->poster?->name" /></div>
</div>

@if($batch->notes)<div class="alert alert-secondary">{{ $batch->notes }}</div>@endif

@if(! $batch->isPosted())
    <div class="alert alert-secondary" role="status">
        Dibatalkan {{ $batch->reverted_at?->format('d/m/Y H:i') }} oleh {{ $batch->reverter?->name ?? '-' }}: {{ $batch->revert_reason }}
    </div>
@endif

<x-table>
    <caption class="visually-hidden">Tagihan saldo awal batch {{ $batch->code }}</caption>
    <thead>
        <tr>
            <th scope="col">Invoice</th>
            <th scope="col">Customer</th>
            <th scope="col">Bulan</th>
            <th scope="col" class="text-end">Nominal asli</th>
            <th scope="col" class="text-end">Dibayar sblm cut-over</th>
            <th scope="col" class="text-end">Tagihan</th>
            <th scope="col" class="text-end">Sisa sekarang</th>
            <th scope="col">Jatuh tempo</th>
        </tr>
    </thead>
    <tbody>
        @forelse($billings as $billing)
            @php($info = $billing->openingInfo())
            <tr>
                <td><a href="{{ route('billings.show', $billing) }}" class="fw-semibold">{{ $billing->invoice_number }}</a></td>
                <td>{{ $billing->customer_name }}</td>
                <td>{{ $billing->billingPeriod?->month ? \Carbon\Carbon::create($billing->billingPeriod->year, $billing->billingPeriod->month, 1)->translatedFormat('F Y') : '-' }}</td>
                <td class="text-end text-nowrap">@rupiah($info['original_amount'] ?? 0)</td>
                <td class="text-end text-nowrap">@rupiah($info['paid_before_cutover'] ?? 0)</td>
                <td class="text-end text-nowrap">@rupiah($billing->total_amount)</td>
                <td class="text-end text-nowrap fw-semibold">@rupiah($billing->outstandingAmount())</td>
                <td>{{ $billing->due_date?->format('d/m/Y') }}</td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-center text-muted py-4">{{ $batch->isPosted() ? 'Batch ini tidak berisi tagihan.' : 'Tagihan batch ini sudah dihapus karena batch dibatalkan.' }}</td></tr>
        @endforelse
    </tbody>
</x-table>
<div class="mt-3">{{ $billings->links() }}</div>

@if($deposits->isNotEmpty())
<h2 class="h5 mt-4 mb-3">Saldo</h2>
<x-table>
    <caption class="visually-hidden">Saldo awal batch {{ $batch->code }}</caption>
    <thead><tr><th scope="col">Deposit</th><th scope="col">Customer</th><th scope="col" class="text-end">Nominal</th><th scope="col" class="text-end">Terpakai</th></tr></thead>
    <tbody>
        @foreach($deposits as $deposit)
            <tr>
                <td class="fw-semibold">{{ $deposit->deposit_number }}</td>
                <td>{{ $deposit->customer?->name }}</td>
                <td class="text-end text-nowrap">@rupiah($deposit->amount)</td>
                <td class="text-end text-nowrap">@rupiah($deposit->allocated_amount)</td>
            </tr>
        @endforeach
    </tbody>
</x-table>
@endif

@if($batch->isPosted())
<x-card title="Batalkan batch" class="mt-4">
    @if($blockers)
        <div class="alert alert-warning mb-0" role="status">
            Batch tidak dapat dibatalkan lagi:
            <ul class="mb-0 ps-3">@foreach($blockers as $b)<li>{{ $b }}</li>@endforeach</ul>
            Perbaiki tagihan satu per satu (batalkan tagihan dengan alasan) bila ada yang salah.
        </div>
    @else
        <form action="{{ route('opening-balances.revert', $batch) }}" method="POST"
              onsubmit="return confirm('Hapus semua tagihan & saldo batch {{ $batch->code }}? Tindakan ini tercatat di audit.');">
            @csrf
            <label for="reason" class="form-label">Alasan <span class="text-danger">*</span></label>
            <textarea id="reason" name="reason" rows="2" class="form-control @error('reason') is-invalid @enderror" required minlength="5" maxlength="500">{{ old('reason') }}</textarea>
            @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <p class="form-text">Semua tagihan <code>MIG…</code> dan saldo batch ini dihapus permanen, supaya file perbaikan bisa diimpor ulang.</p>
            <button type="submit" class="btn btn-outline-danger"><i class="bx bx-undo me-1" aria-hidden="true"></i>Batalkan Batch</button>
        </form>
    @endif
</x-card>
@endif

@endsection
