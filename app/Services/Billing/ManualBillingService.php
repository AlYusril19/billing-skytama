<?php

namespace App\Services\Billing;

use App\Events\NotificationCenter\ApprovalDecided;
use App\Events\NotificationCenter\ApprovalRequested;
use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\CollectionReceipt;
use App\Models\CompensationApplication;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\ManualBillingRequest;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\BillingPeriod\BillingPeriodService;
use App\Services\Deposit\DepositService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Tagihan manual selama masa migrasi: nominal tiap bulan satu pelanggan disamakan dengan data sebenarnya.
 * Admin mengajukan, superadmin / owner menyetujui; pemegang hak setuju langsung menyimpan.
 *
 * - Hasilnya berjenis `opening` (nominal dari pembukuan lama), jadi tidak dihitung ulang oleh prorata, ubah paket,
 *   atau kompensasi. Total = nominal sebenarnya − yang dibayar sebelum migrasi (tidak masuk kas, sama dengan saldo awal).
 * - Satu layanan tetap satu tagihan per periode: yang sudah ada diubah (nomor tetap), yang belum ada dibuat `MIG…`.
 * - Pembayaran di web tidak diubah. Kelebihannya hanya boleh dipindah ke saldo deposit bila diminta.
 * - Tidak mengirim WhatsApp dan tidak memakai saldo deposit otomatis.
 */
class ManualBillingService
{
    public const REQUEST_PERMISSION = 'billings.manual-request';

    public const APPROVE_PERMISSION = 'billings.manual-approve';

    public const ACTION_SET = 'set';

    public const ACTION_CANCEL = 'cancel';

    /** Jumlah bulan yang selalu tampil, dan paling jauh ke belakang. */
    private const MONTHS_SHOWN = 12;

    private const MONTHS_MAX = 36;

    public function __construct(
        private ManualBillingWindow $window,
        private BillingAdjustmentService $adjustments,
        private BillingPeriodService $periods,
        private DepositService $deposits,
        private AuditLogger $audit,
    ) {}

