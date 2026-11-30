@php($period = $billing->billingPeriod ? \Carbon\Carbon::create($billing->billingPeriod->year, $billing->billingPeriod->month, 1)->translatedFormat('F Y') : '-')
<a href="{{ route('portal.billings.show', $billing->invoice_number) }}" class="d-flex justify-content-between align-items-center gap-2 py-2 border-bottom text-body text-decoration-none">
    <span>
        <span class="fw-semibold d-block">{{ $period }}</span>
        <small class="text-muted">{{ $billing->invoice_number }} · jatuh tempo {{ $billing->due_date?->format('d/m/Y') }}</small>
    </span>
    <span class="text-end">
        <span class="d-block fw-semibold">@rupiah($billing->total_amount)</span>
        <x-status-badge type="billing" :status="$billing->status" :overdue="$billing->isOverdue()" />
    </span>
</a>
