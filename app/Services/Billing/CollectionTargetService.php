<?php

namespace App\Services\Billing;

use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\CollectionTarget;
use App\Models\Payment;
use App\Services\Audit\AuditLogger;
use App\Services\Configuration\ConfigurationService;
use App\Services\Deposit\DepositService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Target penagihan (laporan & acuan bonus staf administrasi), seperti target pendapatan.
 *
 * Untuk periode M (bulan kalender periode, mis. 1–30 November):
 * - Target (basis) = total tagihan semua layanan yang ditagih di periode M (tidak
 *   dibatalkan, setelah prorata & kompensasi) − bagian yang sudah dibayar dari
 *   deposit (uangnya sudah dihitung saat deposit diterima). Tunggakan periode lama
 *   tidak menambah target. Layanan yang disuspend sejak bulan sebelumnya tidak punya
 *   tagihan di M sehingga tidak masuk; yang disuspend di bulan M tetap masuk.
 * - Pencapaian bulan M:
 *   + tagihan (periode mana pun) yang LUNAS di bulan M — pembayaran terakhirnya
 *     bertanggal di bulan M — dihitung sebesar pembayaran non-deposit tagihan itu.
 *     Pelunasan tunggakan bulan lalu ikut dihitung; tagihan yang baru dibayar
 *     sebagian belum dihitung.
 *   + deposit tunai/transfer/online yang diterima di bulan M
 *   − refund deposit di bulan M
 *   Pencapaian bisa melebihi 100% (pelunasan tunggakan, bayar di muka, bayar lebih).
 * - Target 1 / 2 diambil dari snapshot periode (dibuat saat generate) atau nilai
 *   global bila periode belum punya snapshot.
 */
class CollectionTargetService
{
    public function __construct(
        private ConfigurationService $configurationService,
        private AuditLogger $audit,
    ) {}

    /** @return array{target_1: float, target_2: float} */
    public function defaults(): array
    {
        return [
            'target_1' => (float) $this->configurationService->get('collection_target_1', 95),
            'target_2' => (float) $this->configurationService->get('collection_target_2', 100),
        ];
    }

    public static function rules(): array
    {
        return [
            'target_1' => ['required', 'numeric', 'gt:0', 'max:100'],
            'target_2' => ['required', 'numeric', 'gt:0', 'max:100', 'gte:target_1'],
        ];
    }

    public function ensureSnapshot(BillingPeriod $period, ?int $userId = null): CollectionTarget
    {
        return CollectionTarget::firstOrCreate(
            ['billing_period_id' => $period->id],
            $this->defaults() + ['created_by' => $userId, 'updated_by' => $userId]
        );
    }

    /** @return array{target_1: float, target_2: float, source: string} */
    public function targetsFor(BillingPeriod $period): array
    {
        $snapshot = CollectionTarget::where('billing_period_id', $period->id)->first();

        if ($snapshot) {
            return ['target_1' => (float) $snapshot->target_1, 'target_2' => (float) $snapshot->target_2, 'source' => 'period'];
        }

        return $this->defaults() + ['source' => 'default'];
    }

    /** Ubah nilai global (berlaku untuk periode yang belum digenerate). */
    public function updateDefaults(float $target1, float $target2): void
    {
        $old = $this->defaults();

        DB::transaction(function () use ($target1, $target2, $old) {
            $this->configurationService->set('collection_target_1', (string) $target1, 'collection', 'integer', 'Target penagihan 1 (%)');
            $this->configurationService->set('collection_target_2', (string) $target2, 'collection', 'integer', 'Target penagihan 2 (%)');

            $this->audit->record('collection_target.updated', 'collection', null, $old, [
                'target_1' => $target1,
                'target_2' => $target2,
            ], 'Target global diubah');
        });
    }

    /** Ubah target satu periode (koreksi snapshot). */
    public function updateForPeriod(BillingPeriod $period, float $target1, float $target2): CollectionTarget
    {
        return DB::transaction(function () use ($period, $target1, $target2) {
            $snapshot = $this->ensureSnapshot($period, Auth::id());
            $old = ['target_1' => (float) $snapshot->target_1, 'target_2' => (float) $snapshot->target_2];

            $snapshot->update(['target_1' => $target1, 'target_2' => $target2, 'updated_by' => Auth::id()]);

            $this->audit->record('collection_target.updated', 'collection', $snapshot, $old, [
                'target_1' => $target1,
                'target_2' => $target2,
            ], 'Target periode '.$period->code);

            return $snapshot;
        });
    }

