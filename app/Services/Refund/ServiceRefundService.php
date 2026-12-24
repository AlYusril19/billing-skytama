<?php

namespace App\Services\Refund;

use App\Models\Billing;
use App\Models\Customer;
use App\Models\CustomerDeposit;
use App\Models\CustomerService;
use App\Models\Payment;
use App\Models\ServiceRefund;
use App\Services\Audit\AuditLogger;
use App\Services\Deposit\DepositService;
use App\Services\Finance\MoneyTrail;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Refund pelanggan saat layanan diputus.
 *
 * Saat putus, tagihan sudah dipotong ke hari terpakai (bayar di awal) dan hari yang
 * sudah dibayar tetapi tidak terpakai sudah menjadi saldo. Saldo dipakai dulu untuk
 * tagihan yang belum lunas (mis. tagihan akhir bayar di akhir); sisanya masuk antrian
 * refund. Admin membayar refund → dicatat sebagai refund deposit (kas keluar).
 */
class ServiceRefundService
{
    public function __construct(
        private DepositService $deposits,
        private AuditLogger $audit,
    ) {}

    /** @return array<string, mixed> */
    public static function payRules(bool $strict = false): array
    {
        return [
            'paid_date' => ['required', 'date', 'before_or_equal:today'],
            'payment_method' => ['required', 'string', 'in:'.implode(',', array_keys(Payment::METHODS))],
            'reference_number' => ['nullable', 'string', 'max:100'],
        ] + MoneyTrail::outgoingRules($strict);
    }

