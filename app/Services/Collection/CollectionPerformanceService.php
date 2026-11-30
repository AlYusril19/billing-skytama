<?php

namespace App\Services\Collection;

use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\CollectionAssignment;
use App\Models\CollectionReceipt;
use App\Models\CollectionTeam;
use App\Models\Collector;
use App\Models\CollectorTarget;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\CollectionTargetService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pencapaian & target penagihan kolektif.
 *
 * Per penugasan:
 * - tanggung jawab = snapshot outstanding billing saat ditugaskan (billing yang
 *   kemudian dibatalkan tidak dihitung);
 * - terkumpul      = setoran petugas pada penugasan itu yang sudah DISAHKAN
 *   (keputusan user: hanya pembayaran lewat petugas). Transfer/online/deposit
 *   tetap mengurangi outstanding tetapi tidak dihitung sebagai hasil petugas,
 *   ditampilkan terpisah sebagai "dibayar lewat jalur lain";
 * - pending        = setoran yang menunggu pengesahan (belum dihitung).
 *
 * Satu setoran hanya milik satu penugasan, jadi tidak ada pembayaran yang dihitung
 * dua kali. Penugasan yang ditutup (pindah petugas) tetap dengan angkanya sendiri.
 *
 * Total tim / desa / seluruh kolektif: tanggung jawab customer dihitung SEKALI per
 * periode (snapshot penugasan pertamanya di kelompok itu) agar perpindahan petugas
 * tidak menggandakan nominal.
 *
 * Target: target khusus petugas → target khusus tim → snapshot → target umum
 * perusahaan (CollectionTargetService). Target perusahaan tidak pernah diubah di sini.
 */
class CollectionPerformanceService
{
    public function __construct(
        private CollectionTargetService $companyTargets,
        private AuditLogger $audit,
    ) {}

    /**
     * Angka satu penugasan. Butuh relasi billings (withSum payments) & receipts.
     *
     * @return array{responsibility: float, outstanding: float, collected: float, pending: float, other_channels: float, state: string}
     */
    public function assignmentStats(CollectionAssignment $a): array
    {
        $billings = $a->billings->reject(fn (Billing $b) => $b->status === Billing::STATUS_CANCELLED);
        $responsibility = round($billings->sum(fn (Billing $b) => (float) $b->pivot->outstanding_snapshot), 2);
        $outstanding = round($billings->sum(fn (Billing $b) => $b->outstandingAmount()), 2);
        $collected = round((float) $a->receipts->where('status', CollectionReceipt::STATUS_APPROVED)->sum('amount'), 2);
        $pending = round((float) $a->receipts->where('status', CollectionReceipt::STATUS_PENDING)->sum('amount'), 2);
        $other = max(0, round($responsibility - $outstanding - $collected, 2));

        $state = match (true) {
            $outstanding <= 0 => 'paid',
            $outstanding < $responsibility => 'partial',
            default => 'unpaid',
        };

        return compact('responsibility', 'outstanding', 'collected', 'pending', 'state') + ['other_channels' => $other];
    }

    /** Query penugasan lengkap dengan relasi untuk perhitungan. */
    public function query()
    {
        return CollectionAssignment::query()->with([
            'billings' => fn ($q) => $q->withSum('payments', 'amount'),
            'receipts',
            'customer:id,name,customer_code,phone,village,address,google_maps_url,deleted_at',
            'collector:id,name',
            'period:id,code,month,year,start_date,end_date',
        ]);
    }

    /**
     * Ringkasan satu petugas pada satu periode (semua penugasannya, termasuk yang sudah ditutup).
     *
     * @return array<string, mixed>
     */
    public function collectorSummary(int $userId, BillingPeriod $period): array
    {
        $assignments = $this->query()->where('billing_period_id', $period->id)->where('collector_user_id', $userId)->get();
        $totals = $this->sumAssignments($assignments);
        $active = $assignments->filter->isActive();
        $states = $active->map(fn ($a) => $this->assignmentStats($a)['state'])->countBy();
        $target = $this->targetFor($period, $userId, Collector::where('user_id', $userId)->value('team_id'));

        return $totals + [
            'customers' => $active->count(),
            'paid_customers' => (int) ($states['paid'] ?? 0),
            'partial_customers' => (int) ($states['partial'] ?? 0),
            'unpaid_customers' => (int) ($states['unpaid'] ?? 0),
            'target' => $this->targetLevels($totals['responsibility'], $totals['collected'], $target),
        ];
    }