    public static function canApprove(?User $user): bool
    {
        return (bool) $user?->can(self::APPROVE_PERMISSION);
    }

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'excess_to_deposit' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.service_id' => ['required', 'integer'],
            'items.*.month' => ['required', 'date_format:Y-m'],
            'items.*.action' => ['required', Rule::in([self::ACTION_SET, self::ACTION_CANCEL])],
            'items.*.amount' => ['required_if:items.*.action,'.self::ACTION_SET, 'nullable', 'numeric', 'min:0', 'max:999999999'],
            'items.*.paid_before' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'items.*.due_date' => ['required_if:items.*.action,'.self::ACTION_SET, 'nullable', 'date_format:Y-m-d'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'reason.required' => 'Alasan wajib diisi.',
            'reason.min' => 'Tulis alasan minimal 5 huruf.',
            'items.required' => 'Centang minimal satu bulan yang mau diubah.',
            'items.*.amount.required_if' => 'Isi nominal sebenarnya untuk bulan yang dicentang.',
            'items.*.amount.min' => 'Nominal tidak boleh minus.',
            'items.*.due_date.required_if' => 'Isi jatuh tempo untuk bulan yang dicentang.',
        ];
    }

    /** Layanan pelanggan biasa milik pelanggan ini (termasuk yang sudah putus), tanpa layanan mitra. */
    public function services(Customer $customer): Collection
    {
        return CustomerService::query()->with(['package.catalog', 'customer'])
            ->where('customer_id', $customer->id)->orderBy('id')->get()
            ->reject(fn (CustomerService $s) => $s->isMitra())->values();
    }

    /**
     * Semua bulan yang boleh diubah untuk satu layanan, terbaru di atas.
     *
     * @return list<array<string, mixed>>
     */
    public function months(CustomerService $service): array
    {
        if (! $last = $this->window->lastMonth()) {
            return [];
        }

        $billings = Billing::query()->with('billingPeriod')->withSum('payments', 'amount')
            ->where('customer_service_id', $service->id)->get()
            ->keyBy(fn (Billing $b) => sprintf('%04d-%02d', $b->billingPeriod->year, $b->billingPeriod->month));

        $end = Carbon::createFromFormat('!Y-m', $last);
        $first = collect([
            $end->copy()->subMonthsNoOverflow(self::MONTHS_SHOWN - 1)->format('Y-m'),
            $service->activation_date?->format('Y-m'),
            $billings->keys()->min(),
        ])->filter()->min();
        $first = max($first, $end->copy()->subMonthsNoOverflow(self::MONTHS_MAX - 1)->format('Y-m'));

        $rows = [];
        for ($m = $end->copy(); $m->format('Y-m') >= $first; $m->subMonthNoOverflow()) {
            $billing = $billings->get($m->format('Y-m'));
            $opening = $billing?->openingInfo();
            $rows[] = [
                'month' => $m->format('Y-m'),
                'label' => $m->translatedFormat('F Y'),
                'billing' => $billing,
                'paid' => $billing ? $billing->paidAmount() : 0.0,
                'block' => $billing ? $this->blockReason($billing) : null,
                'amount' => $billing ? ($opening['original_amount'] ?? (float) $billing->total_amount) : (float) $service->monthly_price,
                'paid_before' => $opening['paid_before_cutover'] ?? 0.0,
                'due_date' => $billing?->due_date?->toDateString() ?? $this->periods->defaultsFor($m)['billing_date'],
            ];
        }

        return $rows;
    }

    public function pendingFor(Customer $customer): ?ManualBillingRequest
    {
        return ManualBillingRequest::query()->with('requester:id,name')
            ->where('customer_id', $customer->id)->where('status', ManualBillingRequest::STATUS_PENDING)->first();
    }

    /**
     * Pemegang hak setuju langsung diterapkan; lainnya menunggu persetujuan.
     *
     * @param  array<string, mixed>  $data  isian tervalidasi rules()
     *
     * @throws DomainException
     */
    public function submit(Customer $customer, array $data, User $user): ManualBillingRequest
    {
        $direct = self::canApprove($user);
        if (! $direct && ! $user->can(self::REQUEST_PERMISSION)) {
            throw new DomainException('Anda tidak berhak mengajukan tagihan manual.');
        }
        if ($closed = $this->window->closedReason()) {
            throw new DomainException($closed);
        }

        return DB::transaction(function () use ($customer, $data, $user, $direct) {
            // Kunci pelanggannya: dua pengajuan bersamaan tidak bisa sama-sama masuk.
            Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            if ($this->pendingFor($customer)) {
                throw new DomainException('Masih ada pengajuan tagihan manual pelanggan ini yang menunggu persetujuan. Putuskan dulu pengajuan itu.');
            }

            $excess = ! empty($data['excess_to_deposit']);
            $services = $this->services($customer)->keyBy('id');
            $items = [];
            foreach ($data['items'] as $row) {
                $service = $services->get((int) $row['service_id']) ?? throw new DomainException('Layanan tidak ditemukan pada pelanggan ini (layanan mitra diubah lewat menu Mitra Reseller).');
                $key = $service->id.':'.$row['month'];
                if (isset($items[$key])) {
                    throw new DomainException('Bulan '.self::monthLabel($row['month']).' tercantum dua kali untuk layanan yang sama.');
                }
                $billing = $this->billingFor($service->id, $row['month']);
                $item = [
                    'service_id' => $service->id,
                    'service_number' => $service->service_number,
                    'month' => $row['month'],
                    'action' => $row['action'],
                    'amount' => $row['action'] === self::ACTION_SET ? round((float) $row['amount'], 2) : 0.0,
                    'paid_before' => $row['action'] === self::ACTION_SET ? round((float) ($row['paid_before'] ?? 0), 2) : 0.0,
                    'due_date' => $row['action'] === self::ACTION_SET ? $row['due_date'] : null,
                    'before' => self::state($billing),
                ];
                $this->check($item, $billing, $excess);
                $items[$key] = $item;
            }
            $items = collect($items)->sortBy('month')->values();

            $request = ManualBillingRequest::create([
                'customer_id' => $customer->id,
                'items' => $items->all(),
                'excess_to_deposit' => $excess,
                'total_before' => $items->sum(fn ($i) => self::activeTotal($i['before'])),
                'total_after' => $items->sum(fn ($i) => self::totalAfter($i)),
                'reason' => $data['reason'],
                'status' => ManualBillingRequest::STATUS_PENDING,
                'requested_by' => $user->id,
            ]);

            if ($direct) {
                return $this->apply($request, $user, null);
            }

            $this->audit->record('billing.manual_requested', 'billing', $request, null,
                ['items' => $items->all(), 'reason' => $request->reason], $customer->name, ['customer_id' => $customer->id]);
            ApprovalRequested::dispatch('manual_billing', $request->id, $user->id);

            return $request;
        });
    }

    /** Alasan pengajuan menunggu tidak bisa disetujui menurut data saat ini, atau null. */
    public function conflict(ManualBillingRequest $request): ?string
    {
        try {
            $this->verified($request);
        } catch (DomainException $e) {
            return $e->getMessage();
        }

        return null;
    }

    /** @throws DomainException */
    public function approve(ManualBillingRequest $request, User $user, ?string $note = null): ManualBillingRequest
    {
        return DB::transaction(function () use ($request, $user, $note) {
            Customer::withTrashed()->whereKey($request->customer_id)->lockForUpdate()->first();

            return $this->apply($this->lockPending($request, $user), $user, $note);
        });
    }

    /** @throws DomainException */
    public function reject(ManualBillingRequest $request, User $user, string $note): ManualBillingRequest
    {
        return DB::transaction(fn () => $this->decide($this->lockPending($request, $user), ManualBillingRequest::STATUS_REJECTED, $user, $note));
    }

    /** Alasan tagihan ini tidak bisa diubah manual, atau null. */
    public function blockReason(Billing $billing): ?string
    {
        if ($billing->isMitraInvoice()) {
            return 'Invoice mitra diubah lewat menu Mitra Reseller.';
        }
        if (CollectionReceipt::query()->where('billing_id', $billing->id)->where('status', CollectionReceipt::STATUS_PENDING)->exists()) {
            return 'Ada setoran petugas kolektif yang menunggu pengesahan. Putuskan dulu setorannya.';
        }
        if ((float) CompensationApplication::query()->where('billing_id', $billing->id)->sum('amount') > 0) {
            return 'Tagihan ini sudah dipotong kompensasi. Batalkan dulu kompensasinya.';
        }

        return null;
    }

    public static function monthLabel(string $month): string
    {
        return Carbon::createFromFormat('!Y-m', $month)->translatedFormat('F Y');
    }

    /** Total tagihan setelah perubahan (nominal sebenarnya − dibayar sebelum migrasi). */
    public static function totalAfter(array $item): float
    {
        return $item['action'] === self::ACTION_SET ? round((float) $item['amount'] - (float) $item['paid_before'], 2) : 0.0;
    }

    /** Total sebelum perubahan; tagihan batal / belum ada = 0. */
    public static function activeTotal(?array $before): float
    {
        return $before && $before['status'] !== Billing::STATUS_CANCELLED ? (float) $before['total'] : 0.0;
    }

    /** @return array{invoice: string, total: float, paid: float, status: string}|null */
    private static function state(?Billing $billing): ?array
    {
        return $billing && ! $billing->trashed() ? [
            'invoice' => $billing->invoice_number,
            'total' => round((float) $billing->total_amount, 2),
            'paid' => round((float) $billing->payments()->sum('amount'), 2),
            'status' => $billing->status,
        ] : null;
    }

    private function billingFor(int $serviceId, string $month): ?Billing
    {
        [$year, $m] = array_map('intval', explode('-', $month));

        return Billing::withTrashed()->where('customer_service_id', $serviceId)
            ->whereHas('billingPeriod', fn ($q) => $q->withTrashed()->where('year', $year)->where('month', $m))->first();
    }

    /** @throws DomainException */
    private function check(array $item, ?Billing $billing, bool $excessToDeposit): void
    {
        $label = self::monthLabel($item['month']);
        $last = $this->window->lastMonth();
        if ($last === null || $item['month'] > $last) {
            throw new DomainException("Tagihan {$label} melewati batas bulan yang boleh diubah manual".($last ? ' (sampai '.self::monthLabel($last).')' : '').'.');
        }
        if ($billing && ! $billing->trashed() && ($block = $this->blockReason($billing))) {
            throw new DomainException("{$label}: {$block}");
        }

        $state = self::state($billing);
        if ($item['action'] === self::ACTION_CANCEL) {
            if (! $state || $state['status'] === Billing::STATUS_CANCELLED) {
                throw new DomainException("{$label} memang belum ditagih, jadi tidak ada yang dibatalkan.");
            }
            if ($billing->payments()->exists()) {
                throw new DomainException("{$label}: tagihan sudah ada pembayaran. Batalkan dulu pembayarannya, atau isi nominal yang sebenarnya.");
            }

            return;
        }

        if ($item['paid_before'] > $item['amount']) {
            throw new DomainException("{$label}: yang dibayar sebelum migrasi tidak boleh lebih besar dari nominal sebenarnya.");
        }
        if ($state && $state['paid'] > self::totalAfter($item) && ! $excessToDeposit) {
            throw new DomainException(sprintf(
                '%s: pembayaran di web Rp %s lebih besar dari tagihan barunya Rp %s. Bila uangnya memang diterima, centang "Masukkan kelebihan ke saldo deposit". Bila pembayarannya salah catat, batalkan dulu pembayaran itu.',
                $label, number_format($state['paid'], 0, ',', '.'), number_format(self::totalAfter($item), 0, ',', '.')
            ));
        }
    }

    /**
     * Cek ulang semua baris terhadap data sekarang.
     *
     * @return list<array{0: array<string, mixed>, 1: CustomerService, 2: ?Billing}>
     *
     * @throws DomainException
     */
    private function verified(ManualBillingRequest $request): array
    {
        $services = $this->services($request->customer)->keyBy('id');

        return array_map(function (array $item) use ($request, $services) {
            $service = $services->get($item['service_id']) ?? throw new DomainException("Layanan {$item['service_number']} sudah tidak ada. Tolak pengajuan ini.");
            $billing = $this->billingFor($service->id, $item['month']);
            if (self::state($billing) != $item['before']) {
                throw new DomainException('Tagihan '.self::monthLabel($item['month']).' sudah berubah sejak diajukan (nominal, status, atau pembayarannya). Tolak, lalu ajukan ulang dari data terbaru.');
            }
            $this->check($item, $billing, $request->excess_to_deposit);

            return [$item, $service, $billing];
        }, $request->items);
    }

    /** Wajib di dalam transaksi dengan pelanggan sudah dikunci. */
    private function apply(ManualBillingRequest $request, User $user, ?string $note): ManualBillingRequest
    {
        foreach ($this->verified($request) as [$item, $service, $billing]) {
            $item['action'] === self::ACTION_CANCEL
                ? $this->cancel($billing, $request, $user)
                : $this->set($item, $service, $billing, $request, $user);
        }

        return $this->decide($request, ManualBillingRequest::STATUS_APPROVED, $user, $note);
    }

    private function cancel(Billing $billing, ManualBillingRequest $request, User $user): void
    {
        $billing = $this->adjustments->lock($billing);
        $before = self::state($billing);
        $billing->update([
            'status' => Billing::STATUS_CANCELLED,
            'paid_at' => null,
            'prorate_snapshot' => array_merge((array) $billing->prorate_snapshot, ['takedown' => [
                'reason' => 'Tagihan manual (migrasi): '.$request->reason, 'by' => $user->name, 'at' => now()->toDateTimeString(),
            ]]),
            'updated_by' => $user->id,
        ]);
        $this->record($billing, $before, $request);
    }

    private function set(array $item, CustomerService $service, ?Billing $billing, ManualBillingRequest $request, User $user): void
    {
        $month = Carbon::createFromFormat('!Y-m', $item['month']);
        $total = self::totalAfter($item);
        $before = self::state($billing);
        $old = $billing ? (array) $billing->prorate_snapshot : [];

        $values = [
            'billing_type' => Billing::TYPE_OPENING,
            'monthly_price' => $item['amount'],
            'subscription_amount' => $total,
            'price_breakdown' => null,
            'period_days' => null,
            'billed_days' => null,
            'prorate_snapshot' => [
                'opening' => true,
                'manual' => ['request_id' => $request->id, 'by' => $request->requester?->name, 'approved_by' => $user->name, 'at' => now()->toDateTimeString()],
                'batch' => $old['batch'] ?? null,
                'month' => $item['month'],
                'original_amount' => $item['amount'],
                'paid_before_cutover' => $item['paid_before'],
                'source_note' => $request->reason,
                'reason' => 'Tagihan manual masa migrasi',
                'previous' => array_merge((array) ($old['previous'] ?? []), $before ? [$before + ['type' => $billing->billing_type, 'at' => now()->toDateTimeString()]] : []),
            ],
            'installation_fee' => 0,
            'discount' => 0,
            'tax' => 0,
            'total_amount' => $total,
            'due_date' => $item['due_date'],
            'updated_by' => $user->id,
        ];

        if (! $billing) {
            $period = $this->period($month, $user->id);
            $billing = Billing::create($values + [
                'billing_period_id' => $period->id,
                'customer_id' => $service->customer_id,
                'customer_service_id' => $service->id,
                'invoice_number' => OpeningBalanceService::nextInvoiceNumber($period),
                'billing_term' => $service->billing_term ?: CustomerService::TERM_PREPAID,
                'customer_name' => $service->customer->name,
                'service_number' => $service->service_number,
                'package_name' => $service->package?->name ?? '-',
                'period_start' => $month->copy()->startOfMonth()->toDateString(),
                'period_end' => $month->copy()->endOfMonth()->toDateString(),
                'status' => Billing::STATUS_UNPAID,
                'created_by' => $user->id,
            ]);
        } else {
            if ($billing->trashed()) {
                $billing->restore();
            }
            $billing = $this->adjustments->lock($billing);
        }

        $paid = round((float) $billing->payments()->sum('amount'), 2);
        $settled = $paid >= $total;
        $billing->fill($values)->fill([
            'status' => $settled ? Billing::STATUS_PAID : Billing::STATUS_UNPAID,
            'paid_at' => $settled ? $this->paidAt($billing, $before, $item['due_date']) : null,
        ])->save();

        if ($paid - $total >= 0.01) {
            $this->deposits->transferExcessFromBilling($billing, round($paid - $total, 2), 'Tagihan manual (migrasi)', $user->id);
        }
        $this->record($billing, $before, $request);
    }

    /** Tanggal lunas: yang sudah ada, pembayaran terakhir di web, atau jatuh tempo bila lunas sebelum migrasi. */
    private function paidAt(Billing $billing, ?array $before, string $dueDate): Carbon
    {
        if (($before['status'] ?? null) === Billing::STATUS_PAID && $billing->getOriginal('paid_at')) {
            return Carbon::parse($billing->getOriginal('paid_at'));
        }
        $last = $billing->payments()->max('payment_date');

        return Carbon::parse($last ?: $dueDate)->min(now());
    }

    private function period(Carbon $month, int $userId): BillingPeriod
    {
        $period = $this->periods->findOrCreateFor($month, $userId);
        // Bulan lama yang belum pernah ada tidak boleh di-generate untuk semua pelanggan.
        if ($period->wasRecentlyCreated && $month->lt(today()->startOfMonth())) {
            $period->update(['status' => 'closed']);
        }

        return BillingPeriod::query()->whereKey($period->id)->lockForUpdate()->firstOrFail();
    }

    private function record(Billing $billing, ?array $before, ManualBillingRequest $request): void
    {
        $this->audit->record('billing.manual_applied', 'billing', $billing, $before,
            self::state($billing) + ['reason' => $request->reason, 'requested_by' => $request->requester?->name],
            $billing->invoice_number, ['request_id' => $request->id, 'customer_id' => $billing->customer_id, 'service_id' => $billing->customer_service_id]);
    }

    private function lockPending(ManualBillingRequest $request, User $user): ManualBillingRequest
    {
        if (! self::canApprove($user)) {
            throw new DomainException('Tagihan manual harus disetujui superadmin / owner.');
        }
        $locked = ManualBillingRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
        if ($locked->status !== ManualBillingRequest::STATUS_PENDING) {
            throw new DomainException('Pengajuan ini sudah diputuskan.');
        }

        return $locked;
    }

    private function decide(ManualBillingRequest $request, string $status, User $user, ?string $note): ManualBillingRequest
    {
        $request->update(['status' => $status, 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note]);
        $this->audit->record('billing.manual_'.$status, 'billing', $request, ['status' => ManualBillingRequest::STATUS_PENDING],
            ['status' => $status, 'items' => $request->items, 'reason' => $request->reason, 'note' => $note],
            $request->customer?->name, ['customer_id' => $request->customer_id]);
        if ($request->requested_by !== $user->id) {
            ApprovalDecided::dispatch('manual_billing', $request->id, $status, $user->id, $note);
        }

        return $request;
    }
}
