<?php

namespace App\Services\Payment;

use App\Events\NotificationCenter\ApprovalDecided;
use App\Events\NotificationCenter\ApprovalRequested;
use App\Models\Billing;
use App\Models\CancelledTransaction;
use App\Models\CashierReceipt;
use App\Models\CollectionReceipt;
use App\Models\Customer;
use App\Models\CustomerDeposit;
use App\Models\CustomerService;
use App\Models\DepositAllocation;
use App\Models\DepositRefund;
use App\Models\MitraPaymentConfirmation;
use App\Models\Payment;
use App\Models\PaymentCancellation;
use App\Models\RevenueShare;
use App\Models\ServiceCatalog;
use App\Models\ServiceRefund;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Mitra\MitraPaymentConfirmationService;
use App\Services\Refund\ServiceRefundService;
use App\Services\RevenueShare\RevenueShareService;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Batalkan transaksi yang salah catat (permintaan owner 2026-12-22, diperluas 2026-12-24): pembayaran manual, kwitansi
 * kasir, setoran kolektor yang disahkan, konfirmasi transfer mitra, deposit, refund, dan revenue share yang dibayar.
 * Uang yang benar diterima lalu dikembalikan bukan pembatalan, melainkan refund.
 *
 * - Pelanggan biasa: admin (payments.manage) langsung membatalkan dengan alasan, tanpa persetujuan (owner 2026-12-28).
 * - Mitra & revenue share: diajukan admin, dijalankan setelah disetujui superadmin / owner (payments.cancel-approve).
 *   Pengaju yang memegang izin persetujuan langsung dijalankan.
 * - Isi & dampaknya disusun CancellationPlan, dihitung ulang dengan baris terkunci saat disetujui.
 * - Baris payments, deposit, pemakaian saldo, dan refund deposit DIHAPUS setelah disalin ke cancelled_transactions, jadi
 *   semua total & laporan otomatis ikut. Refund layanan & revenue share tetap ada berstatus dibatalkan + penggantinya.
 */
class PaymentCancellationService
{
    public const APPROVE_PERMISSION = 'payments.cancel-approve';

    public const REQUEST_PERMISSION = 'payments.manage';

    public function __construct(private AuditLogger $audit) {}