    /**
     * Laporan periode: seluruh tim kolektif, per petugas, per tim, per desa.
     *
     * @return array<string, mixed>
     */
    public function report(BillingPeriod $period): array
    {
        $assignments = $this->query()->where('billing_period_id', $period->id)
            ->where(fn ($q) => $q->whereNull('end_reason')->orWhere('end_reason', '!=', 'excluded'))
            ->get();
        $collectors = Collector::with('user:id,name', 'team:id,name')->get()->keyBy('user_id');

        $byCollector = $assignments->whereNotNull('collector_user_id')->groupBy('collector_user_id')
            ->map(function (Collection $rows, $userId) use ($period, $collectors) {
                $totals = $this->sumAssignments($rows);
                $collector = $collectors->get($userId);
                $target = $this->targetFor($period, (int) $userId, $collector?->team_id);

                return $totals + [
                    'user_id' => (int) $userId,
                    'name' => $rows->first()->collector?->name ?? '-',
                    'team' => $collector?->team?->name,
                    'customers' => $rows->filter->isActive()->count(),
                    'target' => $this->targetLevels($totals['responsibility'], $totals['collected'], $target),
                ];
            })->sortByDesc(fn ($r) => $r['percentage'] ?? -1)->values();

        $byTeam = $assignments->whereNotNull('team_id')->groupBy('team_id')
            ->map(function (Collection $rows, $teamId) use ($period) {
                $totals = $this->sumDistinct($rows);
                $target = $this->targetFor($period, null, (int) $teamId);

                return $totals + [
                    'team_id' => (int) $teamId,
                    'name' => CollectionTeam::find($teamId)?->name ?? '-',
                    'target' => $this->targetLevels($totals['responsibility'], $totals['collected'], $target),
                ];
            })->values();

        $byVillage = $assignments->groupBy(fn ($a) => $a->village_key ?? '')
            ->map(fn (Collection $rows, $key) => $this->sumDistinct($rows) + [
                'key' => $key,
                'name' => $key === '' ? '(tanpa desa)' : ($rows->first()->village_name ?? $key),
                'collectors' => $rows->filter->isActive()->pluck('collector.name')->filter()->unique()->values()->all(),
            ])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        $overall = $this->sumDistinct($assignments);
        $unassigned = $assignments->filter(fn ($a) => $a->isActive() && $a->collector_user_id === null);

        return [
            'period' => $period,
            'overall' => $overall + ['target' => $this->targetLevels($overall['responsibility'], $overall['collected'], $this->targetFor($period, null, null))],
            'collectors' => $byCollector,
            'teams' => $byTeam,
            'villages' => $byVillage,
            'unassigned_customers' => $unassigned->count(),
            'unassigned_outstanding' => round($unassigned->sum(fn ($a) => $this->assignmentStats($a)['outstanding']), 2),
        ];
    }

    /**
     * Riwayat pencapaian petugas per periode (terbaru dulu).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function history(int $userId, int $limit = 12): Collection
    {
        return BillingPeriod::whereIn('id', CollectionAssignment::where('collector_user_id', $userId)->distinct()->pluck('billing_period_id'))
            ->orderByDesc('start_date')->limit($limit)->get()
            ->map(fn (BillingPeriod $p) => ['period' => $p] + $this->collectorSummary($userId, $p));
    }

    // ── Target ──

    /** @return array{target_1: float, target_2: float, source: string} */
    public function targetFor(BillingPeriod $period, ?int $userId, ?int $teamId): array
    {
        $rows = CollectorTarget::where('billing_period_id', $period->id)->get();
        $find = fn (bool $custom, ?int $user, ?int $team) => ($user || $team)
            ? $rows->first(fn ($t) => $t->is_custom === $custom && $t->user_id === $user && $t->team_id === $team)
            : null;
        $pick = fn (?CollectorTarget $t, string $source) => $t ? ['target_1' => (float) $t->target_1, 'target_2' => (float) $t->target_2, 'source' => $source] : null;

        // Urutan: khusus petugas → khusus tim → snapshot petugas → snapshot tim → umum perusahaan.
        return $pick($userId ? $find(true, $userId, null) : null, 'collector')
            ?? $pick($teamId ? $find(true, null, $teamId) : null, 'team')
            ?? $pick($userId ? $find(false, $userId, null) : null, 'snapshot')
            ?? $pick($teamId ? $find(false, null, $teamId) : null, 'snapshot')
            ?? (function () use ($period) {
                $company = $this->companyTargets->targetsFor($period);

                return ['target_1' => $company['target_1'], 'target_2' => $company['target_2'], 'source' => 'company'];
            })();
    }

    /** Simpan snapshot target (is_custom=false) untuk petugas & tim yang terlibat di periode. */
    public function ensureSnapshots(BillingPeriod $period, ?User $actor = null): void
    {
        $users = CollectionAssignment::where('billing_period_id', $period->id)->whereNotNull('collector_user_id')->distinct()->pluck('collector_user_id');
        $teams = CollectionAssignment::where('billing_period_id', $period->id)->whereNotNull('team_id')->distinct()->pluck('team_id');

        foreach ($teams as $teamId) {
            $this->snapshot($period, null, (int) $teamId, $actor);
        }
        foreach ($users as $userId) {
            $this->snapshot($period, (int) $userId, Collector::where('user_id', $userId)->value('team_id'), $actor);
        }
    }

