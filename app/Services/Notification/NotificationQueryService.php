<?php

namespace App\Services\Notification;

use App\Models\NotificationLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Daftar log notifikasi dengan filter (dipakai web & API).
 */
class NotificationQueryService
{
    /**
     * @param  array{status?: ?string, channel?: ?string, type?: ?string, search?: ?string, billing_id?: ?int, customer_id?: ?int, date_from?: ?string, date_to?: ?string, per_page?: ?int}  $filters
     */
    public function filter(array $filters): LengthAwarePaginator
    {
        $perPage = min(max((int) ($filters['per_page'] ?? 20), 1), 100);

        return NotificationLog::query()
            ->with(['billing:id,invoice_number', 'creator:id,name'])
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['channel'] ?? null, fn ($q, $v) => $q->where('channel', $v))
            ->when($filters['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($filters['billing_id'] ?? null, fn ($q, $v) => $q->where('billing_id', $v))
            ->when($filters['customer_id'] ?? null, fn ($q, $v) => $q->where('customer_id', $v))
            ->when($filters['date_from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($filters['date_to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->when(trim((string) ($filters['search'] ?? '')), fn ($q, $v) => $q->where(fn ($q) => $q
                ->where('recipient', 'like', "%{$v}%")
                ->orWhere('recipient_name', 'like', "%{$v}%")
                ->orWhereHas('billing', fn ($q) => $q->where('invoice_number', 'like', "%{$v}%"))))
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** @return array<string, int> jumlah per status */
    public function statusCounts(): array
    {
        $counts = NotificationLog::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return collect(NotificationLog::STATUSES)
            ->map(fn ($label, $status) => (int) ($counts[$status] ?? 0))
            ->all();
    }
}
