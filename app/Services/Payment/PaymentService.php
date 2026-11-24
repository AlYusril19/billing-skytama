<?php

namespace App\Services\Payment;

use App\Models\Billing;
use App\Models\Payment;
use App\Services\Notification\BillingNotifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pencatatan pembayaran billing (dipakai web & API).
 */
class PaymentService
{
    public function __construct(private BillingNotifier $notifier) {}

    /**
     * Catat satu pembayaran. Baris billing dikunci (lockForUpdate) agar dua
     * pembayaran bersamaan tidak melebihi total tagihan.
     *
     * @param  array{amount: numeric, payment_date: string, payment_method?: ?string, reference_number?: ?string, notes?: ?string}  $data
     *
     * @throws ValidationException
     */
    public function record(Billing $billing, array $data, ?int $userId = null): Payment
    {
        $payment = $this->recordInTransaction($billing, $data, $userId);

        // Bukti bayar (WA) & info admin (Telegram) diantrikan setelah commit;
        // kegagalan notifikasi tidak membatalkan pembayaran.
        rescue(fn () => $this->notifier->paymentReceived($payment));

        return $payment;
    }

    private function recordInTransaction(Billing $billing, array $data, ?int $userId): Payment
    {
        return DB::transaction(function () use ($billing, $data, $userId) {

            /** @var Billing $locked */
            $locked = Billing::query()
                ->whereKey($billing->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== Billing::STATUS_UNPAID) {
                throw ValidationException::withMessages([
                    'amount' => $locked->status === Billing::STATUS_PAID
                        ? 'Billing ini sudah lunas.'
                        : 'Billing ini dibatalkan dan tidak dapat dibayar.',
                ]);
            }

            $remaining = $locked->outstandingAmount();
            $amount = round((float) $data['amount'], 2);

            if ($amount <= 0 || $amount > $remaining) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal pembayaran harus antara 1 dan sisa tagihan ('
                        .number_format($remaining, 0, ',', '.').').',
                ]);
            }

            $payment = $locked->payments()->create([
                'amount' => $amount,
                'payment_date' => $data['payment_date'],
                'payment_method' => $data['payment_method'] ?? null,
                'reference_number' => $data['reference_number'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
            ]);

            if ($amount >= $remaining) {
                $locked->update([
                    'status' => Billing::STATUS_PAID,
                    'paid_at' => now(),
                    'updated_by' => $userId,
                ]);
            }

            $billing->setRawAttributes($locked->fresh()->getAttributes(), true);

            return $payment;
        });
    }

    /** Aturan validasi input pembayaran (web & API). */
    public static function rules(float $remaining): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:1', 'max:'.$remaining],
            'payment_date' => ['required', 'date', 'before_or_equal:today'],
            'payment_method' => ['nullable', 'string', 'max:50'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