    /** Target khusus petugas atau tim. Target perusahaan tidak disentuh. */
    public function setTarget(BillingPeriod $period, ?int $userId, ?int $teamId, float $target1, float $target2, User $actor): CollectorTarget
    {
        return DB::transaction(function () use ($period, $userId, $teamId, $target1, $target2, $actor) {
            $target = CollectorTarget::firstOrNew(['billing_period_id' => $period->id, 'user_id' => $userId, 'team_id' => $userId ? null : $teamId]);
            $target->fill(['target_1' => $target1, 'target_2' => $target2, 'is_custom' => true, 'updated_by' => $actor->id]);
            $target->created_by ??= $actor->id;
            $target->save();

            return $target;
        });
    }

    /** Hapus target khusus → kembali memakai target tim / umum. */
    public function resetTarget(CollectorTarget $target, User $actor): void
    {
        DB::transaction(function () use ($target, $actor) {
            $period = $target->period;
            $userId = $target->user_id;
            $teamId = $userId ? Collector::where('user_id', $userId)->value('team_id') : $target->team_id;
            $target->delete();
            $this->snapshot($period, $userId, $teamId, $actor);
        });
    }

    // ── internal ──

    private function snapshot(BillingPeriod $period, ?int $userId, ?int $teamId, ?User $actor): void
    {
        $exists = CollectorTarget::where('billing_period_id', $period->id)->where('user_id', $userId)
            ->where('team_id', $userId ? null : $teamId)->exists();
        if ($exists) {
            return;
        }

        $target = $this->targetFor($period, null, $userId ? $teamId : null);
        CollectorTarget::create([
            'billing_period_id' => $period->id,
            'user_id' => $userId,
            'team_id' => $userId ? null : $teamId,
            'target_1' => $target['target_1'],
            'target_2' => $target['target_2'],
            'is_custom' => false,
            'created_by' => $actor?->id,
        ]);
    }

    /** Jumlah per penugasan (untuk satu petugas). */
    private function sumAssignments(Collection $assignments): array
    {
        $stats = $assignments->map(fn ($a) => $this->assignmentStats($a) + ['active' => $a->isActive()]);

        return $this->totals(
            $stats->sum('responsibility'),
            $stats->sum('collected'),
            $stats->sum('pending'),
            $stats->where('active', true)->sum('outstanding'),
            $stats->sum('other_channels'),
            $assignments->count()
        );
    }

    /** Jumlah kelompok: tanggung jawab dihitung sekali per customer (penugasan pertamanya). */
    private function sumDistinct(Collection $assignments): array
    {
        $stats = $assignments->map(fn ($a) => ['a' => $a] + $this->assignmentStats($a));
        $first = $stats->groupBy(fn ($s) => $s['a']->customer_id)->map(fn ($g) => $g->sortBy(fn ($s) => $s['a']->assigned_at)->first());
        $latest = $stats->groupBy(fn ($s) => $s['a']->customer_id)->map(fn ($g) => $g->sortBy(fn ($s) => $s['a']->assigned_at)->last());

        return $this->totals(
            $first->sum('responsibility'),
            $stats->sum('collected'),
            $stats->sum('pending'),
            $latest->filter(fn ($s) => $s['a']->isActive())->sum('outstanding'),
            $stats->sum('other_channels'),
            $first->count()
        );
    }

    private function totals(float $responsibility, float $collected, float $pending, float $outstanding, float $other, int $count): array
    {
        $responsibility = round($responsibility, 2);
        $collected = round($collected, 2);

        return [
            'assignments' => $count,
            'responsibility' => $responsibility,
            'collected' => $collected,
            'pending' => round($pending, 2),
            'outstanding' => round($outstanding, 2),
            'other_channels' => round($other, 2),
            'percentage' => $responsibility > 0 ? round($collected / $responsibility * 100, 2) : null,
        ];
    }

    /** @param  array{target_1: float, target_2: float, source: string}  $target */
    private function targetLevels(float $responsibility, float $collected, array $target): array
    {
        $levels = ['source' => $target['source']];
        foreach (['target_1', 'target_2'] as $key) {
            $required = (float) ceil(round($responsibility * $target[$key] / 100, 2));
            $levels[$key] = [
                'percentage' => $target[$key],
                'required_amount' => $required,
                'achieved' => $responsibility > 0 ? $collected >= $required : true,
                'shortfall' => max(0, round($required - $collected, 2)),
            ];
        }

        return $levels;
    }
}