    /** @return array<string, mixed> */
    public static function filterRules(): array
    {
        return [
            'status' => ['nullable', 'in:'.implode(',', array_keys(ServiceRefund::STATUSES))],
            'search' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function filter(array $filters, int $perPage = 25)
    {
        $search = $filters['search'] ?? null;

        return ServiceRefund::query()
            ->with(['customer', 'service', 'payer', 'sourceAccount', 'sourceCash'])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($search, fn ($q) => $q->where(fn ($q) => $q
                ->where('refund_number', 'like', "%{$search}%")
                ->orWhereHas('customer', fn ($c) => $c->withTrashed()
                    ->nameLike($search)
                    ->orWhere('customer_code', 'like', "%{$search}%"))))
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** @return array{pending_count: int, pending_amount: float} */
    public function summary(): array
    {
        $pending = ServiceRefund::query()->where('status', ServiceRefund::STATUS_PENDING);

        return [
            'pending_count' => (clone $pending)->count(),
            'pending_amount' => round((float) $pending->sum('amount'), 2),
        ];
    }

    public function pendingFor(int $customerId): ?ServiceRefund
    {
        return ServiceRefund::query()
            ->where('customer_id', $customerId)
            ->where('status', ServiceRefund::STATUS_PENDING)
            ->latest('id')
            ->first();
    }

    /** Layanan diputus: lunasi tunggakan dari saldo, sisa saldo → antrian refund. */
    public function requestForTermination(CustomerService $service, CarbonInterface $date, ?int $userId = null): ?ServiceRefund
    {
        $userId ??= Auth::id();
        $customer = Customer::withTrashed()->findOrFail($service->customer_id);

        $this->deposits->allocateCustomer($customer, $userId);

        return DB::transaction(function () use ($service, $customer, $date, $userId) {
            Customer::withTrashed()->whereKey($customer->id)->lockForUpdate()->first();
            $balance = $this->deposits->balance($customer)['total'];
            $pending = $this->pendingFor($customer->id);

            if ($balance < 1) {
                return $pending;
            }

            $details = [
                'service_number' => $service->service_number,
                'billing_term' => $service->billing_term,
                'terminated_date' => $date->toDateString(),
                'unpaid_billings' => Billing::query()->where('customer_id', $customer->id)->unpaid()->count(),
            ];

            if ($pending) {
                $old = (float) $pending->amount;
                $pending->update(['amount' => $balance, 'details' => array_merge((array) $pending->details, $details)]);
                $this->audit->record('refund.requested', 'deposits', $pending, ['amount' => $old], ['amount' => $balance],
                    "{$pending->refund_number} diperbarui — {$customer->name}");

                return $pending;
            }

            $refund = ServiceRefund::create([
                'refund_number' => $this->nextNumber(),
                'customer_id' => $customer->id,
                'customer_service_id' => $service->id,
                'amount' => $balance,
                'reason' => "Layanan {$service->service_number} diputus {$date->format('d/m/Y')}: sisa saldo / hari terbayar yang tidak terpakai",
                'status' => ServiceRefund::STATUS_PENDING,
                'details' => $details,
                'created_by' => $userId,
            ]);

            $this->audit->record('refund.requested', 'deposits', $refund, null, ['amount' => $balance],
                "{$refund->refund_number} — {$customer->name} ({$service->service_number})");

            return $refund;
        });
    }

    /** Bayar refund: diambil dari saldo customer (deposit terlama dulu) sebagai refund deposit. */
    public function pay(ServiceRefund $refund, array $data, ?int $userId = null): ServiceRefund
    {
        $userId ??= Auth::id();

        return DB::transaction(function () use ($refund, $data, $userId) {
            Customer::withTrashed()->whereKey($refund->customer_id)->lockForUpdate()->first();
            $refund = ServiceRefund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();

            if (! $refund->isPending()) {
                throw ValidationException::withMessages(['refund' => 'Refund ini sudah '.strtolower($refund->statusLabel()).'.']);
            }

            $amount = round((float) $refund->amount, 2);
            $available = $this->deposits->balance(Customer::withTrashed()->findOrFail($refund->customer_id))['total'];

            if ($amount - $available >= 0.01) {
                throw ValidationException::withMessages(['refund' => 'Saldo customer tinggal Rp '.number_format($available, 0, ',', '.')
                    .' (sebagian sudah dipakai). Batalkan refund ini lalu ajukan ulang dari saldo.']);
            }

            $trail = array_intersect_key($data, array_flip(['source', 'recipient_bank', 'recipient_account_number', 'recipient_account_name', 'proof_path']));
            $left = $amount;
            $paidFrom = [];
            $deposits = CustomerDeposit::query()
                ->where('customer_id', $refund->customer_id)
                ->whereRaw('amount - allocated_amount - refunded_amount > 0')
                ->orderBy('received_date')->orderBy('id')
                ->get();

            foreach ($deposits as $deposit) {
                if ($left < 0.01) {
                    break;
                }
                $take = round(min($left, $deposit->remainingAmount()), 2);
                $depositRefund = $this->deposits->refund($deposit, [
                    'amount' => $take,
                    'refund_date' => $data['paid_date'],
                    'payment_method' => $data['payment_method'],
                    'reference_number' => $data['reference_number'] ?? null,
                    'reason' => "{$refund->refund_number}: {$refund->reason}",
                    // Satu refund bisa mengambil beberapa deposit: finance hanya menghitung baris service_refunds.
                    'service_refund_id' => $refund->id,
                ] + $trail, $userId);
                $paidFrom[] = ['deposit_id' => $deposit->id, 'deposit_number' => $deposit->deposit_number, 'deposit_refund_id' => $depositRefund->id, 'amount' => $take];
                $left = round($left - $take, 2);
            }

            $refund->update([
                'status' => ServiceRefund::STATUS_PAID,
                'paid_date' => $data['paid_date'],
                'payment_method' => $data['payment_method'],
                'reference_number' => $data['reference_number'] ?? null,
                'paid_by' => $userId,
                'paid_at' => now(),
                'details' => array_merge((array) $refund->details, ['paid_from' => $paidFrom]),
            ] + MoneyTrail::outgoingFields($data));

            $this->audit->record('refund.paid', 'deposits', $refund, ['status' => ServiceRefund::STATUS_PENDING],
                ['status' => ServiceRefund::STATUS_PAID, 'amount' => $amount], "{$refund->refund_number} dibayar",
                ['paid_from' => $paidFrom]);

            return $refund->fresh();
        });
    }

    public function cancel(ServiceRefund $refund, string $reason, ?int $userId = null): ServiceRefund
    {
        $userId ??= Auth::id();

        if (! $refund->isPending()) {
            throw ValidationException::withMessages(['refund' => 'Hanya refund yang menunggu dibayar yang bisa dibatalkan.']);
        }

        $refund->update([
            'status' => ServiceRefund::STATUS_CANCELLED,
            'cancel_reason' => $reason,
            'cancelled_by' => $userId,
            'cancelled_at' => now(),
        ]);

        $this->audit->record('refund.cancelled', 'deposits', $refund, ['status' => ServiceRefund::STATUS_PENDING],
            ['status' => ServiceRefund::STATUS_CANCELLED], "{$refund->refund_number} dibatalkan: {$reason}");

        return $refund->fresh();
    }

    /**
     * Pembayaran refund dibatalkan karena salah catat (PaymentCancellationService, saldo sudah dikembalikan di sana).
     * Yang lama tetap dibatalkan; nominalnya masuk lagi ke antrean dengan nomor baru.
     */
    public function cancelPaid(ServiceRefund $refund, string $reason, int $userId): ServiceRefund
    {
        $refund->update(['status' => ServiceRefund::STATUS_CANCELLED, 'cancel_reason' => $reason, 'cancelled_by' => $userId, 'cancelled_at' => now()]);

        $pending = $this->pendingFor($refund->customer_id);
        if ($pending) {
            $pending->update(['amount' => round((float) $pending->amount + (float) $refund->amount, 2)]);

            return $pending;
        }

        return ServiceRefund::create([
            'refund_number' => $this->nextNumber(),
            'customer_id' => $refund->customer_id,
            'customer_service_id' => $refund->customer_service_id,
            'amount' => $refund->amount,
            'reason' => $refund->reason,
            'status' => ServiceRefund::STATUS_PENDING,
            'details' => array_diff_key((array) $refund->details, ['paid_from' => 0]) + ['replaces' => $refund->refund_number],
            'created_by' => $userId,
        ]);
    }

    /** Layanan diaktifkan kembali: refund yang belum dibayar dibatalkan (saldo tetap). */
    public function cancelPendingFor(CustomerService $service, string $reason): void
    {
        ServiceRefund::query()
            ->where('customer_id', $service->customer_id)
            ->where('status', ServiceRefund::STATUS_PENDING)
            ->get()
            ->each(fn (ServiceRefund $refund) => $this->cancel($refund, $reason));
    }

    private function nextNumber(): string
    {
        $prefix = 'RFD'.now()->format('ym');
        $last = ServiceRefund::query()->where('refund_number', 'like', $prefix.'%')->max('refund_number');
        $sequence = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
