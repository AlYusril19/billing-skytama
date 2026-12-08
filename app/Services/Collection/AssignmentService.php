<?php

namespace App\Services\Collection;

use App\Events\NotificationCenter\ActivityOccurred;
use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\CollectionAssignment;
use App\Models\CollectionVillagePic;
use App\Models\Collector;
use App\Models\Customer;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Penugasan penagihan kolektif.
 *
 * Aturan:
 * - Cakupan tugas periode P = billing customer yang belum lunas dari periode P
 *   dan periode sebelumnya (tunggakan).
 * - Satu customer hanya punya satu penugasan aktif per periode. Saat customer
 *   masuk daftar periode yang lebih baru, penugasan aktif periode lama ditutup
 *   (next_period) agar tidak ada dua tugas untuk billing yang sama.
 * - Penentuan petugas: penugasan individual (override) > PIC desa > kosong.
 * - Tidak ada yang dihapus. Pindah petugas / ganti PIC = tutup baris lama + buat baris baru,
 *   sehingga riwayat & pencapaian lama tidak berubah.
 */
class AssignmentService
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * Billing belum lunas milik customer yang masuk cakupan periode (periode ini + tunggakan).
     *
     * @return Collection<int, Billing>
     */
    public function scopedBillings(int $customerId, BillingPeriod $period): Collection
    {
        return Billing::query()
            ->select('billings.*')
            ->withSum('payments', 'amount')
            ->join('billing_periods', 'billing_periods.id', '=', 'billings.billing_period_id')
            ->where('billings.customer_id', $customerId)
            ->where('billings.status', Billing::STATUS_UNPAID)
            ->where('billing_periods.start_date', '<=', $period->start_date)
            ->orderBy('billing_periods.start_date')
            ->get()
            ->filter(fn (Billing $b) => $b->outstandingAmount() > 0)
            ->values();
    }

    /** Customer yang punya kewajiban pada cakupan periode. */
    public function candidateCustomerIds(BillingPeriod $period): Collection
    {
        return Billing::query()
            ->join('billing_periods', 'billing_periods.id', '=', 'billings.billing_period_id')
            ->join('customers', 'customers.id', '=', 'billings.customer_id')
            ->where('customers.is_mitra', false) // invoice mitra reseller ditagih admin, bukan petugas kolektif
            ->where('billings.status', Billing::STATUS_UNPAID)
            ->where('billing_periods.start_date', '<=', $period->start_date)
            ->distinct()
            ->pluck('billings.customer_id');
    }

    /**
     * Buat daftar penagihan periode: setiap customer yang punya kewajiban dan belum
     * ada di daftar diberi penugasan (PIC desa bila ada, selain itu "belum ada petugas").
     *
     * @return array{created: int, skipped: int, unassigned: int}
     */
    public function generate(BillingPeriod $period, User $actor): array
    {
        $created = $skipped = $unassigned = 0;
        $perCollector = [];
        $listed = CollectionAssignment::where('billing_period_id', $period->id)
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('end_reason', 'excluded'))
            ->pluck('customer_id')->flip();

        foreach ($this->candidateCustomerIds($period) as $customerId) {
            if ($listed->has($customerId)) {
                $skipped++;

                continue;
            }

            $customer = Customer::find($customerId);
            if (! $customer) {
                $skipped++;

                continue;
            }

            // Penugasan darurat periode lalu TIDAK dibawa: periode baru selalu kembali ke PIC desa.
            $pic = $this->activePic(CollectionVillagePic::keyFor($customer->village));
            $assignment = $pic
                ? $this->open($period, $customer, $pic->collector_user_id, CollectionAssignment::SOURCE_VILLAGE, null, $actor)
                : $this->open($period, $customer, null, CollectionAssignment::SOURCE_UNASSIGNED, null, $actor);

            if ($assignment) {
                $created++;
                $assignment->collector_user_id === null && $unassigned++;
                $assignment->collector_user_id && ($perCollector[$assignment->collector_user_id] = ($perCollector[$assignment->collector_user_id] ?? 0) + 1);
            } else {
                $skipped++;
            }
        }

        app(CollectionPerformanceService::class)->ensureSnapshots($period, $actor);

        $this->audit->record('collection.list_generated', 'collection', $period, null,
            compact('created', 'skipped', 'unassigned'), 'Daftar penagihan '.$period->code);

        foreach ($perCollector as $userId => $count) {
            $this->notifyCollector((int) $userId, 'collection.assigned', $count.' pelanggan ditugaskan (periode '.$period->code.')',
                'Daftar penagihan periode '.$period->code.' sudah dibuat. Buka app lalu sinkronkan untuk mengunduh tugas.', $actor, 'high');
        }

        return compact('created', 'skipped', 'unassigned');
    }

    /**
     * Tugaskan / pindahkan customer ke petugas pada SATU periode.
     *
     * - Ke PIC desa customer → sumber "PIC desa" (kembali ke pemilik tetap).
     * - Ke petugas lain       → penugasan darurat: hanya berlaku di periode ini; daftar
     *   periode berikutnya otomatis kembali ke PIC desa.
     *
     * @param  list<int>  $customerIds
     * @return array{assigned: int, skipped: list<string>}
     */
    public function assign(BillingPeriod $period, array $customerIds, int $collectorUserId, ?string $notes, User $actor): array
    {
        $this->ensureActiveCollector($collectorUserId);
        $assigned = 0;
        $skipped = [];
        $names = [];
        $movedFrom = [];

        foreach (Customer::whereIn('id', $customerIds)->get() as $customer) {
            $current = CollectionAssignment::active()->where('billing_period_id', $period->id)->where('customer_id', $customer->id)->first();
            $previousCollector = $current?->collector_user_id;

            if ($current && $current->collector_user_id === $collectorUserId) {
                $skipped[] = $customer->name.' (sudah ditugaskan ke petugas ini)';

                continue;
            }

            $isPic = $this->activePic(CollectionVillagePic::keyFor($customer->village))?->collector_user_id === $collectorUserId;
            $assignment = $this->open($period, $customer, $collectorUserId,
                $isPic ? CollectionAssignment::SOURCE_VILLAGE : CollectionAssignment::SOURCE_INDIVIDUAL, $notes, $actor, 'reassigned');
            if ($assignment) {
                $assigned++;
                $names[] = $customer->name;
                if ($previousCollector && $previousCollector !== $collectorUserId) {
                    $movedFrom[$previousCollector][] = $customer->name;
                }
            } else {
                $skipped[] = $customer->name.' (tidak ada tagihan yang perlu ditagih)';
            }
        }

        if ($assigned > 0) {
            $this->notifyCollector($collectorUserId, 'collection.assigned',
                $assigned === 1 ? 'Tugas baru: '.$names[0] : $assigned.' pelanggan baru ditugaskan',
                'Periode '.$period->code.': '.Str::limit(implode(', ', $names), 300).($notes ? '. Catatan: '.$notes : '').'. Sinkronkan app untuk mengunduh tugas.',
                $actor, 'high');
        }
        foreach ($movedFrom as $userId => $moved) {
            $this->notifyCollector((int) $userId, 'collection.unassigned', count($moved).' pelanggan dipindahkan dari tugas Anda',
                'Periode '.$period->code.': '.Str::limit(implode(', ', $moved), 300).'. Catatan baru untuk pelanggan ini akan masuk pemeriksaan admin.', $actor);
        }

        return ['assigned' => $assigned, 'skipped' => $skipped];
    }

    /** Pindahkan satu penugasan aktif ke petugas lain. */
    public function move(CollectionAssignment $assignment, int $collectorUserId, ?string $notes, User $actor): CollectionAssignment
    {
        if (! $assignment->isActive()) {
            throw new DomainException('Penugasan ini sudah tidak aktif.');
        }
        if ($assignment->collector_user_id === $collectorUserId) {
            throw new DomainException('Pelanggan sudah ditugaskan ke petugas tersebut.');
        }

        $result = $this->assign($assignment->period, [$assignment->customer_id], $collectorUserId, $notes, $actor);
        if ($result['assigned'] === 0) {
            throw new DomainException('Pelanggan tidak dapat dipindahkan: '.implode(', ', $result['skipped']));
        }

        return CollectionAssignment::active()->where('billing_period_id', $assignment->billing_period_id)->where('customer_id', $assignment->customer_id)->firstOrFail();
    }

    /** Keluarkan customer dari daftar periode (tidak ditagih kolektif). */
    public function exclude(CollectionAssignment $assignment, ?string $notes, User $actor): void
    {
        if (! $assignment->isActive()) {
            throw new DomainException('Penugasan ini sudah tidak aktif.');
        }

        $this->close($assignment, 'excluded', $actor, $notes);
    }

    /**
     * Tetapkan satu petugas sebagai PIC untuk satu atau beberapa desa.
     * Penugasan aktif yang bersumber dari desa (atau belum ada petugas) ikut pindah;
     * penugasan individual tidak berubah.
     *
     * @param  list<string>  $villages  nama desa seperti tertulis di data customer
     * @return array{villages: int, moved: int}
     */
    public function setVillagePic(array $villages, int $collectorUserId, ?string $notes, User $actor): array
    {
        $this->ensureActiveCollector($collectorUserId);
        $changed = $moved = 0;
        $named = [];
        $replaced = [];

        foreach ($villages as $village) {
            $key = CollectionVillagePic::keyFor($village);
            if ($key === null) {
                continue;
            }

            $moved += DB::transaction(function () use ($key, $village, $collectorUserId, $notes, $actor, &$changed, &$named, &$replaced) {
                $current = CollectionVillagePic::where('village_key', $key)->whereNull('ended_at')->lockForUpdate()->first();
                if ($current?->collector_user_id === $collectorUserId) {
                    return 0;
                }
                $named[] = trim($village);
                if ($current?->collector_user_id) {
                    $replaced[$current->collector_user_id][] = trim($village);
                }

                $current?->update(['ended_at' => now(), 'ended_by' => $actor->id]);
                CollectionVillagePic::create([
                    'village_key' => $key,
                    'village_name' => trim($village),
                    'collector_user_id' => $collectorUserId,
                    'started_at' => now(),
                    'notes' => $notes,
                    'assigned_by' => $actor->id,
                ]);
                $changed++;

                return $this->applyVillagePic($key, $collectorUserId, $actor)
                    + $this->claimVillageCustomers($key, $collectorUserId, $actor);
            });
        }

        if ($changed > 0) {
            $this->notifyCollector($collectorUserId, 'collection.village_pic', 'Anda PIC desa '.Str::limit(implode(', ', $named), 100),
                'Pelanggan di desa ini menjadi tugas tetap Anda'.($moved ? ' ('.$moved.' tugas aktif dipindahkan ke Anda)' : '').'. Sinkronkan app untuk mengunduh tugas.',
                $actor, 'high');
        }
        foreach ($replaced as $userId => $vill) {
            $this->notifyCollector((int) $userId, 'collection.village_pic_ended', 'PIC desa '.Str::limit(implode(', ', $vill), 100).' dialihkan',
                'Desa ini sekarang dipegang petugas lain. Tugas di desa tersebut dipindahkan.', $actor);
        }

        return ['villages' => $changed, 'moved' => $moved];
    }

    /** Akhiri PIC desa; penugasan desa yang masih aktif menjadi "belum ada petugas". */
    public function endVillagePic(CollectionVillagePic $pic, User $actor): int
    {
        if ($pic->ended_at !== null) {
            throw new DomainException('PIC desa ini sudah tidak aktif.');
        }

        return DB::transaction(function () use ($pic, $actor) {
            $pic->update(['ended_at' => now(), 'ended_by' => $actor->id]);

            return $this->applyVillagePic($pic->village_key, null, $actor);
        });
    }

    public function activePic(?string $villageKey): ?CollectionVillagePic
    {
        return $villageKey === null ? null : CollectionVillagePic::where('village_key', $villageKey)->whereNull('ended_at')->first();
    }

    /**
     * Daftar desa dari data customer (dinormalisasi) + jumlah customer + PIC aktif.
     *
     * @return Collection<int, array{key: string, name: string, customers: int, pic: ?CollectionVillagePic}>
     */
    public function villages(): Collection
    {
        $pics = CollectionVillagePic::with('collector:id,name')->whereNull('ended_at')->get()->keyBy('village_key');

        return Customer::query()->whereNotNull('village')->pluck('village')
            ->groupBy(fn ($v) => CollectionVillagePic::keyFor($v))
            ->filter(fn ($group, $key) => $key !== '')
            ->map(fn ($group, $key) => [
                'key' => $key,
                'name' => $group->countBy()->sortDesc()->keys()->first(), // ejaan yang paling banyak dipakai
                'customers' => $group->count(),
                'pic' => $pics->get($key),
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /** @return Collection<int, User> */
    public function activeCollectors(): Collection
    {
        return User::active()->whereIn('id', Collector::where('is_active', true)->pluck('user_id'))->orderBy('name')->get(['id', 'name', 'role', 'status'])
            ->reject(fn (User $u) => CollectorService::ineligibleReason($u) !== null)->values();
    }

    /**
     * Pastikan semua PIC desa aktif memegang seluruh pelanggan desanya di periode
     * berjalan (mis. untuk PIC yang ditetapkan sebelum aturan ini ada).
     *
     * @return int jumlah penugasan baru / dipindahkan
     */
    public function syncVillagePics(User $actor): int
    {
        return CollectionVillagePic::whereNull('ended_at')->get()->sum(fn (CollectionVillagePic $pic) => DB::transaction(
            fn () => $this->applyVillagePic($pic->village_key, $pic->collector_user_id, $actor)
                + $this->claimVillageCustomers($pic->village_key, $pic->collector_user_id, $actor)
        ));
    }

    /**
     * Lepaskan semua tanggung jawab petugas: PIC desanya diakhiri dan penugasan aktifnya
     * menjadi "belum ada petugas" (riwayat lama tetap). Setoran tidak diubah.
     *
     * @return array{pics: int, released: int}
     */
    public function release(int $collectorUserId, User $actor): array
    {
        $pics = 0;
        foreach (CollectionVillagePic::whereNull('ended_at')->where('collector_user_id', $collectorUserId)->get() as $pic) {
            $this->endVillagePic($pic, $actor);
            $pics++;
        }

        $released = 0;
        CollectionAssignment::active()->where('collector_user_id', $collectorUserId)->with('period', 'customer')->get()
            ->each(function (CollectionAssignment $a) use ($actor, &$released) {
                DB::transaction(function () use ($a, $actor, &$released) {
                    $this->close($a, 'reassigned', $actor, 'Petugas dilepas dari tugas kolektif');
                    $released++;
                    $this->open($a->period, $a->customer, null, CollectionAssignment::SOURCE_UNASSIGNED, null, $actor);
                });
            });

        if ($pics > 0 || $released > 0) {
            $this->notifyCollector($collectorUserId, 'collection.released', 'Tugas kolektif Anda dilepas',
                $released.' penugasan aktif & '.$pics.' PIC desa dilepas oleh admin. Kirim semua catatan yang belum tersinkron.', $actor);
        }

        return ['pics' => $pics, 'released' => $released];
    }

    /**
     * Notifikasi ke petugas (Pusat Notifikasi web + HP lewat APK). Satu notifikasi per aksi admin,
     * bukan per pelanggan.
     */
    private function notifyCollector(int $userId, string $type, string $title, string $body, User $actor, string $priority = 'normal'): void
    {
        ActivityOccurred::dispatch([$userId], [
            'category' => 'activity',
            'type' => $type,
            'module' => 'collection',
            'priority' => $priority,
            'title' => $title,
            'body' => $body,
            'url' => route('collection.my.index'),
            'actor_id' => $actor->id,
            'actor_name' => $actor->name,
            'dedupe_key' => $type.':'.Str::uuid(),
        ]);
    }

    /**
     * Periode penagihan berjalan: periode terbaru yang sudah punya tagihan.
     */
    public function currentPeriod(): ?BillingPeriod
    {
        return BillingPeriod::whereHas('billings')->orderByDesc('start_date')->first();
    }

    // ── internal ──

    /**
     * Semua pelanggan desa yang punya kewajiban di periode berjalan dan BELUM ada di
     * daftar periode itu menjadi tanggung jawab PIC (penugasan darurat & yang
     * dikeluarkan admin tidak diubah).
     */
    private function claimVillageCustomers(string $villageKey, int $collectorUserId, User $actor): int
    {
        $period = $this->currentPeriod();
        if (! $period) {
            return 0;
        }

        $listed = CollectionAssignment::where('billing_period_id', $period->id)
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('end_reason', 'excluded'))
            ->pluck('customer_id');

        $added = 0;
        Customer::whereIn('id', $this->candidateCustomerIds($period)->diff($listed))
            ->whereNotNull('village')->get()
            ->filter(fn (Customer $c) => CollectionVillagePic::keyFor($c->village) === $villageKey)
            ->each(function (Customer $customer) use ($period, $collectorUserId, $actor, &$added) {
                $this->open($period, $customer, $collectorUserId, CollectionAssignment::SOURCE_VILLAGE, null, $actor) && $added++;
            });

        if ($added > 0) {
            app(CollectionPerformanceService::class)->ensureSnapshots($period, $actor);
        }

        return $added;
    }

    private function applyVillagePic(string $villageKey, ?int $collectorUserId, User $actor): int
    {
        $moved = 0;
        $targets = CollectionAssignment::active()
            ->where('village_key', $villageKey)
            ->whereIn('source', [CollectionAssignment::SOURCE_VILLAGE, CollectionAssignment::SOURCE_UNASSIGNED])
            ->with('period', 'customer')
            ->get();

        foreach ($targets as $assignment) {
            if ($assignment->collector_user_id === $collectorUserId) {
                continue;
            }
            $new = $this->open($assignment->period, $assignment->customer,
                $collectorUserId,
                $collectorUserId ? CollectionAssignment::SOURCE_VILLAGE : CollectionAssignment::SOURCE_UNASSIGNED,
                null, $actor, 'village_pic_changed');
            $new && $moved++;
        }

        return $moved;
    }

    /**
     * Buka penugasan baru (snapshot billing & nominal saat ini). Penugasan aktif
     * sebelumnya pada periode yang sama ditutup dengan $endReason; penugasan aktif
     * di periode lama ditutup sebagai next_period. null bila tidak ada tagihan.
     */
    private function open(BillingPeriod $period, Customer $customer, ?int $collectorUserId, string $source, ?string $notes, User $actor, string $endReason = 'reassigned'): ?CollectionAssignment
    {
        return DB::transaction(function () use ($period, $customer, $collectorUserId, $source, $notes, $actor, $endReason) {
            // Kunci baris customer: dua admin yang menugaskan bersamaan tidak menghasilkan dua PIC aktif.
            Customer::withTrashed()->whereKey($customer->id)->lockForUpdate()->first();

            $billings = $this->scopedBillings($customer->id, $period);
            if ($billings->isEmpty()) {
                return null;
            }

            $current = CollectionAssignment::active()->where('billing_period_id', $period->id)->where('customer_id', $customer->id)->first();
            if ($current) {
                $this->close($current, $endReason, $actor);
            }

            // Periode lama yang masih aktif untuk customer ini → ditutup (tagihannya ikut ke periode baru).
            CollectionAssignment::active()
                ->where('customer_id', $customer->id)
                ->whereHas('period', fn ($q) => $q->where('start_date', '<', $period->start_date))
                ->get()
                ->each(fn (CollectionAssignment $old) => $this->close($old, 'next_period', $actor));

            $collector = $collectorUserId ? Collector::where('user_id', $collectorUserId)->first() : null;
            $assignment = CollectionAssignment::create([
                'billing_period_id' => $period->id,
                'customer_id' => $customer->id,
                'customer_service_id' => $billings->last()->customer_service_id,
                'collector_user_id' => $collectorUserId,
                'team_id' => $collector?->team_id,
                'source' => $source,
                'village_key' => CollectionVillagePic::keyFor($customer->village),
                'village_name' => $customer->village ? trim($customer->village) : null,
                'responsibility_amount' => round($billings->sum(fn (Billing $b) => $b->outstandingAmount()), 2),
                'last_visit_status' => $current?->last_visit_status ?? 'not_visited',
                'last_visit_at' => $current?->last_visit_at,
                'assigned_at' => now(),
                'notes' => $notes,
                'assigned_by' => $actor->id,
            ]);

            $assignment->billings()->attach($billings->mapWithKeys(fn (Billing $b) => [$b->id => ['outstanding_snapshot' => $b->outstandingAmount()]])->all());

            return $assignment;
        });
    }

    private function close(CollectionAssignment $assignment, string $reason, User $actor, ?string $notes = null): void
    {
        $assignment->update(array_filter([
            'ended_at' => now(),
            'end_reason' => $reason,
            'ended_by' => $actor->id,
            'notes' => $notes ? trim(($assignment->notes ? $assignment->notes.' | ' : '').$notes) : null,
        ], fn ($v) => $v !== null));
    }

    private function ensureActiveCollector(int $userId): void
    {
        if (! Collector::where('user_id', $userId)->where('is_active', true)->exists()) {
            throw new DomainException('User tersebut bukan petugas kolektif yang aktif.');
        }
        if ($reason = CollectorService::ineligibleReason(User::findOrFail($userId))) {
            throw new DomainException($reason);
        }
    }
}
