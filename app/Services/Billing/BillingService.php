<?php

namespace App\Services\Billing;

use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\CustomerService;
use App\Models\NetworkAction;
use App\Services\Audit\AuditLogger;
use App\Services\Compensation\CompensationService;
use App\Services\Configuration\ConfigurationService;
use App\Services\CustomerService\PackageChangeService;
use App\Services\Deposit\DepositService;
use App\Services\Network\NetworkActionService;
use App\Services\Notification\BillingNotifier;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class BillingService
{
    public function __construct(
        private ConfigurationService $configurationService,
        private BillingNotifier $notifier,
        private AuditLogger $audit,
    ) {}

    public const MODE_GLOBAL = 'global';

    public const MODE_PER_SERVICE = 'per_service';

    /**
     * Generate billing untuk satu periode (manual maupun otomatis).
     *
     * Aman dijalankan berulang: hanya layanan aktif yang BELUM punya billing
     * di periode ini yang dibuatkan tagihan, sehingga layanan yang baru aktif
     * setelah generate pertama ikut tertagih pada run berikutnya.
     * Periode dikunci (lockForUpdate) agar dua proses tidak membuat nomor
     * invoice / billing ganda.
     *
     * @return int jumlah billing baru
     *
     * @throws \DomainException periode sudah ditutup
     */
    public function generate(BillingPeriod $period, ?int $userId = null): int
    {
        $userId ??= Auth::id();
        $createdIds = [];

        $count = DB::transaction(function () use ($period, $userId, &$createdIds) {

            /** @var BillingPeriod $locked */
            $locked = BillingPeriod::query()
                ->whereKey($period->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === 'closed') {
                throw new \DomainException('Periode billing sudah ditutup dan tidak dapat digenerate.');
            }

            $mode = $this->billingMode();
            $prefix = $this->invoicePrefix();
            $sequence = $this->lastInvoiceSequence($locked);
            $count = 0;

            foreach ($this->billableServices($locked) as $service) {

                $plan = $this->planFor($locked, $service);

                if ($plan === null) {
                    continue; // aktif setelah siklus periode ini berakhir
                }

                $createdIds[] = $this->createBilling(
                    $locked,
                    $service,
                    $this->formatInvoiceNumber($prefix, $locked, ++$sequence),
                    $this->dueDateFor($locked, $service, $mode),
                    $userId,
                    $plan
                );

                $count++;
            }

            $locked->update([
                'status' => 'generated',
                'generated_at' => $locked->generated_at ?? now(),
                'updated_by' => $userId ?? $locked->updated_by,
            ]);

            $period->setRawAttributes($locked->getAttributes(), true);

            return $count;
        });

        $this->audit->record('billing.generated', 'billing', $period, null, [
            'created' => $count,
            'status' => $period->status,
        ], $period->code, ['billing_ids' => array_slice($createdIds, 0, 500)]);

        // Snapshot target penagihan periode ini (perubahan target global berikutnya
        // tidak mengubah periode yang sudah digenerate).
        app(CollectionTargetService::class)->ensureSnapshot($period, $userId);

        // Kompensasi yang menunggu & saldo deposit langsung memotong / membayar tagihan baru.
        $this->settleNewBillings($createdIds, $userId);

        // Notifikasi diantrikan setelah commit; kegagalannya tidak membatalkan generate.
        if ($createdIds !== []) {
            rescue(fn () => $this->notifier->invoicesIssued($createdIds));
            rescue(fn () => $this->notifier->generateSummary($period, $count));
        }

        return $count;
    }

    /** Jumlah layanan yang akan ditagih bila generate dijalankan sekarang. */
    public function countBillableServices(BillingPeriod $period): int
    {
        return $this->billableServicesQuery($period)->count();
    }

    public function billingMode(): string
    {
        $mode = (string) $this->configurationService->get('billing_mode', self::MODE_GLOBAL);

        return $mode === self::MODE_PER_SERVICE ? self::MODE_PER_SERVICE : self::MODE_GLOBAL;
    }

    /**
     * Jatuh tempo = tanggal tagihan + konfigurasi due_after_days (bawaan 0). Tanggal tagihan:
     * - global      : tanggal billing periode (billing_date).
     * - per_service : tanggal penagihan layanan (billing_day) pada bulan periode,
     *                 dibatasi akhir bulan; tanpa billing_day → billing_date periode.
     * Hanya menentukan kapan tagihan dihitung telat; nominal & siklus tidak memakai nilai ini.
     */
    public function dueDateFor(BillingPeriod $period, CustomerService $service, ?string $mode = null): Carbon
    {
        $mode ??= $this->billingMode();

        if ($mode === self::MODE_PER_SERVICE && $service->billing_day) {
            $month = Carbon::create($period->year, $period->month, 1);
            $billingDate = $month->day(min((int) $service->billing_day, $month->daysInMonth));
        } else {
            $billingDate = $period->billing_date->copy();
        }

        return $billingDate->addDays($this->dueAfterDays());
    }

    /**
     * Konfigurasi due_after_days berubah: geser jatuh tempo semua tagihan yang belum lunas sebesar selisihnya
     * (mis. 0 → 10 = mundur 10 hari), supaya aturan baru langsung berlaku. Tagihan lunas / dibatalkan,
     * tagihan akhir pemakaian, dan saldo awal tidak diubah. Nominal tidak berubah.
     *
     * @return int jumlah tagihan yang digeser
     */
    public function shiftUnpaidDueDates(int $fromDays, int $toDays): int
    {
        $delta = $toDays - $fromDays;
        if ($delta === 0) {
            return 0;
        }

        $count = 0;
        DB::transaction(function () use ($delta, &$count) {
            Billing::query()
                ->where('status', Billing::STATUS_UNPAID)
                ->whereNotIn('billing_type', [Billing::TYPE_FINAL, Billing::TYPE_OPENING])
                ->whereNotNull('due_date')
                ->select(['id', 'due_date'])
                ->chunkById(500, function ($billings) use ($delta, &$count) {
                    foreach ($billings as $billing) {
                        Billing::whereKey($billing->id)->update([
                            'due_date' => $billing->due_date->copy()->addDays($delta)->toDateString(),
                        ]);
                        $count++;
                    }
                });
        });

        if ($count > 0) {
            $this->audit->record(
                'billing.due_dates_shifted', 'billing', null,
                ['due_after_days' => $fromDays], ['due_after_days' => $toDays],
                "Jatuh tempo {$count} tagihan belum lunas digeser ".($delta > 0 ? '+' : '').$delta.' hari',
                ['shifted' => $count, 'delta_days' => $delta],
            );
        }

        return $count;
    }

    /** Jumlah hari dari tanggal tagihan sampai jatuh tempo (konfigurasi due_after_days, 0–28). */
    public function dueAfterDays(): int
    {
        return max(0, min(28, (int) $this->configurationService->get('due_after_days', 0)));
    }

    /**
     * Layanan yang ditagih: status aktif, customer tidak diarsipkan, mulai
     * ditagih (billing_start_date) paling lambat akhir periode, dan belum
     * punya billing di periode ini (termasuk billing yang sudah dihapus).
     */
    private function billableServicesQuery(BillingPeriod $period)
    {
        return CustomerService::query()
            ->where('status', CustomerService::STATUS_ACTIVE)
            ->mitra(false) // mitra reseller ditagih manual per bulan (menu Mitra Reseller)
            ->whereHas('customer')
            ->where(fn ($q) => $q
                ->whereNull('billing_start_date')
                ->orWhereDate('billing_start_date', '<=', $period->end_date))
            ->whereDoesntHave('billings', fn ($q) => $q
                ->withTrashed()
                ->where('billing_period_id', $period->id));
    }

    private function billableServices(BillingPeriod $period)
    {
        return $this->billableServicesQuery($period)
            ->with(['customer', 'package'])
            ->orderBy('id')
            ->get();
    }

    private function invoicePrefix(): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $this->configurationService->get('invoice_prefix', 'INV')));

        return $prefix !== '' ? $prefix : 'INV';
    }

    private function lastInvoiceSequence(BillingPeriod $period): int
    {
        $last = Billing::withTrashed()
            ->where('billing_period_id', $period->id)
            ->orderByDesc('id')
            ->value('invoice_number');

        return $last ? (int) substr($last, -5) : 0;
    }

    private function formatInvoiceNumber(string $prefix, BillingPeriod $period, int $sequence): string
    {
        return sprintf('%s%02d%02d%05d', $prefix, $period->year % 100, $period->month, $sequence);
    }

    /**
     * Rencana tagihan satu layanan di satu periode: siklus penuh, atau prorata
     * dari tanggal aktivasi bila prorata aktif dan layanan mulai di tengah siklus.
     * $from diisi untuk tagihan restore (prorata dari tanggal restore).
     *
     * @return array{type: string, snapshot: array<string, mixed>}|null null = tidak ada hari layanan di siklus ini
     */
    public function planFor(BillingPeriod $period, CustomerService $service, ?string $from = null, ?string $type = null, ?string $until = null): ?array
    {
        $cycles = app(BillingCycleService::class);
        // Bayar di akhir: periode Desember menagih pemakaian siklus November.
        $cycle = $cycles->usageCycleForPeriod($period, $service);
        $start = $cycle['start']->copy();
        $end = $cycle['end']->copy();
        $reason = $service->isPostpaid() ? 'Tagihan pemakaian bulanan' : 'Tagihan bulanan';
        // Bayar di akhir selalu ditagih sesuai hari pemakaian.
        $prorate = $cycles->prorateEnabled() || $service->isPostpaid();

        if ($from !== null) {
            $start = Carbon::parse($from)->startOfDay()->max($cycle['start']);
            $reason = $type === Billing::TYPE_RESTORE ? 'Prorata restore setelah suspend' : 'Prorata aktivasi';
        } elseif ($prorate && $service->activation_date && $service->activation_date->gt($cycle['start'])) {
            $start = $service->activation_date->copy()->startOfDay();
            $reason = 'Prorata aktivasi';
        }

        if ($until !== null) {
            $end = Carbon::parse($until)->startOfDay()->min($cycle['end']);
            $reason = 'Pemakaian s/d '.$end->format('d/m/Y');
        }

        if ($start->gt($end)) {
            return null;
        }

        // Harga per tanggal: downgrade terjadwal & upgrade di tengah siklus.
        $pricing = app(PackageChangeService::class)->pricingFor($service, $cycle);

        $snapshot = $cycles->snapshot(
            $pricing['price'],
            $cycle,
            [[$start->toDateString(), $end->toDateString()]],
            $reason,
            $pricing['changes']
        );

        return [
            'type' => $type === Billing::TYPE_FINAL
                ? Billing::TYPE_FINAL
                : ($snapshot['prorated'] ? ($type ?? Billing::TYPE_PRORATE) : Billing::TYPE_REGULAR),
            'snapshot' => $snapshot,
            'package_name' => $pricing['package_name'],
            'price_breakdown' => $pricing['breakdown'] ?? null,
            'due_date' => $type === Billing::TYPE_FINAL ? today()->toDateString() : null,
        ];
    }

    /** Jatuh tempo akhir satu rencana tagihan ($dueDate = hasil dueDateFor()). */
    public function dueDateForPlan(Carbon $dueDate, array $plan): Carbon
    {
        // Tagihan akhir (bayar di akhir, suspend / putus): jatuh tempo hari itu.
        if (! empty($plan['due_date'])) {
            return Carbon::parse($plan['due_date']);
        }

        // Tagihan prorata tidak boleh jatuh tempo sebelum layanan mulai: layanan yang mulai setelah
        // tanggal tagihan jatuh tempo di hari pertamanya + tenggang due_after_days yang sama.
        $firstDay = Carbon::parse($plan['snapshot']['segments'][0][0]);
        $grace = $this->dueAfterDays();

        return $firstDay->gt($dueDate->copy()->subDays($grace)) ? $firstDay->copy()->addDays($grace) : $dueDate;
    }

    /**
     * Tagihan baru untuk siklus yang terlewat setelah salah input layanan dikoreksi. Dipanggil di dalam transaksi
     * BillingCorrectionService; kompensasi, saldo & notifikasi diurus pemanggil.
     *
     * @return int|null ID tagihan; null = periode itu ternyata sudah punya tagihan layanan ini
     */
    public function createCorrected(BillingPeriod $period, CustomerService $service, array $plan, int $userId): ?int
    {
        $locked = BillingPeriod::query()->whereKey($period->getKey())->lockForUpdate()->firstOrFail();
        if (Billing::withTrashed()->where('billing_period_id', $locked->id)->where('customer_service_id', $service->id)->exists()) {
            return null;
        }

        return $this->createBilling(
            $locked,
            $service,
            $this->formatInvoiceNumber($this->invoicePrefix(), $locked, $this->lastInvoiceSequence($locked) + 1),
            $this->dueDateFor($locked, $service),
            $userId,
            $plan
        );
    }

    private function createBilling(
        BillingPeriod $period,
        CustomerService $service,
        string $invoiceNumber,
        Carbon $dueDate,
        ?int $userId,
        array $plan
    ): int {
        $snapshot = $plan['snapshot'];
        $dueDate = $this->dueDateForPlan($dueDate, $plan);

        return Billing::create([
            'billing_period_id' => $period->id,
            'customer_id' => $service->customer_id,
            'customer_service_id' => $service->id,
            'invoice_number' => $invoiceNumber,
            'billing_type' => $plan['type'],
            'billing_term' => $service->billing_term ?: CustomerService::TERM_PREPAID,
            'customer_name' => $service->customer->name,
            'service_number' => $service->service_number,
            'package_name' => $plan['package_name'] ?? $service->package->name,
            'period_start' => $snapshot['cycle_start'],
            'period_end' => $snapshot['cycle_end'],
            'period_days' => $snapshot['period_days'],
            'billed_days' => $snapshot['billed_days'],
            'monthly_price' => $snapshot['price'],
            'subscription_amount' => $snapshot['amount'],
            'prorate_snapshot' => $snapshot,
            'price_breakdown' => $plan['price_breakdown'] ?? null,
            'installation_fee' => 0,
            'discount' => 0,
            'tax' => 0,
            'total_amount' => $snapshot['amount'],
            'due_date' => $dueDate->toDateString(),
            'status' => Billing::STATUS_UNPAID,
            'created_by' => $userId,
            'updated_by' => $userId,
        ])->id;
    }

    /**
     * Buat satu tagihan di luar generate massal (prorata aktivasi, restore,
     * atau periode yang sudah digenerate sebelum layanan aktif).
     * Periode dikunci seperti generate agar nomor invoice tidak ganda.
     *
     * @return Billing|null null = sudah ada tagihan / tidak ada hari layanan
     *
     * @throws \DomainException periode sudah ditutup
     */
    public function billService(BillingPeriod $period, CustomerService $service, ?int $userId = null, ?string $from = null, ?string $type = null, ?string $until = null): ?Billing
    {
        if ($service->isMitra()) {
            return null; // tagihan mitra dibuat lewat billMitra()
        }

        $userId ??= Auth::id();

        $billingId = DB::transaction(function () use ($period, $service, $userId, $from, $type, $until) {
            $locked = BillingPeriod::query()->whereKey($period->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === 'closed') {
                throw new \DomainException("Periode {$locked->code} sudah ditutup; tagihan layanan {$service->service_number} tidak dapat dibuat.");
            }

            $exists = Billing::withTrashed()
                ->where('billing_period_id', $locked->id)
                ->where('customer_service_id', $service->id)
                ->exists();

            $service->loadMissing(['customer', 'package']);
            $plan = $exists ? null : $this->planFor($locked, $service, $from, $type, $until);

            if ($plan === null) {
                return null;
            }

            $id = $this->createBilling(
                $locked,
                $service,
                $this->formatInvoiceNumber($this->invoicePrefix(), $locked, $this->lastInvoiceSequence($locked) + 1),
                $this->dueDateFor($locked, $service),
                $userId,
                $plan
            );

            $billing = Billing::find($id);
            $this->audit->record('billing.prorated', 'billing', $billing, null, [
                'billing_type' => $plan['type'],
                'billed_days' => $plan['snapshot']['billed_days'],
                'period_days' => $plan['snapshot']['period_days'],
                'amount' => $plan['snapshot']['amount'],
            ], $billing->invoice_number, ['service_id' => $service->id, 'segments' => $plan['snapshot']['segments']]);

            return $id;
        });

        if ($billingId === null) {
            return null;
        }

        $this->settleNewBillings([$billingId], $userId);
        rescue(fn () => $this->notifier->invoicesIssued([$billingId]));

        return Billing::find($billingId);
    }

    /** Nama "paket" di invoice mitra. */
    public const MITRA_PACKAGE_NAME = 'Tagihan Mitra Reseller';

    /**
     * Invoice bulanan mitra reseller (bayar di akhir; rincian dari MitraInvoicing): SATU tagihan per bulan pemakaian
     * = pokok + biaya admin & BHP USO. Rincian tagihan internet (hanya informasi) dan cashback disimpan di
     * price_breakdown['internet'] / ['cashback']. Invoice periode itu yang pernah dibatalkan dipakai lagi (nomor tetap).
     *
     * @param  array{invoice: array<string, mixed>, internet: array<string, mixed>, cashback: array<string, mixed>}  $plan
     *
     * @throws \DomainException periode ditutup / sudah ada invoice aktif di periode ini
     */
    public function billMitra(BillingPeriod $period, CustomerService $service, array $plan, ?Carbon $dueDate = null, ?string $note = null, ?int $userId = null): Billing
    {
        $userId ??= Auth::id();
        $breakdown = self::mitraBreakdown($plan);

        $id = DB::transaction(function () use ($period, $service, $breakdown, $dueDate, $note, $userId) {
            $locked = BillingPeriod::query()->whereKey($period->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === 'closed') {
                throw new \DomainException("Periode {$locked->code} sudah ditutup; tagihan mitra tidak dapat dibuat.");
            }

            $existing = Billing::withTrashed()
                ->where('billing_period_id', $locked->id)
                ->where('customer_service_id', $service->id)
                ->get();
            $active = $existing->first(fn (Billing $b) => $b->trashed() || $b->status !== Billing::STATUS_CANCELLED);

            if ($active) {
                throw new \DomainException("Mitra sudah punya invoice {$active->invoice_number} di periode {$locked->code}. Ubah nominal invoice itu (selama belum dibayar).");
            }

            $service->loadMissing(['customer', 'package']);
            $due = $dueDate ?? $this->dueDateFor($locked, $service);
            if ($due->lt(today())) {
                $due = today();
            }

            $snapshot = $this->mitraSnapshot($breakdown, $note);
            $old = $existing->first();
            if ($old) {
                $old->update($this->mitraAmounts($snapshot, $breakdown, $old) + [
                    'status' => Billing::STATUS_UNPAID,
                    'due_date' => $due->toDateString(),
                    'package_name' => self::MITRA_PACKAGE_NAME,
                    'updated_by' => $userId,
                ]);

                return $old->id;
            }

            return $this->createBilling(
                $locked,
                $service,
                $this->formatInvoiceNumber($this->invoicePrefix(), $locked, $this->lastInvoiceSequence($locked) + 1),
                $due,
                $userId,
                ['type' => Billing::TYPE_REGULAR, 'snapshot' => $snapshot, 'package_name' => self::MITRA_PACKAGE_NAME, 'price_breakdown' => $breakdown]
            );
        });

        $billing = Billing::findOrFail($id);
        $this->audit->record('mitra.invoiced', 'billing', $billing, null, [
            'total' => $breakdown['total'],
            'internet_total' => $breakdown['internet']['total'],
            'cashback' => $breakdown['cashback']['amount'],
        ], $billing->invoice_number, ['service_id' => $service->id]);

        $this->settleNewBillings([$id], $userId);
        rescue(fn () => $this->notifier->invoicesIssued([$id]));

        return $billing->fresh();
    }

    /**
     * Ubah nominal invoice mitra (salah input pokok / jam gangguan): tagihan & rincian internet dihitung ulang.
     * Hanya selama invoice belum dibayar sama sekali.
     *
     * @param  array{invoice: array<string, mixed>, internet: array<string, mixed>, cashback: array<string, mixed>}  $plan
     *
     * @throws \DomainException sudah (sebagian) dibayar / bukan invoice terbuka
     */
    public function reviseMitra(Billing $billing, array $plan, ?Carbon $dueDate = null, ?string $note = null, ?int $userId = null): Billing
    {
        $userId ??= Auth::id();
        $breakdown = self::mitraBreakdown($plan);

        DB::transaction(function () use ($billing, $breakdown, $dueDate, $note, $userId) {
            $row = Billing::query()->whereKey($billing->id)->lockForUpdate()->firstOrFail();
            if ($row->status !== Billing::STATUS_UNPAID || $row->paidAmount() > 0) {
                throw new \DomainException("Invoice {$row->invoice_number} sudah dibayar / tidak terbuka; nominalnya tidak bisa diubah.");
            }

            $before = ['total' => (float) $row->total_amount, 'cashback' => (float) ($row->price_breakdown['cashback']['amount'] ?? 0)];
            $row->update($this->mitraAmounts($this->mitraSnapshot($breakdown, $note), $breakdown, $row) + array_filter([
                'due_date' => $dueDate?->toDateString(),
                'updated_by' => $userId,
            ]));

            $this->audit->record('mitra.invoice_revised', 'billing', $row, $before, [
                'total' => $breakdown['total'],
                'internet_total' => $breakdown['internet']['total'],
                'cashback' => $breakdown['cashback']['amount'],
            ], $row->invoice_number);
        });

        return $billing->fresh();
    }

    /** price_breakdown invoice mitra: tagihan (invoice 1) + rincian internet (invoice 2, informasi) + cashback. */
    private static function mitraBreakdown(array $plan): array
    {
        return $plan['invoice'] + ['internet' => $plan['internet'], 'cashback' => $plan['cashback']];
    }

    /**
     * Snapshot invoice mitra. Bayar di akhir: period_start/end = bulan PEMAKAIAN ($breakdown['month']),
     * sedangkan invoice berada di periode tagihan bulan berikutnya.
     */
    private function mitraSnapshot(array $breakdown, ?string $note): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $breakdown['month'].'-01')->startOfDay();
        $cycle = ['start' => $start, 'end' => $start->copy()->endOfMonth()->startOfDay(), 'days' => $start->daysInMonth];

        return app(BillingCycleService::class)->snapshot(
            (float) $breakdown['total'],
            $cycle,
            [[$cycle['start']->toDateString(), $cycle['end']->toDateString()]],
            'Tagihan mitra, pemakaian '.$start->translatedFormat('F Y').($note ? ' — '.$note : '')
        );
    }

    /** Kolom nominal invoice mitra dari snapshot & rincian (biaya lain di invoice tetap). */
    private function mitraAmounts(array $snapshot, array $breakdown, Billing $billing): array
    {
        return [
            'billing_type' => Billing::TYPE_REGULAR,
            'period_start' => $snapshot['cycle_start'],
            'period_end' => $snapshot['cycle_end'],
            'period_days' => $snapshot['period_days'],
            'billed_days' => $snapshot['billed_days'],
            'monthly_price' => $snapshot['price'],
            'subscription_amount' => $snapshot['amount'],
            'prorate_snapshot' => $snapshot,
            'price_breakdown' => $breakdown,
            'total_amount' => round($snapshot['amount'] + (float) $billing->installation_fee - (float) $billing->discount + (float) $billing->tax, 2),
        ];
    }

    /** Terapkan kompensasi tertunda lalu saldo deposit ke tagihan yang baru dibuat. */
    private function settleNewBillings(array $billingIds, ?int $userId): void
    {
        // Tagihan sudah tersimpan; kegagalan di sini dilaporkan tanpa membatalkan
        // generate (kompensasi / saldo dapat diterapkan ulang dari halaman billing).
        foreach ($billingIds as $id) {
            rescue(function () use ($id, $userId) {
                app(CompensationService::class)->applyPendingTo(Billing::findOrFail($id));
                app(DepositService::class)->autoAllocate(Billing::findOrFail($id), $userId);
            });
        }
    }

    /**
     * Layanan yang layak disuspend (tagihan tertua lewat >= suspend_after_days).
     * Dihitung di database oleh BillingStatsService agar tetap ringan untuk ribuan layanan.
     */
    public function getSuspensionCandidates()
    {
        $suspendAfterDays = (int) $this->configurationService->get('suspend_after_days', 15);

        return app(BillingStatsService::class)->suspensionCandidates($suspendAfterDays);
    }

    /**
     * Proses Review Suspend.
     *
     * - tolerance : simpan tanggal & catatan toleransi (tanpa efek jaringan).
     * - suspend   : layanan yang sudah dipetakan ke PPPoE → diajukan sebagai tindakan
     *               jaringan (Phase 11). Status baru berubah setelah router terverifikasi.
     *               Bila user punya network.actions.approve, tindakan langsung disetujui.
     *               Layanan belum dipetakan → hanya status Billing (perilaku lama), kecuali
     *               services.routeros.require_mapping = true (ditolak).
     *
     * @return array{processed: int, direct: int, network: int, skipped: list<string>}
     */
    public function processSuspensionReview(
        array $serviceIds,
        string $action,
        ?string $toleranceUntil = null,
        ?string $toleranceNote = null
    ): array {
        $services = CustomerService::query()
            ->with(['connection.router', 'package.catalog'])
            ->whereIn('id', $serviceIds)
            ->where('status', CustomerService::STATUS_ACTIVE)
            ->get();

        $result = ['processed' => 0, 'direct' => 0, 'network' => 0, 'skipped' => []];

        // Dedicated dikecualikan dari Review Suspend (keputusan pengguna 2026-12-08):
        // suspend / putus hanya manual lewat form layanan.
        [$dedicated, $services] = $services->partition(fn (CustomerService $s) => $s->isDedicated());
        foreach ($dedicated as $service) {
            $result['skipped'][] = "{$service->service_number}: layanan dedicated tidak diproses lewat Review Suspend.";
        }

        if ($action === 'tolerance') {
            DB::transaction(function () use ($services, $toleranceUntil, $toleranceNote, &$result) {
                foreach ($services as $service) {
                    $service->update([
                        'suspension_tolerance_until' => $toleranceUntil,
                        'suspension_tolerance_note' => $toleranceNote,
                    ]);

                    $result['processed']++;
                }
            });
        }

        if ($action === 'suspend') {
            $result = $this->suspendServices($services, $result);
        }

        if ($result['processed'] > 0) {
            $this->audit->record('billing.suspension', 'billing', null, null, array_filter([
                'action' => $action,
                'tolerance_until' => $toleranceUntil,
                'tolerance_note' => $toleranceNote,
            ], fn ($v) => $v !== null), ($action === 'suspend' ? 'Suspend ' : 'Toleransi ').$result['processed'].' layanan', [
                'service_ids' => $services->pluck('id')->all(),
                'service_numbers' => $services->pluck('service_number')->all(),
                'direct' => $result['direct'],
                'network_actions' => $result['network'],
            ]);
        }

        return $result;
    }

    /**
     * @param  Collection<int, CustomerService>  $services
     * @param  array{processed: int, direct: int, network: int, skipped: list<string>}  $result
     * @return array{processed: int, direct: int, network: int, skipped: list<string>}
     */
    private function suspendServices($services, array $result): array
    {
        $network = app(NetworkActionService::class);
        $user = Auth::user();
        $autoApprove = (bool) $user?->can('network.actions.approve');
        $requireMapping = (bool) config('services.routeros.require_mapping', false);
        $suspendAfterDays = (int) $this->configurationService->get('suspend_after_days', 15);
        $outstanding = app(BillingStatsService::class)->serviceOutstanding($services->pluck('id')->all(), $suspendAfterDays);
        $direct = [];

        foreach ($services as $service) {
            if ($service->isNetworkMapped()) {
                try {
                    $network->request($service, NetworkAction::TYPE_SUSPEND, [
                        'source' => 'suspension_review',
                        'reason' => 'Review Suspend: tunggakan lewat '.$suspendAfterDays.' hari',
                        'billing_snapshot' => $outstanding[$service->id] ?? null,
                        'auto_approve' => $autoApprove,
                        'user' => $user,
                    ]);
                    $result['network']++;
                    $result['processed']++;
                } catch (\DomainException $e) {
                    $result['skipped'][] = $e->getMessage();
                }

                continue;
            }

            if ($requireMapping) {
                $result['skipped'][] = "{$service->service_number}: belum dipetakan ke PPPoE secret.";

                continue;
            }

            $direct[] = $service;
        }

        DB::transaction(function () use ($direct, &$result) {
            foreach ($direct as $service) {
                $service->update([
                    'status' => CustomerService::STATUS_SUSPENDED,
                    'suspension_tolerance_until' => null,
                    'suspension_tolerance_note' => null,
                ]);

                $result['direct']++;
                $result['processed']++;
            }
        });

        return $result;
    }
}
