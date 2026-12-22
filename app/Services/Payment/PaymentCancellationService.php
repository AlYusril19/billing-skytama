<?php

namespace App\Services\Payment;

use App\Events\NotificationCenter\ApprovalDecided;
use App\Events\NotificationCenter\ApprovalRequested;
use App\Models\Billing;
use App\Models\CollectionReceipt;
use App\Models\CustomerDeposit;
use App\Models\MitraPaymentConfirmation;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Models\PaymentCancellation;
use App\Models\RevenueShare;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Batalkan pembayaran yang salah input (permintaan owner 2026-12-22).
 *
 * - Hanya pembayaran INPUT MANUAL dari form pembayaran admin (tunai / transfer / QRIS / lainnya, termasuk
 *   pelunasan tagihan lain dari kelebihan bayar). Pembayaran dari sistem atau alur lain ditolak: saldo deposit,
 *   Duitku, Kasir Loket (punya kwitansi kas sendiri), setoran petugas kolektif, konfirmasi transfer mitra, dan
 *   pembayaran yang kelebihannya sudah menjadi saldo deposit.
 * - Diajukan admin (payments.manage) dengan alasan, dijalankan setelah disetujui superadmin / owner
 *   (payments.cancel-approve). Pengaju yang memegang izin persetujuan langsung dijalankan.
 * - Saat disetujui baris payments DIHAPUS (salinannya disimpan di payment_cancellations.payment_snapshot) dan
 *   tagihan yang sudah lunas kembali "belum lunas" bila sisa bayarnya kurang. Semua total & laporan otomatis ikut.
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

    public static function canRequest(?User $user): bool
    {
        return (bool) ($user?->can(self::REQUEST_PERMISSION) || self::canApprove($user));
    }

    /** Alasan pembayaran ini TIDAK bisa dibatalkan, atau null bila boleh. */
    public function blockReason(Payment $payment): ?string
    {
        if ($payment->payment_method === Payment::METHOD_DEPOSIT) {
            return 'Pembayaran dari saldo deposit dicatat sistem; batalkan lewat menu Deposit.';
        }
        if (! array_key_exists((string) $payment->payment_method, Payment::METHODS)) {
            return 'Hanya pembayaran input manual (tunai, transfer, QRIS, lainnya) yang bisa dibatalkan.';
        }
        if ($payment->cashier_receipt_id !== null) {
            return 'Pembayaran Kasir Loket punya kwitansi kas sendiri; belum bisa dibatalkan di sini.';
        }
        if (OnlinePayment::where('payment_id', $payment->id)->exists()) {
            return 'Pembayaran online (Duitku) tidak bisa dibatalkan.';
        }
        if (CollectionReceipt::where('payment_id', $payment->id)->exists()) {
            return 'Pembayaran ini berasal dari setoran petugas kolektif, bukan input manual.';
        }
        if (MitraPaymentConfirmation::where('payment_id', $payment->id)->exists()) {
            return 'Pembayaran ini berasal dari konfirmasi transfer mitra, bukan input manual.';
        }
        if (CustomerDeposit::where('payment_id', $payment->id)->exists()) {
            return 'Kelebihan pembayaran ini sudah menjadi saldo deposit; tidak bisa dibatalkan.';
        }
        if (RevenueShare::where('billing_id', $payment->billing_id)->where('status', RevenueShare::STATUS_PAID)->exists()) {
            return 'Revenue share mitra untuk tagihan ini sudah dicairkan.';
        }

        return null;
    }

    public function pendingFor(Payment $payment): ?PaymentCancellation
    {
        return PaymentCancellation::query()
            ->where('payment_id', $payment->id)
            ->where('status', PaymentCancellation::STATUS_PENDING)
            ->with('requester:id,name')
            ->first();
    }

    /** @throws DomainException */
    public function request(Payment $payment, string $reason, User $user): PaymentCancellation
    {
        if (! self::canRequest($user)) {
            throw new DomainException('Anda tidak berhak mengajukan pembatalan pembayaran.');
        }

        $cancellation = DB::transaction(function () use ($payment, $reason, $user) {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->first();
            if (! $locked) {
                throw new DomainException('Pembayaran tidak ditemukan (mungkin sudah dibatalkan).');
            }
            if ($block = $this->blockReason($locked)) {
                throw new DomainException($block);
            }
            if (PaymentCancellation::where('payment_id', $locked->id)->where('status', PaymentCancellation::STATUS_PENDING)->exists()) {
                throw new DomainException('Pembatalan pembayaran ini sudah diajukan dan menunggu persetujuan.');
            }

            $billing = $locked->billing;

            return PaymentCancellation::create([
                'payment_id' => $locked->id,
                'billing_id' => $locked->billing_id,
                'customer_id' => $billing?->customer_id,
                'invoice_number' => $billing?->invoice_number,
                'amount' => $locked->amount,
                'payment_date' => $locked->payment_date,
                'payment_method' => $locked->payment_method,
                'payment_snapshot' => $locked->getAttributes(),
                'reason' => $reason,
                'status' => PaymentCancellation::STATUS_PENDING,
                'requested_by' => $user->id,
            ]);
        });

        $this->audit->record('payment.cancellation_requested', 'payments', $cancellation, null, [
            'payment_id' => $cancellation->payment_id,
            'amount' => (float) $cancellation->amount,
            'reason' => $reason,
        ], $cancellation->invoice_number, ['billing_id' => $cancellation->billing_id, 'customer_id' => $cancellation->customer_id]);

        if (self::canApprove($user)) {
            return $this->approve($cancellation, $user, 'Diajukan & disetujui sendiri.');
        }

        // Notification Center: tugas persetujuan untuk pemegang payments.cancel-approve (superadmin / owner).
        ApprovalRequested::dispatch('payment_cancellation', $cancellation->id, $user->id);

        return $cancellation;
    }

    /** Setujui: pembayaran dihapus (dicek ulang), tagihan dibuka lagi bila sisa bayarnya kurang. */
    public function approve(PaymentCancellation $cancellation, User $user, ?string $note = null): PaymentCancellation
    {
        $this->ensureApprover($user);

        $result = DB::transaction(function () use ($cancellation, $user, $note) {
            $locked = PaymentCancellation::query()->whereKey($cancellation->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PaymentCancellation::STATUS_PENDING) {
                throw new DomainException('Permintaan ini sudah diputuskan.');
            }

            $payment = Payment::query()->whereKey($locked->payment_id)->lockForUpdate()->first();
            if (! $payment) {
                throw new DomainException('Pembayaran tidak ditemukan (mungkin sudah dibatalkan).');
            }
            if ($block = $this->blockReason($payment)) {
                throw new DomainException($block);
            }

            $billing = Billing::query()->whereKey($payment->billing_id)->lockForUpdate()->first();
            $statusBefore = $billing?->status;
            $snapshot = $payment->getAttributes();

            $payment->delete();

            if ($billing && $billing->status === Billing::STATUS_PAID) {
                $paid = round((float) $billing->payments()->sum('amount'), 2);
                if ($paid < round((float) $billing->total_amount, 2)) {
                    // Lewat Eloquent: observer Billing ikut membatalkan revenue share yang belum dicairkan.
                    $billing->update(['status' => Billing::STATUS_UNPAID, 'paid_at' => null, 'updated_by' => $user->id]);
                }
            }

            $locked->update([
                'status' => PaymentCancellation::STATUS_APPROVED,
                'payment_snapshot' => $snapshot,
                'decided_by' => $user->id,
                'decided_at' => now(),
                'decision_note' => $note,
            ]);

            $this->audit->record('payment.cancelled', 'payments', $locked, [
                'payment_id' => $snapshot['id'],
                'amount' => (float) $snapshot['amount'],
                'billing_status' => $statusBefore,
            ], [
                'billing_status' => $billing?->fresh()?->status,
                'reason' => $locked->reason,
                'note' => $note,
            ], $locked->invoice_number, ['billing_id' => $locked->billing_id, 'customer_id' => $locked->customer_id]);

            return $locked;
        });

        ApprovalDecided::dispatch('payment_cancellation', $result->id, 'approved', $user->id, $note);

        return $result->refresh();
    }

    public function reject(PaymentCancellation $cancellation, User $user, string $note): PaymentCancellation
    {
        $this->ensureApprover($user);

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
            ['payment_id' => $done->payment_id, 'note' => $note], $done->invoice_number,
            ['billing_id' => $done->billing_id, 'customer_id' => $done->customer_id]);
        ApprovalDecided::dispatch('payment_cancellation', $done->id, 'rejected', $user->id, $note);

        return $done;
    }

    private function ensureApprover(User $user): void
    {
        if (! self::canApprove($user)) {
            throw new DomainException('Pembatalan pembayaran harus disetujui superadmin / owner.');
        }
    }
}
