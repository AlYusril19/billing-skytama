@extends('layouts.portal')

@section('title', 'Tagihan')

@section('content')

<h1 class="h4 mb-3">Tagihan</h1>

<nav class="nav nav-pills flex-nowrap overflow-auto mb-3 gap-1" aria-label="Filter status tagihan">
    @foreach(['all' => 'Semua', 'unpaid' => 'Belum dibayar', 'paid' => 'Sudah dibayar', 'overdue' => 'Terlambat'] as $value => $label)
        <a href="{{ route('portal.billings.index', array_filter(['status' => $value === 'all' ? null : $value, 'period' => $filters['period']])) }}"
           class="nav-link text-nowrap {{ $filters['status'] === $value ? 'active' : '' }}"
           @if($filters['status'] === $value) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>

<form method="GET" class="d-flex gap-2 mb-3 align-items-end">
    @if($filters['status'] !== 'all')<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
    <div class="flex-grow-1">
        <label for="period" class="form-label small mb-1">Periode</label>
        <input type="month" id="period" name="period" value="{{ $filters['period'] }}" class="form-control @error('period') is-invalid @enderror"
               onchange="if (this.value === '' || /^\d{4}-\d{2}$/.test(this.value)) this.form.submit()">
    </div>
    <button type="submit" class="visually-hidden">Terapkan</button>
    @if($filters['period'])
        <a href="{{ route('portal.billings.index', array_filter(['status' => $filters['status'] === 'all' ? null : $filters['status']])) }}" class="btn btn-link px-1">Reset</a>
    @endif
</form>

<div class="card">
    <div class="card-body py-2">
        @forelse($billings as $billing)
            <div class="py-2 border-bottom">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <a href="{{ route('portal.billings.show', $billing->invoice_number) }}" class="fw-semibold">{{ $billing->invoice_number }}</a>
                        <small class="text-muted d-block">
                            Periode {{ $billing->billingPeriod ? \Carbon\Carbon::create($billing->billingPeriod->year, $billing->billingPeriod->month, 1)->translatedFormat('F Y') : '-' }}
                        </small>
                        <small class="text-muted d-block">
                            Dibuat {{ $billing->created_at?->format('d/m/Y') }} · Jatuh tempo
                            <span class="{{ $billing->isOverdue() ? 'text-danger' : '' }}">{{ $billing->due_date?->format('d/m/Y') }}</span>
                        </small>
                    </div>
                    <x-status-badge type="billing" :status="$billing->status" :overdue="$billing->isOverdue()" />
                </div>
                <dl class="row small mb-0 mt-1">
                    <dt class="col-4 fw-normal text-muted">Tagihan</dt>
                    <dd class="col-8 text-end mb-0">@rupiah($billing->total_amount)</dd>
                    <dt class="col-4 fw-normal text-muted">Dibayar</dt>
                    <dd class="col-8 text-end mb-0">@rupiah($billing->paidAmount())</dd>
                    <dt class="col-4 fw-normal text-muted">Sisa</dt>
                    <dd class="col-8 text-end mb-0 fw-semibold">@rupiah($billing->outstandingAmount())</dd>
                </dl>
            </div>
        @empty
            <x-empty text="Tidak ada tagihan untuk filter ini." />
        @endforelse
    </div>
</div>

<div class="mt-3">{{ $billings->links() }}</div>

@endsection