    /** @return array<string, mixed> */
    public static function requestRules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:500']];
    }

    /** @return array<string, string> */
    public static function requestMessages(): array
    {
        return [
            'reason.required' => 'Alasan pembatalan wajib diisi.',
            'reason.min' => 'Tulis alasan pembatalan minimal 5 huruf.',
        ];
    }

    /** @return array<string, mixed> */
    public static function decisionRules(bool $reject = false): array
    {
        return ['decision_note' => [$reject ? 'required' : 'nullable', 'string', 'max:500']];
    }

    public static function canApprove(?User $user): bool
    {
        return (bool) $user?->can(self::APPROVE_PERMISSION);
    }

    /** Hanya transaksi milik mitra (termasuk pencairan revenue share) yang harus disetujui superadmin / owner. */
    public static function needsOwner(string $kind, ?int $customerId): bool
    {
        return $kind === PaymentCancellation::KIND_REVENUE_SHARE
            // Layanan / paket mitra yang sudah dihapus tetap terhitung mitra.
            || CustomerService::withTrashed()->where('customer_id', $customerId)
                ->whereHas('package', fn ($q) => $q->withTrashed()
                    ->whereHas('catalog', fn ($q) => $q->withTrashed()->where('service_type', ServiceCatalog::TYPE_MITRA)))
                ->exists();
    }

    /** Boleh membatalkan langsung / memutuskan permintaan untuk transaksi ini. */
    public static function canDecide(?User $user, string $kind, ?int $customerId): bool
    {
        return self::canApprove($user)
            || ($user?->can(self::REQUEST_PERMISSION) && ! self::needsOwner($kind, $customerId));
    }

    public static function canRequest(?User $user): bool
    {
        return (bool) ($user?->can(self::REQUEST_PERMISSION) || self::canApprove($user));
    }

    /** Alasan transaksi ini TIDAK bisa dibatalkan, atau null bila boleh. */
    public function blockReason(Model $transaction): ?string
    {
        return CancellationPlan::for($transaction)->block;
    }

    public function pendingFor(CancellationPlan $plan): ?PaymentCancellation
    {
        return PaymentCancellation::query()
            ->where('kind', $plan->kind)
            ->where('subject_id', $plan->subject->getKey())
            ->where('status', PaymentCancellation::STATUS_PENDING)
            ->with('requester:id,name')
            ->first();
    }

    /**
     * Permintaan yang menunggu untuk pembayaran di satu tagihan, termasuk yang diajukan lewat kwitansi kasir atau
     * tagihan lain dari penerimaan uang yang sama.
     *
     * @return Collection<int, PaymentCancellation> kunci = id pembayaran
     */
    public function pendingForBilling(Billing $billing): Collection
    {
        $payments = $billing->payments()->whereIn('payment_method', array_keys(Payment::METHODS))->get()->toBase();
        if ($payments->isEmpty() || ! PaymentCancellation::where('status', PaymentCancellation::STATUS_PENDING)->where('customer_id', $billing->customer_id)->exists()) {
            return collect();
        }

        return $payments->mapWithKeys(fn (Payment $p) => [$p->id => $this->pendingFor(CancellationPlan::for($p))])->filter();
    }

    /**
     * @param  Model  $transaction  pembayaran, kwitansi kasir, deposit, refund deposit, refund layanan, atau revenue share
     *
     * @throws DomainException
     */
    public function request(Model $transaction, string $reason, User $user): PaymentCancellation
    {
        if (! self::canRequest($user)) {
            throw new DomainException('Anda tidak berhak mengajukan pembatalan transaksi.');
        }

        // Pelanggan dicari di luar transaksi supaya pembacaan di dalamnya memakai data setelah kunci didapat.
        $fresh = $transaction->fresh() ?? throw new DomainException('Transaksi tidak ditemukan (mungkin sudah dibatalkan).');
        $customerId = CancellationPlan::for($fresh)->customerId();

        $cancellation = DB::transaction(function () use ($transaction, $customerId, $reason, $user) {
            Customer::withTrashed()->whereKey($customerId)->lockForUpdate()->first();
            $fresh = $transaction->fresh() ?? throw new DomainException('Transaksi tidak ditemukan (mungkin sudah dibatalkan).');
            $plan = CancellationPlan::for($fresh);
            if ($plan->block) {
                throw new DomainException($plan->block);
            }
            if ($this->pendingFor($plan)) {
                throw new DomainException('Pembatalan transaksi ini sudah diajukan dan menunggu persetujuan.');
            }

            return PaymentCancellation::create([
                'kind' => $plan->kind,
                'subject_id' => $plan->subject->getKey(),
                'payment_id' => $plan->subject instanceof Payment ? $plan->subject->id : null,
                'billing_id' => $plan->subject->billing_id,
                'customer_id' => $plan->customerId(),
                'invoice_number' => $plan->number(),
                'amount' => $plan->amount(),
                'payment_date' => $plan->date(),
                'payment_method' => $plan->method(),
                'payment_snapshot' => $plan->subject->getAttributes(),
                'reason' => $reason,
                'status' => PaymentCancellation::STATUS_PENDING,
                'requested_by' => $user->id,
            ]);
        });

        $this->audit->record('payment.cancellation_requested', 'payments', $cancellation, null, [
            'jenis' => $cancellation->kindLabel(),
            'subject_id' => $cancellation->subject_id,
            'amount' => (float) $cancellation->amount,
            'reason' => $reason,
        ], $cancellation->kindLabel().' '.$cancellation->invoice_number, ['billing_id' => $cancellation->billing_id, 'customer_id' => $cancellation->customer_id]);

        if (self::canDecide($user, $cancellation->kind, $cancellation->customer_id)) {
            return $this->approve($cancellation, $user, 'Dibatalkan langsung oleh pengaju.');
        }

        // Notification Center: tugas persetujuan untuk pemegang payments.cancel-approve (superadmin / owner).
        ApprovalRequested::dispatch('payment_cancellation', $cancellation->id, $user->id);

        return $cancellation;
    }

    /** Setujui: isi & dampak dihitung ulang dengan baris terkunci, lalu dijalankan sekaligus. */
    public function approve(PaymentCancellation $cancellation, User $user, ?string $note = null): PaymentCancellation
    {
        $this->ensureApprover($cancellation, $user);

        $result = DB::transaction(function () use ($cancellation, $user, $note) {
            $locked = PaymentCancellation::query()->whereKey($cancellation->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PaymentCancellation::STATUS_PENDING) {
                throw new DomainException('Permintaan ini sudah diputuskan.');
            }
            // Urutan kunci sama dengan DepositService: pelanggan dulu, supaya saldo tidak dipakai bersamaan.
            Customer::withTrashed()->whereKey($locked->customer_id)->lockForUpdate()->first();
            $subject = PaymentCancellation::SUBJECTS[$locked->kind]::query()->whereKey($locked->subject_id)->lockForUpdate()->first();
            if (! $subject) {
                throw new DomainException('Transaksi tidak ditemukan (mungkin sudah dibatalkan).');
            }
            $plan = CancellationPlan::for($subject, lock: true);
            if ($plan->block) {
                throw new DomainException($plan->block);
            }
            if ($plan->key() !== $locked->kind.':'.$locked->subject_id || abs($plan->amount() - (float) $locked->amount) >= 0.01) {
                throw new DomainException('Transaksi ini berubah sejak diajukan. Tolak permintaan ini lalu ajukan ulang.');
            }

            $effects = $plan->effects();
            $locked->update([
                'status' => PaymentCancellation::STATUS_APPROVED,
                'payment_snapshot' => $plan->subject->getAttributes(),
                'decided_by' => $user->id,
                'decided_at' => now(),
                'decision_note' => $note,
            ]);
            $this->execute($plan, $locked, $user);

            $this->audit->record('payment.cancelled', 'payments', $locked, [
                'jenis' => $locked->kindLabel(),
                'subject_id' => $locked->subject_id,
                'amount' => (float) $locked->amount,
            ], [
                'dampak' => $effects,
                'reason' => $locked->reason,
                'note' => $note,
            ], $locked->kindLabel().' '.$locked->invoice_number, ['billing_id' => $locked->billing_id, 'customer_id' => $locked->customer_id]);

            return $locked;
        });

        ApprovalDecided::dispatch('payment_cancellation', $result->id, 'approved', $user->id, $note);

        return $result->refresh();
    }

    private function execute(CancellationPlan $plan, PaymentCancellation $cancellation, User $user): void
    {
        $this->markOrigins($plan, $cancellation, $user);

        // Pemakaian saldo dulu: barisnya menunjuk ke pembayaran & deposit yang akan dihapus.
        foreach ($plan->allocations as $allocation) {
            $payment = Payment::query()->findOrFail($allocation->payment_id);
            $this->archive($cancellation, CancelledTransaction::ALLOCATION, $payment, $payment->reference_number, $payment->payment_date,
                ['payment' => $payment->getAttributes(), 'allocation' => $allocation->getAttributes()]);
            // Lewat query: model alokasi & refund menolak dihapus di luar pembatalan.
            DepositAllocation::query()->whereKey($allocation->id)->delete();
            $payment->delete();
        }
        foreach ($plan->refunds as $refund) {
            $this->archive($cancellation, $refund->service_refund_id ? CancelledTransaction::REFUND_PART : CancelledTransaction::REFUND,
                $refund, $refund->deposit?->deposit_number, $refund->refund_date);
            $deposit = CustomerDeposit::query()->whereKey($refund->customer_deposit_id)->lockForUpdate()->firstOrFail();
            $deposit->update(['refunded_amount' => round((float) $deposit->refunded_amount - (float) $refund->amount, 2)]);
            DepositRefund::query()->whereKey($refund->id)->delete();
        }
        foreach ($plan->deposits as $deposit) {
            $this->archive($cancellation, $deposit->is_cash ? CancelledTransaction::DEPOSIT : CancelledTransaction::BALANCE,
                $deposit, $deposit->deposit_number, $deposit->received_date);
            $deposit->delete();
        }
        foreach ($plan->payments as $payment) {
            $this->archive($cancellation, CancelledTransaction::PAYMENT, $payment, $payment->billing?->invoice_number, $payment->book_date ?? $payment->payment_date);
            $payment->delete();
        }

        foreach ($plan->billings as $row) {
            if ($row['reopens']) {
                // Lewat Eloquent: observer Billing ikut membatalkan revenue share yang belum dicairkan.
                $row['billing']->update(['status' => Billing::STATUS_UNPAID, 'paid_at' => null, 'updated_by' => $user->id]);
            }
        }

        // Dokumen berstatus: yang lama tetap "dibatalkan", penggantinya masuk antrean bayar.
        if ($plan->subject instanceof ServiceRefund) {
            app(ServiceRefundService::class)->cancelPaid($plan->subject, $cancellation->reason, $user->id);
        } elseif ($plan->subject instanceof RevenueShare) {
            app(RevenueShareService::class)->cancelPaid($plan->subject, $cancellation->reason, $user->id);
        }
    }

    /** Kwitansi kasir, setoran kolektor, dan konfirmasi mitra asal pembayaran ini ditandai dibatalkan. */
    private function markOrigins(CancellationPlan $plan, PaymentCancellation $cancellation, User $user): void
    {
        if ($plan->subject instanceof CashierReceipt) {
            $plan->subject->update(['cancelled_at' => now(), 'cancelled_by' => $user->id, 'cancel_reason' => $cancellation->reason]);
        }

        $ids = $plan->payments->pluck('id');
        $note = Str::limit('Dibatalkan: '.$cancellation->reason, 490);
        CollectionReceipt::query()->whereIn('payment_id', $ids)->get()
            ->each(fn (CollectionReceipt $r) => $r->update(['status' => CollectionReceipt::STATUS_CANCELLED, 'review_note' => $note]));
        MitraPaymentConfirmation::query()->whereIn('payment_id', $ids)->get()
            ->each(fn (MitraPaymentConfirmation $c) => app(MitraPaymentConfirmationService::class)->void($c, $user, $note));
    }

    /** @param  array<string, mixed>|null  $snapshot */
    private function archive(PaymentCancellation $cancellation, string $source, Model $row, ?string $number, CarbonInterface $date, ?array $snapshot = null): void
    {
        CancelledTransaction::create([
            'payment_cancellation_id' => $cancellation->id,
            'source' => $source,
            'original_id' => $row->getKey(),
            'customer_id' => $cancellation->customer_id,
            'number' => $number,
            'transaction_date' => $date->toDateString(),
            'amount' => $row->amount,
            'snapshot' => $snapshot ?? $row->getAttributes(),
            'cancelled_at' => $cancellation->decided_at,
        ]);
    }

    public function reject(PaymentCancellation $cancellation, User $user, string $note): PaymentCancellation
    {
        $this->ensureApprover($cancellation, $user);

        $done = DB::transaction(function () use ($cancellation, $user, $note) {
            $locked = PaymentCancellation::query()->whereKey($cancellation->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PaymentCancellation::STATUS_PENDING) {
                throw new DomainException('Permintaan ini sudah diputuskan.');
            }

            $locked->update([
                'status' => PaymentCancellation::STATUS_REJECTED,
                'decided_by' => $user->id,
                'decided_at' => now(),
                'decision_note' => $note,
            ]);

            return $locked;
        });

        $this->audit->record('payment.cancellation_rejected', 'payments', $done, null,
            ['jenis' => $done->kindLabel(), 'subject_id' => $done->subject_id, 'note' => $note], $done->kindLabel().' '.$done->invoice_number,
            ['billing_id' => $done->billing_id, 'customer_id' => $done->customer_id]);
        ApprovalDecided::dispatch('payment_cancellation', $done->id, 'rejected', $user->id, $note);

        return $done;
    }

    private function ensureApprover(PaymentCancellation $cancellation, User $user): void
    {
        if (! self::canDecide($user, $cancellation->kind, $cancellation->customer_id)) {
            throw new DomainException('Pembatalan transaksi mitra harus disetujui superadmin / owner.');
        }
    }
}
