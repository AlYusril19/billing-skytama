<?php

namespace App\Services\PaymentGateway;

use App\Models\OnlinePayment;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Daftar transaksi pembayaran online (web & API).
 * Filter: status, needs_review, search (invoice / order id / referensi / nama), date_from, date_to.
 */
class OnlinePaymentQueryService
{
    public function filter(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        $search = $filters['search'] ?? null;

        return OnlinePayment::query()
            ->with(['billing', 'payment', 'customer', 'deposit'])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['needs_review'] ?? false, fn ($q) => $q->where('needs_review', true))
            ->when($filters['billing_id'] ?? null, fn ($q, $id) => $q->where('billing_id', $id))
            ->when($filters['purpose'] ?? null, fn ($q, $purpose) => $q->where('purpose', $purpose))
            ->when($filters['customer_id'] ?? null, fn ($q, $id) => $q->where('customer_id', $id))
            ->when($filters['date_from'] ?? null, fn ($q, $date) => $q->where('created_at', '>=', $date.' 00:00:00'))
            ->when($filters['date_to'] ?? null, fn ($q, $date) => $q->where('created_at', '<=', $date.' 23:59:59'))
            ->when($search, fn ($q) => $q->where(fn ($q) => $q
                ->where('merchant_order_id', 'like', "%{$search}%")
                ->orWhere('reference', 'like', "%{$search}%")
                ->orWhereHas('customer', fn ($c) => $c->withTrashed()->nameLike($search))
                ->orWhereHas('billing', fn ($b) => $b
                    ->where('invoice_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%"))))
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        $counts = OnlinePayment::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'pending' => (int) ($counts['pending'] ?? 0),
            'paid' => (int) ($counts['paid'] ?? 0),
            'failed' => (int) ($counts['failed'] ?? 0) + (int) ($counts['expired'] ?? 0),
            'needs_review' => OnlinePayment::where('needs_review', true)->count(),
        ];
    }

    public static function rules(): array
    {
        return [
            'status' => ['nullable', 'in:'.implode(',', array_keys(OnlinePayment::STATUSES))],
            'needs_review' => ['nullable', 'boolean'],
            'billing_id' => ['nullable', 'integer'],
            'purpose' => ['nullable', 'in:billing,deposit'],
            'customer_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
