<?php

namespace App\Services\Billing;

use App\Models\Billing;
use App\Models\Customer;
use App\Services\Audit\AuditLogger;
use App\Services\Compensation\CompensationService;
use App\Services\Deposit\DepositService;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Hitung ulang nominal satu tagihan setelah prorata (suspend / restore) atau
 * kompensasi berubah.
 *
 *   total = langganan (setelah prorata) + biaya instalasi + pajak − kompensasi
 *
 * Pembayaran historis TIDAK diubah. Bila tagihan sudah dibayar melebihi total
 * baru, kelebihannya dipindahkan ke saldo deposit layanan dengan satu baris
 * payments negatif bermetode "deposit" (bukan uang masuk / keluar), sehingga
 * semua laporan yang menjumlah tabel payments tetap konsisten.
 */
class BillingAdjustmentService
{
    public function __construct(
        private AuditLogger $audit,
    ) {}

    /** Kunci customer lalu billing (urutan kunci sama dengan alokasi deposit). */
    public function lock(Billing $billing): Billing
    {
        Customer::withTrashed()->whereKey($billing->customer_id)->lockForUpdate()->first();

        return Billing::query()->whereKey($billing->getKey())->lockForUpdate()->firstOrFail();
    }

    /**
     * Wajib dipanggil di dalam transaksi setelah lock().
     *
     * @param  array<string, mixed>  $changes  kolom prorata baru (subscription_amount, billed_days, …)
     */
    public function recalculate(Billing $billing, string $reason, array $changes = [], ?int $userId = null): Billing
    {
        if ($billing->isOpening()) {
            throw new DomainException('Tagihan saldo awal '.$billing->invoice_number.' tidak dihitung ulang (nominal dari pembukuan lama).');
        }

        $userId ??= Auth::id();
        $before = [
            'subscription_amount' => $billing->subscriptionAmount(),
            'discount' => (float) $billing->discount,
            'total_amount' => (float) $billing->total_amount,
            'status' => $billing->status,
            'billed_days' => $billing->billed_days,
        ];

        $billing->fill($changes);
        $gross = round($billing->subscriptionAmount() + (float) $billing->installation_fee + (float) $billing->tax, 2);

        // Kompensasi tidak boleh membuat tagihan negatif: kelebihannya dikembalikan
        // ke kompensasi (dipakai di tagihan berikutnya).
        $compensations = app(CompensationService::class);
        $discount = $compensations->appliedTo($billing);
        if ($discount > $gross) {
            $compensations->release($billing, round($discount - $gross, 2));
            $discount = $compensations->appliedTo($billing);
        }

        $billing->discount = $discount;
        $billing->total_amount = max(0, round($gross - $discount, 2));
        $billing->updated_by = $userId ?? $billing->updated_by;
        $billing->save();

        if ($billing->status !== Billing::STATUS_CANCELLED) {
            $paid = round((float) $billing->payments()->sum('amount'), 2);
            $excess = round($paid - (float) $billing->total_amount, 2);

            if ($excess >= 0.01) {
                app(DepositService::class)->transferExcessFromBilling($billing, $excess, $reason, $userId);
                $paid = round($paid - $excess, 2);
            }

            $noDays = $billing->billed_days === 0;

            if ($noDays && $paid <= 0) {
                $billing->status = Billing::STATUS_CANCELLED; // tidak ada hari layanan sama sekali
            } elseif ((float) $billing->total_amount - $paid <= 0) {
                $billing->status = Billing::STATUS_PAID;
                $billing->paid_at ??= now();
            } else {
                $billing->status = Billing::STATUS_UNPAID;
                $billing->paid_at = null;
            }

            $billing->save();
        }

        $after = [
            'subscription_amount' => $billing->subscriptionAmount(),
            'discount' => (float) $billing->discount,
            'total_amount' => (float) $billing->total_amount,
            'status' => $billing->status,
            'billed_days' => $billing->billed_days,
        ];

        if ($after != $before) {
            $this->audit->record('billing.adjusted', 'billing', $billing, $before, $after, $billing->invoice_number.' — '.$reason);
        }

        return $billing;
    }

    /** Transaksi lengkap: kunci, hitung ulang, lalu bayar sisa dari saldo bila ada. */
    public function recalculateNow(Billing $billing, string $reason, array $changes = [], ?int $userId = null): Billing
    {
        $billing = DB::transaction(fn () => $this->recalculate($this->lock($billing), $reason, $changes, $userId));

        if ($billing->status === Billing::STATUS_UNPAID) {
            app(DepositService::class)->autoAllocate($billing, $userId);
        }

        return $billing->fresh();
    }
}
