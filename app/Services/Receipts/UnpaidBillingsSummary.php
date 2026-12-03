<?php

namespace App\Services\Receipts;

use App\Models\Billing;
use App\Models\CollectionReceipt;
use Illuminate\Support\Carbon;

/**
 * Keterangan "tagihan belum dibayar" di kwitansi (kasir, admin, kolektif).
 *
 * Dihitung saat kwitansi dibuka/dicetak (bukan saat transaksi), jadi cetak ulang
 * menampilkan kondisi terbaru. Sisa tiap tagihan = sisa sistem dikurangi setoran
 * kolektif yang masih menunggu persetujuan: uang itu sudah diterima petugas dari
 * pelanggan, jadi tidak boleh tertulis sebagai tunggakan.
 * Hanya informasi; tidak mengubah nominal tagihan apa pun.
 */
class UnpaidBillingsSummary
{
    /** Baris yang ditampilkan di kertas; sisanya diringkas "+N tagihan lain". */
    public const MAX_LINES = 6;

    /**
     * @return array{items: list<array{invoice_number: string, period: ?string, due_date: ?Carbon, overdue: bool, outstanding: float}>,
     *               more: int, total: float, count: int, as_of: Carbon}
     */
    public function forCustomer(?int $customerId): array
    {
        $empty = ['items' => [], 'more' => 0, 'total' => 0.0, 'count' => 0, 'as_of' => now(ReceiptPrintGuard::OFFICE_TIMEZONE)];
        if (! $customerId) {
            return $empty;
        }

        $billings = Billing::where('customer_id', $customerId)
            ->unpaid()
            ->withSum('payments', 'amount')
            ->with('billingPeriod:id,year,month')
            ->orderBy('period_start')->orderBy('id')
            ->get();

        if ($billings->isEmpty()) {
            return $empty;
        }

        $pending = CollectionReceipt::whereIn('billing_id', $billings->pluck('id'))
            ->where('status', CollectionReceipt::STATUS_PENDING)
            ->selectRaw('billing_id, SUM(amount) as total')->groupBy('billing_id')
            ->pluck('total', 'billing_id');

        $rows = $billings->map(function (Billing $b) use ($pending) {
            $open = max(0, round($b->outstandingAmount() - (float) ($pending[$b->id] ?? 0), 2));

            return [
                'invoice_number' => (string) $b->invoice_number,
                'period' => $b->billingPeriod
                    ? Carbon::create($b->billingPeriod->year, $b->billingPeriod->month, 1)->translatedFormat('M Y')
                    : $b->period_start?->translatedFormat('M Y'),
                'due_date' => $b->due_date,
                'overdue' => $b->isOverdue(),
                'outstanding' => $open,
            ];
        })->filter(fn ($r) => $r['outstanding'] > 0)->values();

        return [
            'items' => $rows->take(self::MAX_LINES)->all(),
            'more' => max(0, $rows->count() - self::MAX_LINES),
            'total' => round($rows->sum('outstanding'), 2),
            'count' => $rows->count(),
            'as_of' => now(ReceiptPrintGuard::OFFICE_TIMEZONE),
        ];
    }
}