    /**
     * Realisasi penagihan satu periode.
     *
     * @return array<string, mixed>
     */
    public function report(BillingPeriod $period): array
    {
        $monthStart = $period->start_date->toDateString();
        $monthEnd = $period->end_date->toDateString();
        $deposit = Payment::METHOD_DEPOSIT;

        // Per tagihan: bagian dibayar deposit, pembayaran non-deposit, tanggal bayar terakhir.
        $paid = DB::table('payments')
            ->selectRaw('billing_id')
            ->selectRaw('SUM(CASE WHEN payment_method = ? AND amount > 0 THEN amount ELSE 0 END) as deposit_paid', [$deposit])
            ->selectRaw('SUM(CASE WHEN payment_method IS NULL OR payment_method <> ? THEN amount ELSE 0 END) as cash_paid', [$deposit])
            ->selectRaw('MAX(payment_date) as last_payment_date')
            ->groupBy('billing_id');

        // Target: tagihan periode ini.
        $target = Billing::query()
            ->where('billing_period_id', $period->id)
            ->where('billings.status', '!=', Billing::STATUS_CANCELLED)
            ->leftJoinSub($paid, 'p', 'p.billing_id', '=', 'billings.id')
            ->selectRaw('COUNT(*) as billing_count')
            ->selectRaw('COUNT(DISTINCT billings.customer_service_id) as service_count')
            ->selectRaw('SUM(billings.total_amount) as total_amount')
            ->selectRaw('SUM(billings.discount) as compensation')
            ->selectRaw('SUM(CASE WHEN COALESCE(p.deposit_paid, 0) > billings.total_amount THEN billings.total_amount ELSE COALESCE(p.deposit_paid, 0) END) as deposit_paid')
            ->selectRaw('SUM(CASE WHEN COALESCE(p.deposit_paid, 0) >= billings.total_amount THEN 1 ELSE 0 END) as deposit_billing_count')
            ->first();

        // Pencapaian: tagihan yang lunas di bulan ini (periode mana pun).
        $settled = Billing::query()
            ->where('billings.status', Billing::STATUS_PAID)
            ->joinSub($paid, 'p', 'p.billing_id', '=', 'billings.id')
            ->whereBetween('p.last_payment_date', [$monthStart, $monthEnd])
            ->selectRaw('SUM(CASE WHEN billings.billing_period_id = ? AND p.cash_paid > 0 THEN p.cash_paid ELSE 0 END) as current_amount', [$period->id])
            ->selectRaw('SUM(CASE WHEN billings.billing_period_id = ? AND p.cash_paid > 0 THEN 1 ELSE 0 END) as current_count', [$period->id])
            ->selectRaw('SUM(CASE WHEN billings.billing_period_id <> ? AND p.cash_paid > 0 THEN p.cash_paid ELSE 0 END) as arrears_amount', [$period->id])
            ->selectRaw('SUM(CASE WHEN billings.billing_period_id <> ? AND p.cash_paid > 0 THEN 1 ELSE 0 END) as arrears_count', [$period->id])
            ->first();

        $cash = app(DepositService::class)->cashSummary($monthStart, $monthEnd);

        $totalAmount = round((float) ($target->total_amount ?? 0), 2);
        $depositPaid = round((float) ($target->deposit_paid ?? 0), 2);
        $targetBase = max(0, round($totalAmount - $depositPaid, 2));
        $currentAmount = round((float) ($settled->current_amount ?? 0), 2);
        $arrearsAmount = round((float) ($settled->arrears_amount ?? 0), 2);
        $collected = round($currentAmount + $arrearsAmount + $cash['received'] - $cash['refunded'], 2);
        $percentage = $targetBase > 0 ? round($collected / $targetBase * 100, 2) : null;
        $targets = $this->targetsFor($period);

        $levels = [];
        foreach (['target_1', 'target_2'] as $key) {
            $required = (float) ceil(round($targetBase * $targets[$key] / 100, 2));
            $levels[$key] = [
                'percentage' => $targets[$key],
                'required_amount' => $required,
                'achieved' => $targetBase > 0 ? $collected >= $required : true,
                'shortfall' => max(0, round($required - $collected, 2)),
            ];
        }

        return [
            'period' => ['id' => $period->id, 'code' => $period->code, 'month' => $period->month, 'year' => $period->year],
            'month_start' => $monthStart,
            'month_end' => $monthEnd,
            // Target
            'service_count' => (int) ($target->service_count ?? 0),
            'billing_count' => (int) ($target->billing_count ?? 0),
            'total_amount' => $totalAmount,
            'compensation' => round((float) ($target->compensation ?? 0), 2),
            'deposit_paid' => $depositPaid,
            'deposit_billing_count' => (int) ($target->deposit_billing_count ?? 0),
            'target_base' => $targetBase,
            // Pencapaian
            'settled_current' => $currentAmount,
            'settled_current_count' => (int) ($settled->current_count ?? 0),
            'settled_arrears' => $arrearsAmount,
            'settled_arrears_count' => (int) ($settled->arrears_count ?? 0),
            'deposits_received' => $cash['received'],
            'deposits_received_count' => $cash['received_count'],
            'refunds' => $cash['refunded'],
            'collected' => $collected,
            'outstanding' => max(0, round($targetBase - $collected, 2)),
            'percentage' => $percentage,
            'targets_source' => $targets['source'],
            'target_1' => $levels['target_1'],
            'target_2' => $levels['target_2'],
        ];
    }
}
