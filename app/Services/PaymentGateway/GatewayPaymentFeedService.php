<?php

namespace App\Services\PaymentGateway;

use App\Models\OnlinePayment;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Uang masuk lewat payment gateway (Duitku) untuk website finance: nominal kotor,
 * biaya admin, uang bersih, dan tanggal settlement per transaksi lunas. Hanya membaca.
 *
 * Biaya admin bisa belum diketahui (fee = null) sampai perintah
 * payments:sync-gateway-fees mengambilnya dari Duitku atau admin mengisinya manual;
 * baris seperti itu ditandai fee_known = false dan tidak ikut dijumlah ke total biaya/bersih.
 */
class GatewayPaymentFeedService
{
    public const MAX_DAYS = 92;

    public static function rules(): array
    {
        return [
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'date_field' => ['nullable', 'in:paid_at,settlement_date'],
            'fee_status' => ['nullable', 'in:known,unknown'],
            'payment_code' => ['nullable', 'string', 'max:20'],
            'purpose' => ['nullable', 'in:billing,deposit'],
        ];
    }

    /**
     * @return array{rows: Collection<int, array<string, mixed>>, summary: array<string, mixed>}
     */
    public function feed(array $f): array
    {
        $start = Carbon::parse($f['start_date'])->startOfDay();
        $end = Carbon::parse($f['end_date'])->startOfDay();
        if ($start->diffInDays($end) > self::MAX_DAYS) {
            throw new DomainException('Rentang tanggal maksimal '.self::MAX_DAYS.' hari.');
        }

        $bySettlement = ($f['date_field'] ?? 'paid_at') === 'settlement_date';

        $rows = OnlinePayment::query()
            ->where('status', OnlinePayment::STATUS_PAID)
            ->when($bySettlement,
                fn ($q) => $q->whereDate('settlement_date', '>=', $start->toDateString())->whereDate('settlement_date', '<=', $end->toDateString()),
                fn ($q) => $q->where('paid_at', '>=', $start)->where('paid_at', '<', $end->copy()->addDay()))
            ->when(($f['fee_status'] ?? null) === 'known', fn ($q) => $q->whereNotNull('fee'))
            ->when(($f['fee_status'] ?? null) === 'unknown', fn ($q) => $q->whereNull('fee'))
            ->when(filled($f['payment_code'] ?? null), fn ($q) => $q->where('payment_code', $f['payment_code']))
            ->when(filled($f['purpose'] ?? null), fn ($q) => $q->where('purpose', $f['purpose']))
            ->with(['billing:id,customer_id,invoice_number,customer_name,service_number', 'customer:id,name', 'deposit'])
            ->orderBy('paid_at')->orderBy('id')
            ->get()
            ->map(fn (OnlinePayment $o) => $this->row($o));

        $known = $rows->where('fee_known', true);
        $money = fn (float $v) => number_format($v, 2, '.', '');

        return [
            'rows' => $rows->values(),
            'summary' => [
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'date_field' => $bySettlement ? 'settlement_date' : 'paid_at',
                'fee_bearer' => GatewayFeeService::feeBearer(),
                'count' => $rows->count(),
                'gross_total' => $money($rows->sum(fn ($r) => (float) $r['amount'])),
                // Total biaya & bersih hanya dari transaksi yang biaya adminnya sudah diketahui.
                'fee_total' => $money($known->sum(fn ($r) => (float) $r['fee'])),
                'net_total' => $money($known->sum(fn ($r) => (float) $r['net_amount'])),
                'fee_known_count' => $known->count(),
                'fee_unknown_count' => $rows->count() - $known->count(),
                'fee_unknown_gross' => $money($rows->where('fee_known', false)->sum(fn ($r) => (float) $r['amount'])),
                'per_payment_method' => $rows->groupBy('payment_code')->map(fn (Collection $g, $code) => [
                    'payment_code' => $code ?: null,
                    'label' => $g->first()['payment_method_label'],
                    'count' => $g->count(),
                    'gross_total' => $money($g->sum(fn ($r) => (float) $r['amount'])),
                    'fee_total' => $money($g->where('fee_known', true)->sum(fn ($r) => (float) $r['fee'])),
                    'net_total' => $money($g->where('fee_known', true)->sum(fn ($r) => (float) $r['net_amount'])),
                ])->values(),
            ],
        ];
    }

    private function row(OnlinePayment $o): array
    {
        $feeKnown = $o->fee !== null;

        return [
            'id' => $o->id,
            'gateway' => $o->gateway,
            'merchant_order_id' => $o->merchant_order_id,
            'reference' => $o->reference,
            'purpose' => $o->purpose,
            'payment_code' => $o->payment_code,
            'payment_method_label' => $o->paymentCodeLabel(),
            'paid_at' => $o->paid_at?->toIso8601String(),
            'settlement_date' => $o->settlement_date?->toDateString(),
            'amount' => number_format((float) $o->amount, 2, '.', ''),
            'fee' => $feeKnown ? number_format((float) $o->fee, 2, '.', '') : null,
            'net_amount' => $feeKnown && $o->net_amount !== null ? number_format((float) $o->net_amount, 2, '.', '') : null,
            'fee_known' => $feeKnown,
            'fee_source' => $o->fee_source,
            'invoice_number' => $o->billing?->invoice_number,
            'deposit_number' => $o->deposit?->deposit_number,
            'customer' => [
                'id' => $o->billing?->customer_id ?? $o->customer_id,
                'name' => $o->billing?->customer_name ?? $o->customer?->name,
                'service_number' => $o->billing?->service_number,
            ],
            'payment_id' => $o->payment_id,
            'needs_review' => $o->needs_review,
        ];
    }
}
