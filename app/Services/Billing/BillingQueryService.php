<?php

namespace App\Services\Billing;

use App\Models\Billing;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Pencarian billing untuk API (dan halaman lain yang butuh filter serupa).
 */
class BillingQueryService
{
    /**
     * Filter: search (invoice / nama customer / no. layanan), status
     * (unpaid|paid|cancelled|overdue), billing_period_id, customer_id, billing_type,
     * due_from, due_to, per_page (maks 100).
     */
    public function filter(array $filters): LengthAwarePaginator
    {
        $perPage = min(max((int) ($filters['per_page'] ?? config('app.pagination', 15)), 1), 100);
        $status = $filters['status'] ?? null;
        $search = $filters['search'] ?? null;

        return Billing::query()
            ->with(['billingPeriod', 'customer'])
            ->withSum('payments', 'amount')
            ->when($status === 'overdue', fn ($q) => $q->overdue())
            ->when($status && $status !== 'overdue', fn ($q) => $q->where('status', $status))
            ->when($filters['billing_period_id'] ?? null, fn ($q, $id) => $q->where('billing_period_id', $id))
            ->when($filters['customer_id'] ?? null, fn ($q, $id) => $q->where('customer_id', $id))
            ->when($filters['billing_type'] ?? null, fn ($q, $type) => $q->where('billing_type', $type))
            ->when($filters['due_from'] ?? null, fn ($q, $date) => $q->whereDate('due_date', '>=', $date))
            ->when($filters['due_to'] ?? null, fn ($q, $date) => $q->whereDate('due_date', '<=', $date))
            ->when($search, fn ($q) => $q->where(fn ($q) => $q
                ->where('invoice_number', 'like', "%{$search}%")
                ->orWhere('customer_name', 'like', "%{$search}%")
                ->orWhereHas('customer', fn ($c) => $c->withTrashed()->where('alias', 'like', "%{$search}%"))
                ->orWhere('service_number', 'like', "%{$search}%")))
            ->orderByDesc('due_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** Cari billing dari ID numerik atau nomor invoice. */
    public function findByIdentifier(string $identifier): Billing
    {
        return Billing::query()
            ->when(
                ctype_digit($identifier),
                fn ($q) => $q->whereKey((int) $identifier),
                fn ($q) => $q->where('invoice_number', $identifier)
            )
            ->firstOrFail();
    }
}
