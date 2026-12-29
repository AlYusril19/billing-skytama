<?php

namespace App\Services\Deposit;

use App\Models\Billing;
use App\Models\Customer;
use App\Models\CustomerDeposit;
use App\Models\CustomerService;
use App\Models\DepositAllocation;
use App\Models\DepositRefund;
use App\Models\Payment;
use App\Services\Audit\AuditLogger;
use App\Services\Finance\MoneyTrail;
use App\Services\Notification\BillingNotifier;
use App\Services\Payment\PaymentService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deposit / saldo pelanggan.
 *
 * - Uang yang diterima sebelum tagihan ada dicatat sebagai deposit, bukan payment.
 * - Alokasi ke tagihan membuat baris payments bermetode "deposit"; tagihan itu
 *   dikeluarkan dari target penagihan (uangnya sudah dihitung saat deposit diterima).
 * - Saldo yang belum dialokasikan tidak dihitung sebagai pembayaran tagihan.
 * - Semua perubahan saldo mengunci baris customer lebih dulu (lalu billing, lalu
 *   deposit) sehingga dua proses tidak dapat memakai saldo yang sama.
 */
class DepositService
{
    /**
     * Deposit "baru" yang ditolak selama customer masih punya tagihan belum lunas
     * (setoran admin / API, pembayaran awal layanan, isi saldo Duitku). Uang dari
     * pelanggan bertunggakan dicatat sebagai pembayaran tagihan; kelebihannya
     * otomatis menjadi deposit (sumber overpayment / online).
     */
    public const ARREARS_BLOCKED_SOURCES = ['manual', 'first_billing'];

    public function __construct(
        private AuditLogger $audit,
    ) {}

    /**
     * Pesan penolakan bila customer masih punya tagihan belum lunas; null = boleh deposit.
     */
    public function arrearsBlocker(int $customerId): ?string
    {
        $unpaid = Billing::query()
            ->where('customer_id', $customerId)
            ->unpaid()
            ->withSum('payments', 'amount')
            ->get()
            ->filter(fn (Billing $billing) => $billing->outstandingAmount() > 0);

        if ($unpaid->isEmpty()) {
            return null;
        }

        return 'Customer masih punya '.$unpaid->count().' tagihan belum lunas (Rp '
            .number_format($unpaid->sum(fn (Billing $b) => $b->outstandingAmount()), 0, ',', '.')
            .'). Deposit tidak dapat dicatat; catat sebagai pembayaran tagihan, kelebihannya otomatis menjadi deposit.';
    }

