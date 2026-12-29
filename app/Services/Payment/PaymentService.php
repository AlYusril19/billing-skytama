<?php

namespace App\Services\Payment;

use App\Models\Billing;
use App\Models\CashAccount;
use App\Models\CompanyBankAccount;
use App\Models\CustomerDeposit;
use App\Models\Payment;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Deposit\DepositService;
use App\Services\Finance\CashHandoverService;
use App\Services\Finance\MoneyTrail;
use App\Services\Notification\BillingNotifier;
use App\Support\Banks;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pencatatan pembayaran billing (dipakai web & API).
 */
class PaymentService
{
    public function __construct(
        private BillingNotifier $notifier,
        private AuditLogger $audit,
    ) {}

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
                'online_payment_id' => $data['online_payment_id'] ?? null,
                'book_date' => $data['book_date'] ?? null,
            ] + self::bankFields($data) + MoneyTrail::incomingFields($data, $userId));

            if ($amount >= $remaining) {
                $locked->update([
                    'status' => Billing::STATUS_PAID,
                    'paid_at' => now(),
                    'updated_by' => $userId,
                ]);
            }

            $billing->setRawAttributes($locked->fresh()->getAttributes(), true);

            // Audit dalam transaksi yang sama: pembayaran & catatannya commit bersamaan.
            $this->audit->record('payment.recorded', 'payments', $payment, [
                'billing_status' => Billing::STATUS_UNPAID,
                'outstanding' => $remaining,
            ], [
                'amount' => $amount,
                'payment_date' => $data['payment_date'],
                'payment_method' => $data['payment_method'] ?? null,
                'reference_number' => $data['reference_number'] ?? null,
                'sender_bank' => $payment->sender_bank,
                'sender_bank_name' => $payment->sender_bank_name,
                'transfer_date' => $payment->transfer_date?->toDateString(),
                'destination_account_id' => $payment->destination_account_id,
                'billing_status' => $billing->status,
                'outstanding' => max($remaining - $amount, 0),
            ], $billing->invoice_number, ['billing_id' => $billing->id, 'customer_id' => $billing->customer_id]);

            return $payment;
        });
    }

    /**
     * Catat pembayaran yang boleh melebihi sisa tagihan.
     *
     * Urutan pemakaian uang: (1) tagihan ini dilunasi, (2) kelebihannya melunasi
     * tagihan lain customer yang belum lunas — jatuh tempo terlama dulu, masing-masing
     * dengan baris pembayaran sendiri (bukti bayar per tagihan), (3) baru sisanya
     * menjadi saldo deposit (sumber "overpayment").
     *
     * @return array{payment: Payment, others: list<array{invoice_number: string, billing_id: int, amount: float, paid_off: bool}>, deposit: ?CustomerDeposit}
     *
     * @throws ValidationException sisa untuk deposit tetapi $allowDeposit false
     */
    public function recordWithExcess(Billing $billing, array $data, ?int $userId = null, bool $allowDeposit = true): array
    {
        return DB::transaction(function () use ($billing, $data, $userId, $allowDeposit) {
            $locked = Billing::query()->whereKey($billing->getKey())->lockForUpdate()->firstOrFail();
            $remaining = $locked->outstandingAmount();
            $amount = round((float) $data['amount'], 2);
            $excess = round($amount - $remaining, 2);

            if ($excess <= 0 || $remaining <= 0) {
                return ['payment' => $this->record($billing, $data, $userId), 'others' => [], 'deposit' => null];
            }

            // Satu penerimaan uang bisa menjadi beberapa baris: semuanya berbagi kode kelompok (API finance).
            $data['receipt_group'] = 'lebih-'.Str::ulid();
            $payment = $this->record($billing, ['amount' => $remaining] + $data, $userId);
            [$others, $left] = $this->payOtherBillings($locked->customer_id, $locked->id, $excess, $data, $userId, 'Kelebihan pembayaran '.$locked->invoice_number);
            $deposit = null;

            if ($left > 0) {
                if (! $allowDeposit) {
                    throw ValidationException::withMessages([
                        'amount' => 'Setelah melunasi tagihan lain masih ada kelebihan Rp '.number_format($left, 0, ',', '.')
                            .' yang harus dicatat sebagai deposit, tetapi Anda tidak berhak mencatat deposit.',
                    ]);
                }

                $deposit = app(DepositService::class)->record($locked->customer, [
                    'amount' => $left,
                    'received_date' => $data['payment_date'],
                    'payment_method' => $data['payment_method'] ?? null,
                    'reference_number' => $data['reference_number'] ?? null,
                    'destination_account_id' => $payment->destination_account_id,
                    'customer_service_id' => $locked->customer_service_id,
                    'source' => 'overpayment',
                    'payment_id' => $payment->id,
                    'billing_id' => $locked->id,
                    'notes' => 'Kelebihan pembayaran '.$locked->invoice_number,
                    'idempotency_key' => 'overpayment:'.$payment->id,
                    'receipt_group' => $data['receipt_group'],
                    'proof_path' => $payment->proof_path,
                ], $userId);
            }

            return ['payment' => $payment, 'others' => $others, 'deposit' => $deposit];
        });
    }

    /**
     * Tagihan lain customer yang belum lunas (jatuh tempo terlama dulu) — dipakai juga
     * untuk pratinjau di form pembayaran.
     *
     * @return Collection<int, Billing>
     */
    public function otherUnpaidBillings(Billing|int $billing, ?int $exceptId = null)
    {
        $customerId = $billing instanceof Billing ? $billing->customer_id : $billing;
        $exceptId = $billing instanceof Billing ? $billing->getKey() : $exceptId;

        return Billing::query()
            ->where('customer_id', $customerId)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->unpaid()
            ->withSum('payments', 'amount')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->filter(fn (Billing $b) => $b->outstandingAmount() > 0)
            ->values();
    }

    /**
     * Lunasi tagihan belum lunas customer (jatuh tempo terlama dulu) dengan kelebihan
     * bayar; tiap tagihan mendapat baris pembayaran & bukti bayar sendiri.
     * Dipanggil di dalam transaksi.
     *
     * @return array{0: list<array{invoice_number: string, billing_id: int, amount: float, paid_off: bool}>, 1: float} [rincian, sisa]
     */
    public function payOtherBillings(int $customerId, ?int $exceptBillingId, float $amount, array $data, ?int $userId, string $note): array
    {
        $left = $amount;
        $paid = [];

        foreach ($this->otherUnpaidBillings($customerId, $exceptBillingId) as $other) {
            if ($left <= 0) {
                break;
            }

            $take = round(min($left, $other->outstandingAmount()), 2);
            $this->record($other, [
                'amount' => $take,
                'payment_date' => $data['payment_date'],
                'payment_method' => $data['payment_method'] ?? null,
                'reference_number' => $data['reference_number'] ?? null,
                'notes' => $note,
            ] + self::bankFields($data) + array_intersect_key($data, array_flip(['receipt_group', 'proof_path', 'online_payment_id'])), $userId);

            $paid[] = [
                'invoice_number' => $other->invoice_number,
                'billing_id' => $other->id,
                'amount' => $take,
                'paid_off' => $other->fresh()->status === Billing::STATUS_PAID,
            ];
            $left = round($left - $take, 2);
        }

        return [$paid, max(0, $left)];
    }

    /** Aturan validasi input pembayaran (web & API). $allowExcess: kelebihan jadi saldo. */
    public static function rules(float $remaining, bool $allowExcess = false): array
    {
        return [
            'amount' => array_merge(['required', 'numeric', 'min:1'], $allowExcess ? ['max:9999999999'] : ['max:'.$remaining]),
            'excess_to_deposit' => ['sometimes', 'boolean'],
            'payment_date' => ['required', 'date', 'before_or_equal:today'],
            'payment_method' => ['nullable', 'string', 'max:50'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ] + self::bankRules() + MoneyTrail::incomingRules();
    }

    /**
     * Info bank asal: hanya untuk metode transfer. Bank asal wajib; nomor referensi,
     * rekening & nama pengirim opsional (keputusan user 2026-11-28). Metode lain tidak
     * diwajibkan dan isian bank diabaikan.
     *
     * Rekening tujuan (rekening perusahaan penerima): wajib untuk transfer selama ada
     * rekening aktif (keputusan user 2026-12-09); $destinationRequired false = opsional
     * (setoran petugas kolektif). $keepDestinationId: rekening nonaktif yang sedang
     * dipakai pembayaran yang diubah tetap boleh dipilih.
     */
    public static function bankRules(string $methodField = 'payment_method', bool $destinationRequired = true, ?int $keepDestinationId = null): array
    {
        return [
            'destination_account_id' => self::destinationRule($methodField, $destinationRequired, $keepDestinationId),
            'sender_bank' => ['nullable', "required_if:{$methodField},".Payment::METHOD_TRANSFER, 'string', 'in:'.implode(',', Banks::codes())],
            'sender_bank_name' => ['nullable', 'required_if:sender_bank,'.Banks::OTHER, 'string', 'max:100'],
            'sender_account_number' => ['nullable', 'string', 'max:50'],
            'sender_account_name' => ['nullable', 'string', 'max:150'],
            'transfer_date' => ['nullable', 'date', 'before_or_equal:today'],
        ];
    }

    /** Aturan rekening tujuan (dipakai juga deposit). */
    public static function destinationRule(string $methodField = 'payment_method', bool $required = true, ?int $keepId = null): array
    {
        return array_values(array_filter([
            'nullable',
            $required && CompanyBankAccount::hasActive() ? "required_if:{$methodField},".Payment::METHOD_TRANSFER : null,
            'integer',
            Rule::exists('company_bank_accounts', 'id')->where(fn ($q) => $q->where(fn ($q) => $q
                ->where('is_active', true)->when($keepId, fn ($q, $id) => $q->orWhere('id', $id)))),
        ]));
    }

    public static function bankMessages(): array
    {
        return [
            'sender_bank.required_if' => 'Bank asal wajib diisi untuk pembayaran transfer bank.',
            'sender_bank.in' => 'Bank asal tidak dikenal. Pilih "Lainnya" lalu tulis nama banknya.',
            'sender_bank_name.required_if' => 'Tulis nama bank asal.',
            'destination_account_id.required_if' => 'Pilih rekening tujuan (rekening perusahaan yang menerima transfer).',
            'destination_account_id.exists' => 'Rekening tujuan tidak ditemukan atau sudah nonaktif.',
        ] + MoneyTrail::messages();
    }

    /** Kolom bank yang disimpan. Selain transfer: hanya rekening tujuan QRIS / lainnya (opsional). */
    public static function bankFields(array $data): array
    {
        if (($data['payment_method'] ?? null) !== Payment::METHOD_TRANSFER) {
            return self::destinationFields($data);
        }

        return self::destinationFields($data) + self::senderFields($data);
    }

    /** Rekening tujuan (rekening perusahaan) — transfer, QRIS, dan lainnya; tunai memakai kas. */
    public static function destinationFields(array $data): array
    {
        if (! in_array($data['payment_method'] ?? null, Payment::BANK_METHODS, true) || blank($data['destination_account_id'] ?? null)) {
            return [];
        }

        return ['destination_account_id' => (int) $data['destination_account_id']];
    }

    private static function senderFields(array $data): array
    {
        if (blank($data['sender_bank'] ?? null)) {
            return [];
        }
        $bank = (string) $data['sender_bank'];

        return [
            'sender_bank' => $bank,
            'sender_bank_name' => $bank === Banks::OTHER ? trim((string) ($data['sender_bank_name'] ?? '')) ?: null : null,
            'sender_account_number' => filled($data['sender_account_number'] ?? null) ? trim($data['sender_account_number']) : null,
            'sender_account_name' => filled($data['sender_account_name'] ?? null) ? trim($data['sender_account_name']) : null,
            'transfer_date' => $data['transfer_date'] ?? null ?: null,
        ];
    }

    /**
     * Verifikasi: tandai pembayaran cocok dengan mutasi / bukti bank. Tidak mengubah
     * nominal maupun status tagihan. Bisa dibatalkan (unverify) dengan catatan audit.
     */
    public function verify(Payment $payment, User $actor, ?string $note = null, bool $verified = true): Payment
    {
        return DB::transaction(function () use ($payment, $actor, $note, $verified) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $old = ['verified_at' => $locked->verified_at?->toDateTimeString(), 'verified_by' => $locked->verified_by];

            if ($verified === ($locked->verified_at !== null)) {
                return $locked;
            }

            $locked->forceFill(CashHandoverService::marks($verified, $actor, $note));
            // Tunai dari operator / kasir / owner: centang ini berarti uangnya sudah diterima finance.
            if ($locked->cash_holder_id !== null) {
                app(CashHandoverService::class)->ensureCanReceive($actor);
                $locked->cash_received_date = $verified ? CashHandoverService::today() : null;
            }
            $locked->save();

            $this->audit->record($verified ? 'payment.verified' : 'payment.unverified', 'payments', $locked, $old, [
                'verified_at' => $locked->verified_at?->toDateTimeString(),
                'verified_by' => $locked->verified_by,
                'note' => $note,
                'payment_method' => $locked->payment_method,
                'cash_holder_id' => $locked->cash_holder_id,
                'sender_bank' => $locked->sender_bank,
                'destination_account_id' => $locked->destination_account_id,
                'reference_number' => $locked->reference_number,
            ], $locked->billing?->invoice_number, ['billing_id' => $locked->billing_id], $actor);

            return $locked;
        });
    }

    /**
     * Ubah info pembayaran (metode transfer/tunai/QRIS/lainnya, bank asal, referensi,
     * rekening, tanggal transfer, catatan). Nominal, tanggal bayar & tagihan TIDAK bisa
     * diubah. Perubahan info membatalkan verifikasi sebelumnya (harus dicek ulang).
     */
    public function updateInfo(Payment $payment, array $data, User $actor): Payment
    {
        if (in_array($payment->payment_method, [Payment::METHOD_DEPOSIT, 'duitku'], true)) {
            throw new \DomainException('Pembayaran dari saldo deposit / online dicatat sistem dan tidak bisa diubah.');
        }

        return DB::transaction(function () use ($payment, $data, $actor) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $fields = ['payment_method', 'reference_number', 'notes', 'sender_bank', 'sender_bank_name', 'sender_account_number', 'sender_account_name', 'transfer_date', 'destination_account_id', 'cash_account_id', 'cash_holder_id', 'proof_path'];
            $old = collect($locked->only($fields))->map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v)->all();

            $bank = self::bankFields($data);
            $locked->fill([
                'payment_method' => $data['payment_method'],
                'reference_number' => $data['reference_number'] ?? null,
                'notes' => $data['notes'] ?? null,
                'sender_bank' => $bank['sender_bank'] ?? null,
                'sender_bank_name' => $bank['sender_bank_name'] ?? null,
                'sender_account_number' => $bank['sender_account_number'] ?? null,
                'sender_account_name' => $bank['sender_account_name'] ?? null,
                'transfer_date' => $bank['transfer_date'] ?? null,
                'destination_account_id' => $bank['destination_account_id'] ?? null,
                'cash_account_id' => $data['payment_method'] !== 'cash' ? null : ($locked->cash_account_id ?? CashAccount::defaultId()),
                // Tetap tunai: pemegangnya tidak berubah. Baru menjadi tunai: tanggungan yang mencatatnya.
                'cash_holder_id' => $data['payment_method'] === 'cash' && $locked->payment_method === 'cash' ? $locked->cash_holder_id
                    : CashHandoverService::holderFor($data['payment_method'], $locked->created_by),
                'proof_path' => $data['proof_path'] ?? $locked->proof_path,
            ]);
            $new = collect($locked->only($fields))->map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v)->all();

            if ($old === $new) {
                return $locked;
            }

            // Tunai yang sudah diterima finance tetap diterima: yang berubah hanya keterangannya.
            $stillReceived = $locked->cash_holder_id !== null && $locked->cash_received_date !== null;
            $wasVerified = $locked->verified_at !== null && ! $stillReceived;
            if ($wasVerified) {
                $locked->forceFill(['verified_at' => null, 'verified_by' => null, 'verification_note' => 'Verifikasi dibatalkan karena info pembayaran diubah', 'cash_received_date' => null]);
            }
            $locked->save();

            $this->audit->record('payment.updated', 'payments', $locked, array_diff_assoc($old, $new), array_diff_assoc($new, $old) + ($wasVerified ? ['verification_reset' => true] : []),
                $locked->billing?->invoice_number, ['billing_id' => $locked->billing_id], $actor);

            return $locked;
        });
    }
}