    /** Aturan validasi pencatatan deposit (web & API). */
    public static function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:1', 'max:9999999999'],
            'received_date' => ['required', 'date', 'before_or_equal:today'],
            'payment_method' => ['required', 'string', 'in:'.implode(',', array_keys(Payment::METHODS))],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'customer_service_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:1000'],
            // Rekening perusahaan penerima — wajib untuk transfer selama ada rekening aktif.
            'destination_account_id' => PaymentService::destinationRule(),
        ] + MoneyTrail::incomingRules();
    }

    /** Aturan validasi refund (web & API). */
    public static function refundRules(bool $strict = false): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:1'],
            'refund_date' => ['required', 'date', 'before_or_equal:today'],
            'payment_method' => [$strict ? 'required' : 'nullable', 'string', 'in:'.implode(',', array_keys(Payment::METHODS))],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'reason' => ['required', 'string', 'max:1000'],
        ] + MoneyTrail::outgoingRules($strict);
    }

    /**
     * Catat deposit. Idempotent bila idempotency_key diisi (proses otomatis,
     * form yang dikirim dua kali).
     *
     * @param  array<string, mixed>  $data
     */
    public function record(Customer $customer, array $data, ?int $userId = null): CustomerDeposit
    {
        $userId ??= Auth::id();
        $key = $data['idempotency_key'] ?? null;

        if ($key && ($existing = CustomerDeposit::where('idempotency_key', $key)->first())) {
            return $existing;
        }

        $deposit = DB::transaction(function () use ($customer, $data, $userId, $key) {
            $this->lockCustomer($customer->id);
            $serviceId = $this->validServiceId($customer, $data['customer_service_id'] ?? null);
            $source = $data['source'] ?? 'manual';

            // Dicek setelah baris customer dikunci: tidak bisa lolos bersamaan dengan generate.
            if (in_array($source, self::ARREARS_BLOCKED_SOURCES, true) && ($blocker = $this->arrearsBlocker($customer->id))) {
                throw ValidationException::withMessages(['amount' => $blocker]);
            }

            $deposit = CustomerDeposit::create([
                'deposit_number' => 'TMP-'.uniqid('', true),
                'customer_id' => $customer->id,
                'customer_service_id' => $serviceId,
                'amount' => round((float) $data['amount'], 2),
                'source' => $source,
                'is_cash' => $data['is_cash'] ?? ($source !== 'adjustment'),
                'payment_method' => $data['payment_method'] ?? null,
                'reference_number' => $data['reference_number'] ?? null,
                // Tunai memakai kas (overpayment mewarisi rekening / kas dari pembayarannya).
                'destination_account_id' => in_array($data['payment_method'] ?? null, Payment::BANK_METHODS, true)
                    ? ($data['destination_account_id'] ?? null ?: null) : null,
                'received_date' => $data['received_date'] ?? today()->toDateString(),
                'notes' => $data['notes'] ?? null,
                'payment_id' => $data['payment_id'] ?? null,
                'online_payment_id' => $data['online_payment_id'] ?? null,
                'billing_id' => $data['billing_id'] ?? null,
                'idempotency_key' => $key,
                'created_by' => $userId,
            ] + MoneyTrail::incomingFields($data, ($data['is_cash'] ?? true) ? $userId : null));

            $deposit->update(['deposit_number' => sprintf('DEP%s%06d', Carbon::parse($deposit->received_date)->format('ym'), $deposit->id)]);

            $this->audit->record('deposit.recorded', 'deposits', $deposit, null, [
                'amount' => (float) $deposit->amount,
                'source' => $deposit->source,
                'is_cash' => $deposit->is_cash,
                'payment_method' => $deposit->payment_method,
                'reference_number' => $deposit->reference_number,
                'destination_account_id' => $deposit->destination_account_id,
                'received_date' => $deposit->received_date->toDateString(),
                'customer_service_id' => $deposit->customer_service_id,
            ], $deposit->deposit_number.' · '.$customer->name, ['customer_id' => $customer->id]);

            return $deposit;
        });

        if (! empty($data['allocate'])) {
            $this->allocateCustomer($customer, $userId);
        }

        return $deposit->fresh();
    }

    /**
     * Alokasikan saldo ke satu tagihan (sebagian atau penuh).
     * Deposit khusus layanan tagihan dipakai lebih dulu, lalu deposit umum,
     * dari yang paling lama diterima.
     *
     * @return float nominal yang dialokasikan
     *
     * @throws DomainException tagihan tidak bisa dibayar / saldo kosong (hanya bila $automatic false)
     */
    public function allocate(Billing $billing, ?float $amount = null, ?int $userId = null, bool $automatic = false, ?int $depositId = null): float
    {
        $userId ??= Auth::id();
        $lastPayment = null;

        $allocated = DB::transaction(function () use ($billing, $amount, $userId, $automatic, $depositId, &$lastPayment) {
            $this->lockCustomer($billing->customer_id);
            $locked = Billing::query()->whereKey($billing->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== Billing::STATUS_UNPAID) {
                return $this->nothing($automatic, 'Tagihan ini sudah lunas atau dibatalkan.');
            }

            $outstanding = $locked->outstandingAmount();
            $want = round(min($amount ?? $outstanding, $outstanding), 2);

            if ($want <= 0) {
                return $this->nothing($automatic, 'Nominal alokasi harus lebih dari 0 dan tidak melebihi sisa tagihan.');
            }

            $deposits = $this->eligibleDeposits($locked->customer_id, $locked->customer_service_id)
                ->when($depositId, fn ($q) => $q->whereKey($depositId))
                ->lockForUpdate()
                ->get();

            $left = $want;
            $parts = [];

            foreach ($deposits as $deposit) {
                $take = round(min($deposit->remainingAmount(), $left), 2);
                if ($take <= 0) {
                    continue;
                }

                $lastPayment = $locked->payments()->create([
                    'amount' => $take,
                    'payment_date' => today()->toDateString(),
                    'payment_method' => Payment::METHOD_DEPOSIT,
                    'reference_number' => $deposit->deposit_number,
                    'notes' => 'Dibayar dari saldo deposit '.$deposit->deposit_number,
                    'created_by' => $userId,
                ]);

                DepositAllocation::create([
                    'customer_deposit_id' => $deposit->id,
                    'billing_id' => $locked->id,
                    'payment_id' => $lastPayment->id,
                    'amount' => $take,
                    'automatic' => $automatic,
                    'created_by' => $userId,
                ]);

                $deposit->update(['allocated_amount' => round((float) $deposit->allocated_amount + $take, 2)]);
                $parts[] = ['deposit' => $deposit->deposit_number, 'amount' => $take];
                $left = round($left - $take, 2);

                if ($left <= 0) {
                    break;
                }
            }

            $total = round($want - $left, 2);

            if ($total <= 0) {
                return $this->nothing($automatic, 'Saldo deposit yang dapat dipakai untuk layanan ini kosong.');
            }

            if ($locked->outstandingAmount() <= 0) {
                $locked->update(['status' => Billing::STATUS_PAID, 'paid_at' => now(), 'updated_by' => $userId]);
            }

            $this->audit->record('deposit.allocated', 'deposits', $locked, [
                'outstanding' => $outstanding,
            ], [
                'allocated' => $total,
                'outstanding' => max(round($outstanding - $total, 2), 0),
                'billing_status' => $locked->status,
            ], $locked->invoice_number.' dibayar dari saldo', ['allocations' => $parts, 'automatic' => $automatic]);

            $billing->setRawAttributes($locked->getAttributes(), true);

            return $total;
        });

        if ($lastPayment) {
            rescue(fn () => app(BillingNotifier::class)->paymentReceived($lastPayment));
        }

        return $allocated;
    }

    /** Alokasi otomatis (generate / restore): tidak pernah melempar bila saldo kosong. */
    public function autoAllocate(Billing $billing, ?int $userId = null): float
    {
        if ($billing->status !== Billing::STATUS_UNPAID || $this->availableFor($billing->customer_id, $billing->customer_service_id) <= 0) {
            return 0.0;
        }

        return $this->allocate($billing, null, $userId, true);
    }

    /** Pakai saldo untuk semua tagihan belum lunas customer, jatuh tempo terlama dulu. */
    public function allocateCustomer(Customer $customer, ?int $userId = null): float
    {
        $total = 0.0;

        $billings = Billing::query()
            ->where('customer_id', $customer->id)
            ->unpaid()
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();

        foreach ($billings as $billing) {
            $total += $this->allocate($billing, null, $userId, true);
        }

        return round($total, 2);
    }

    /**
     * Refund sebagian / seluruh sisa satu deposit.
     *
     * @param  array<string, mixed>  $data
     */
    public function refund(CustomerDeposit $deposit, array $data, ?int $userId = null): DepositRefund
    {
        $userId ??= Auth::id();

        return DB::transaction(function () use ($deposit, $data, $userId) {
            $this->lockCustomer($deposit->customer_id);
            $locked = CustomerDeposit::query()->whereKey($deposit->getKey())->lockForUpdate()->firstOrFail();
            $amount = round((float) $data['amount'], 2);
            $remaining = $locked->remainingAmount();

            if ($amount <= 0 || $amount > $remaining) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal refund harus antara 1 dan sisa saldo deposit ('.number_format($remaining, 0, ',', '.').').',
                ]);
            }

            $refund = DepositRefund::create([
                'customer_deposit_id' => $locked->id,
                'amount' => $amount,
                'refund_date' => $data['refund_date'],
                'payment_method' => $data['payment_method'] ?? null,
                'reference_number' => $data['reference_number'] ?? null,
                'reason' => $data['reason'],
                'created_by' => $userId,
                'service_refund_id' => $data['service_refund_id'] ?? null,
            ] + MoneyTrail::outgoingFields($data));

            $locked->update(['refunded_amount' => round((float) $locked->refunded_amount + $amount, 2)]);

            $this->audit->record('deposit.refunded', 'deposits', $locked, [
                'remaining' => $remaining,
            ], [
                'refunded' => $amount,
                'remaining' => round($remaining - $amount, 2),
                'refund_date' => $data['refund_date'],
                'payment_method' => $data['payment_method'] ?? null,
                'reference_number' => $data['reference_number'] ?? null,
            ], $locked->deposit_number.' — '.$data['reason']);

            $deposit->setRawAttributes($locked->getAttributes(), true);

            return $refund;
        });
    }

    /**
     * Kelebihan bayar suatu tagihan (setelah nominalnya turun) dipindah ke saldo:
     * satu payment negatif bermetode deposit + deposit non-kas. Dipanggil di dalam
     * transaksi yang sudah mengunci customer & billing.
     */
    public function transferExcessFromBilling(Billing $billing, float $excess, string $reason, ?int $userId = null): CustomerDeposit
    {
        $payment = $billing->payments()->create([
            'amount' => -$excess,
            'payment_date' => today()->toDateString(),
            'payment_method' => Payment::METHOD_DEPOSIT,
            'notes' => 'Kelebihan bayar dipindah ke saldo ('.$reason.')',
            'created_by' => $userId,
        ]);

        $deposit = CustomerDeposit::create([
            'deposit_number' => 'TMP-'.uniqid('', true),
            'customer_id' => $billing->customer_id,
            'customer_service_id' => $billing->customer_service_id,
            'amount' => $excess,
            'source' => 'adjustment',
            'is_cash' => false,
            'received_date' => today()->toDateString(),
            'notes' => 'Kelebihan bayar '.$billing->invoice_number.' — '.$reason,
            'payment_id' => $payment->id,
            'billing_id' => $billing->id,
            'created_by' => $userId,
        ]);
        $deposit->update(['deposit_number' => sprintf('DEP%s%06d', now()->format('ym'), $deposit->id)]);
        $payment->update(['reference_number' => $deposit->deposit_number]);

        $this->audit->record('deposit.recorded', 'deposits', $deposit, null, [
            'amount' => $excess,
            'source' => 'adjustment',
            'is_cash' => false,
        ], $deposit->deposit_number.' · kelebihan '.$billing->invoice_number, ['billing_id' => $billing->id, 'reason' => $reason]);

        return $deposit;
    }

    /* ------------------------------------------------------------------
     | Saldo & laporan
     * ------------------------------------------------------------------ */

    /** Saldo yang dapat dipakai untuk satu layanan (deposit layanan itu + deposit umum). */
    public function availableFor(int $customerId, ?int $serviceId): float
    {
        return round((float) $this->eligibleDeposits($customerId, $serviceId)
            ->sum(DB::raw('amount - allocated_amount - refunded_amount')), 2);
    }

    /**
     * Ringkasan saldo customer: total & per layanan.
     *
     * @return array{total: float, general: float, services: array<int, float>}
     */
    public function balance(Customer $customer): array
    {
        $rows = CustomerDeposit::query()
            ->where('customer_id', $customer->id)
            ->selectRaw('customer_service_id, SUM(amount - allocated_amount - refunded_amount) as remaining')
            ->groupBy('customer_service_id')
            ->get();

        $services = [];
        $general = 0.0;
        foreach ($rows as $row) {
            if ($row->customer_service_id === null) {
                $general = round((float) $row->remaining, 2);
            } else {
                $services[(int) $row->customer_service_id] = round((float) $row->remaining, 2);
            }
        }

        return ['total' => round($general + array_sum($services), 2), 'general' => $general, 'services' => $services];
    }

    /**
     * Arus uang deposit dalam rentang tanggal (laporan keuangan masuk):
     * deposit tunai/transfer diterima, refund dibayar, dan saldo yang dipakai.
     *
     * @return array{received: float, received_count: int, refunded: float, refund_count: int, allocated: float}
     */
    public function cashSummary(?string $start, ?string $end): array
    {
        $deposits = CustomerDeposit::query()->where('is_cash', true)
            ->when($start, fn ($q) => $q->whereDate('received_date', '>=', $start))
            ->when($end, fn ($q) => $q->whereDate('received_date', '<=', $end));
        $refunds = DepositRefund::query()
            ->when($start, fn ($q) => $q->whereDate('refund_date', '>=', $start))
            ->when($end, fn ($q) => $q->whereDate('refund_date', '<=', $end));
        $allocated = Payment::query()->where('payment_method', Payment::METHOD_DEPOSIT)->where('amount', '>', 0)
            ->when($start, fn ($q) => $q->whereDate('payment_date', '>=', $start))
            ->when($end, fn ($q) => $q->whereDate('payment_date', '<=', $end));

        return [
            'received' => round((float) (clone $deposits)->sum('amount'), 2),
            'received_count' => (clone $deposits)->count(),
            'refunded' => round((float) (clone $refunds)->sum('amount'), 2),
            'refund_count' => (clone $refunds)->count(),
            'allocated' => round((float) $allocated->sum('amount'), 2),
        ];
    }

    /** Daftar deposit dengan filter (web & API). */
    public function filter(array $filters, int $perPage = 25)
    {
        $search = $filters['search'] ?? null;

        return CustomerDeposit::query()
            ->with(['customer', 'service', 'creator'])
            ->when($filters['customer_id'] ?? null, fn ($q, $id) => $q->where('customer_id', $id))
            ->when($filters['source'] ?? null, fn ($q, $source) => $q->where('source', $source))
            ->when(! empty($filters['available_only']), fn ($q) => $q->available())
            ->when($filters['start_date'] ?? null, fn ($q, $d) => $q->whereDate('received_date', '>=', $d))
            ->when($filters['end_date'] ?? null, fn ($q, $d) => $q->whereDate('received_date', '<=', $d))
            ->when($search, fn ($q) => $q->where(fn ($q) => $q
                ->where('deposit_number', 'like', "%{$search}%")
                ->orWhere('reference_number', 'like', "%{$search}%")
                ->orWhereHas('customer', fn ($c) => $c->withTrashed()->nameLike($search)->orWhere('customer_code', 'like', "%{$search}%"))))
            ->latest('received_date')
            ->latest('id')
            ->paginate(min(max($perPage, 1), 100))
            ->withQueryString();
    }

    public static function filterRules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'customer_id' => ['nullable', 'integer'],
            'source' => ['nullable', 'in:'.implode(',', array_keys(CustomerDeposit::SOURCES))],
            'available_only' => ['nullable', 'boolean'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /* ------------------------------------------------------------------ */

    private function eligibleDeposits(int $customerId, ?int $serviceId)
    {
        return CustomerDeposit::query()
            ->where('customer_id', $customerId)
            ->where(fn ($q) => $q->whereNull('customer_service_id')
                ->when($serviceId, fn ($q) => $q->orWhere('customer_service_id', $serviceId)))
            ->available()
            // Deposit khusus layanan dulu, lalu yang paling lama diterima.
            ->orderByRaw('CASE WHEN customer_service_id IS NULL THEN 1 ELSE 0 END')
            ->orderBy('received_date')
            ->orderBy('id');
    }

    private function lockCustomer(int $customerId): void
    {
        Customer::withTrashed()->whereKey($customerId)->lockForUpdate()->firstOrFail();
    }

    private function validServiceId(Customer $customer, mixed $serviceId): ?int
    {
        if ($serviceId === null || $serviceId === '') {
            return null;
        }

        $exists = CustomerService::query()->whereKey((int) $serviceId)->where('customer_id', $customer->id)->exists();

        if (! $exists) {
            throw ValidationException::withMessages(['customer_service_id' => 'Layanan tidak milik customer ini.']);
        }

        return (int) $serviceId;
    }

    private function nothing(bool $automatic, string $message): float
    {
        if ($automatic) {
            return 0.0;
        }

        throw new DomainException($message);
    }

    /** @return Collection<int, CustomerDeposit> */
    public function history(Customer $customer): Collection
    {
        return CustomerDeposit::query()
            ->where('customer_id', $customer->id)
            ->with(['service', 'allocations.billing', 'refunds', 'creator'])
            ->latest('received_date')
            ->latest('id')
            ->get();
    }
}
