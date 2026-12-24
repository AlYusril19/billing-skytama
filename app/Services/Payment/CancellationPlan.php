<?php

namespace App\Services\Payment;

use App\Models\Billing;
use App\Models\CashierReceipt;
use App\Models\CustomerDeposit;
use App\Models\DepositAllocation;
use App\Models\DepositRefund;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Models\PaymentCancellation;
use App\Models\RevenueShare;
use App\Models\ServiceRefund;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Isi satu pembatalan: baris apa saja yang ikut batal, tagihan mana yang terbuka lagi, dan alasan bila tidak boleh.
 * Dipakai form, daftar persetujuan, dan eksekusi, jadi yang dilihat penyetuju sama dengan yang dijalankan.
 *
 * Satu penerimaan uang dibatalkan utuh: kelebihan bayar (tagihan lain + saldonya) dan kwitansi kasir. Saldo yang sudah
 * dipakai ikut ditarik dari tagihannya; saldo yang sudah di-refund harus dibatalkan refund-nya dulu.
 */
class CancellationPlan
{
    /** Awalan receipt_group kelebihan bayar (PaymentService::recordWithExcess). */
    private const EXCESS_GROUP = 'lebih-';

    /** Saldo yang uangnya diterima langsung sebagai deposit. */
    private const DEPOSIT_SOURCES = ['manual', 'first_billing'];

    public string $kind;

    /** Transaksi utama: pembayaran pertama kelompoknya, kwitansi, deposit, refund, atau revenue share. */
    public Model $subject;

    /** @var Collection<int, Payment> uang yang diterima untuk tagihan */
    public Collection $payments;

    /** @var Collection<int, CustomerDeposit> */
    public Collection $deposits;

    /** @var Collection<int, DepositAllocation> pemakaian saldo dari */
    public Collection $allocations;

    /** @var Collection<int, DepositRefund> */
    public Collection $refunds;

    /** @var list<array{billing: Billing, removed: float, paid_after: float, reopens: bool}> */
    public array $billings = [];

    /** Alasan tidak bisa dibatalkan, atau null bila boleh. */
    public ?string $block = null;

    /** @param  bool  $lock  true saat dieksekusi: semua baris dikunci dan dibaca dari data terbaru */
    private function __construct(private bool $lock)
    {
        $this->payments = collect();
        $this->deposits = collect();
        $this->allocations = collect();
        $this->refunds = collect();
    }

    public static function for(Model $transaction, bool $lock = false): self
    {
        $plan = new self($lock);
        match (true) {
            $transaction instanceof Payment => $plan->fromPayment($transaction),
            $transaction instanceof CashierReceipt => $plan->fromCashier($transaction),
            $transaction instanceof CustomerDeposit => $plan->fromDeposit($transaction),
            $transaction instanceof DepositRefund => $plan->fromRefund($transaction),
            $transaction instanceof ServiceRefund => $plan->fromServiceRefund($transaction),
            $transaction instanceof RevenueShare => $plan->fromRevenueShare($transaction),
            default => throw new InvalidArgumentException('Jenis transaksi tidak bisa dibatalkan.'),
        };
        $plan->expand();

        return $plan;
    }

    /** Kunci permintaan: sama untuk semua baris dari satu penerimaan uang. */
    public function key(): string
    {
        return $this->kind.':'.$this->subject->getKey();
    }

    public function amount(): float
    {
        return round(match ($this->kind) {
            PaymentCancellation::KIND_REFUND, PaymentCancellation::KIND_SERVICE_REFUND, PaymentCancellation::KIND_REVENUE_SHARE => (float) $this->subject->amount,
            default => (float) $this->payments->sum('amount') + (float) $this->deposits->sum('amount'),
        }, 2);
    }

    public function customerId(): ?int
    {
        return match (true) {
            $this->subject instanceof Payment => $this->subject->billing?->customer_id,
            $this->subject instanceof DepositRefund => $this->subject->deposit?->customer_id,
            default => $this->subject->customer_id,
        };
    }

    public function number(): ?string
    {
        return match (true) {
            $this->subject instanceof Payment => $this->subject->billing?->invoice_number,
            $this->subject instanceof CashierReceipt => $this->subject->receipt_number,
            $this->subject instanceof CustomerDeposit => $this->subject->deposit_number,
            $this->subject instanceof DepositRefund => $this->subject->deposit?->deposit_number,
            $this->subject instanceof ServiceRefund => $this->subject->refund_number,
            default => $this->subject->number,
        };
    }

    public function date(): string
    {
        $s = $this->subject;

        return (match (true) {
            $s instanceof Payment => $s->payment_date,
            $s instanceof CashierReceipt => $s->received_at,
            $s instanceof CustomerDeposit => $s->received_date,
            $s instanceof DepositRefund => $s->refund_date,
            $s instanceof ServiceRefund => $s->paid_date ?? $s->created_at,
            default => $s->paid_at ?? $s->created_at,
        })->toDateString();
    }

    public function method(): ?string
    {
        return match (true) {
            $this->subject instanceof CashierReceipt => 'cash',
            $this->subject instanceof RevenueShare => $this->subject->payout_method,
            default => $this->subject->payment_method,
        };
    }

    /** Dampak untuk dibaca pengaju & penyetuju. @return list<string> */
    public function effects(): array
    {
        $rp = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
        $lines = [];
        foreach ($this->billings as $row) {
            $lines[] = "Tagihan {$row['billing']->invoice_number}: pembayaran {$rp($row['removed'])} dibatalkan"
                .($row['reopens'] ? ', kembali belum lunas.' : '.');
        }
        foreach ($this->deposits as $deposit) {
            $used = $this->allocations->where('customer_deposit_id', $deposit->id)->sum('amount');
            $lines[] = "Saldo {$deposit->deposit_number} {$rp($deposit->amount)} ditarik"
                .($used > 0 ? ", termasuk {$rp($used)} yang sudah dipakai membayar tagihan." : '.');
        }
        foreach ($this->refunds->groupBy('customer_deposit_id') as $refunds) {
            $lines[] = "Saldo {$refunds->first()->deposit?->deposit_number} kembali bertambah {$rp($refunds->sum('amount'))}.";
        }
        if (in_array($this->kind, [PaymentCancellation::KIND_SERVICE_REFUND, PaymentCancellation::KIND_REVENUE_SHARE], true)) {
            $lines[] = "{$this->number()} tetap tercatat sebagai dibatalkan, dan antrean bayar baru {$rp($this->amount())} dibuat.";
        }

        return $lines;
    }

    /* ------------------------------------------------------------------
     | Asal transaksi
     * ------------------------------------------------------------------ */

    private function fromPayment(Payment $payment): void
    {
        if ($payment->cashier_receipt_id !== null && $receipt = CashierReceipt::find($payment->cashier_receipt_id)) {
            $this->fromCashier($receipt);

            return;
        }

        $this->kind = PaymentCancellation::KIND_PAYMENT;
        $this->subject = $payment;
        $this->payments = collect([$payment]);
        $method = (string) $payment->payment_method;

        if ($method === Payment::METHOD_DEPOSIT) {
            $this->block('Pembayaran ini memakai saldo deposit, bukan uang baru; batalkan depositnya lewat menu Deposit.');
        } elseif ($method === 'duitku' || $payment->online_payment_id !== null || $this->isOnline($payment)) {
            $this->block('Pembayaran online (Duitku) tidak bisa dibatalkan.');
        } elseif (! array_key_exists($method, Payment::METHODS)) {
            $this->block('Metode pembayaran ini tidak dikenal sehingga tidak bisa dibatalkan.');
        } elseif (str_starts_with((string) $payment->receipt_group, self::EXCESS_GROUP)) {
            $this->payments = $this->get(Payment::query()->where('receipt_group', $payment->receipt_group)->orderBy('id'));
            $this->deposits = $this->get(CustomerDeposit::query()->where('receipt_group', $payment->receipt_group)->orderBy('id'));
            $this->subject = $this->payments->first() ?? $payment;
        } elseif (CustomerDeposit::where('payment_id', $payment->id)->exists()) {
            $this->block('Kelebihan pembayaran lama ini sudah menjadi saldo deposit dan tidak tercatat satu kelompok; tidak bisa dibatalkan.');
        }
    }

    private function isOnline(Payment $payment): bool
    {
        return OnlinePayment::where('payment_id', $payment->id)->exists();
    }

    private function fromCashier(CashierReceipt $receipt): void
    {
        $this->kind = PaymentCancellation::KIND_CASHIER;
        $this->subject = $receipt;
        if ($receipt->isCancelled()) {
            $this->block("Kwitansi {$receipt->receipt_number} sudah dibatalkan.");
        }
        $this->payments = $this->get(Payment::query()->where('cashier_receipt_id', $receipt->id)->orderBy('id'));
        $this->deposits = $receipt->customer_deposit_id ? $this->get(CustomerDeposit::query()->whereKey($receipt->customer_deposit_id)) : collect();
        if (abs($this->amount() - $receipt->cashKept()) >= 0.01) {
            $this->block('Rincian kwitansi ini tidak lengkap lagi; tidak bisa dibatalkan.');
        }
    }

    private function fromDeposit(CustomerDeposit $deposit): void
    {
        if ($receipt = CashierReceipt::where('customer_deposit_id', $deposit->id)->first()) {
            $this->fromCashier($receipt);

            return;
        }
        if (str_starts_with((string) $deposit->receipt_group, self::EXCESS_GROUP)
            && $payment = Payment::where('receipt_group', $deposit->receipt_group)->orderBy('id')->first()) {
            $this->fromPayment($payment);

            return;
        }

        $this->kind = PaymentCancellation::KIND_DEPOSIT;
        $this->subject = $deposit;
        $this->deposits = $this->get(CustomerDeposit::query()->whereKey($deposit->id));

        if ($deposit->online_payment_id !== null || $deposit->payment_method === 'duitku') {
            $this->block('Saldo dari pembayaran online (Duitku) tidak bisa dibatalkan.');
        } elseif ($deposit->source === 'revenue_share') {
            $this->block('Saldo ini berasal dari revenue share; batalkan pencairan revenue share-nya.');
        } elseif (! $deposit->is_cash || ! in_array($deposit->source, self::DEPOSIT_SOURCES, true)) {
            $this->block('Hanya deposit dari uang yang diterima langsung yang bisa dibatalkan ('.$deposit->sourceLabel().').');
        }
    }

    private function fromRefund(DepositRefund $refund): void
    {
        if ($refund->service_refund_id !== null) {
            $this->fromServiceRefund(ServiceRefund::findOrFail($refund->service_refund_id));

            return;
        }
        $this->kind = PaymentCancellation::KIND_REFUND;
        $this->subject = $refund;
        $this->refunds = collect([$refund]);
    }

    private function fromServiceRefund(ServiceRefund $refund): void
    {
        $this->kind = PaymentCancellation::KIND_SERVICE_REFUND;
        $this->subject = $refund;
        $this->refunds = $this->get(DepositRefund::query()->where('service_refund_id', $refund->id)->orderBy('id'));

        if ($refund->status !== ServiceRefund::STATUS_PAID) {
            $this->block('Hanya refund yang sudah dibayar yang dibatalkan di sini.');
        } elseif (abs((float) $this->refunds->sum('amount') - (float) $refund->amount) >= 0.01) {
            $this->block('Refund lama ini tidak punya rincian saldo asalnya; tidak bisa dibatalkan.');
        }
    }

    private function fromRevenueShare(RevenueShare $share): void
    {
        $this->kind = PaymentCancellation::KIND_REVENUE_SHARE;
        $this->subject = $share;

        if ($share->status !== RevenueShare::STATUS_PAID) {
            $this->block('Hanya revenue share yang sudah dicairkan yang dibatalkan di sini.');
        } elseif ($share->payout_method === 'deposit') {
            $this->deposits = $this->get(CustomerDeposit::query()->where('idempotency_key', 'revenue-share:'.$share->id));
            if ($this->deposits->isEmpty()) {
                $this->block('Saldo dari revenue share lama ini dicatat manual; tidak bisa dibatalkan otomatis.');
            }
        }
    }

    /* ------------------------------------------------------------------
     | Dampak
     * ------------------------------------------------------------------ */

    private function expand(): void
    {
        $this->allocations = $this->get(DepositAllocation::query()->whereIn('customer_deposit_id', $this->deposits->pluck('id'))->orderBy('id'));

        // Saldo yang sudah keluar lagi sebagai uang: refund-nya harus dibatalkan lebih dulu.
        $refund = DepositRefund::query()->whereIn('customer_deposit_id', $this->deposits->pluck('id'))->with('deposit', 'serviceRefund')->first();
        if ($refund) {
            $this->block('Saldo '.$refund->deposit?->deposit_number.' sudah di-refund'
                .($refund->serviceRefund ? ' lewat '.$refund->serviceRefund->refund_number : '').'; batalkan refund itu dulu.');
        }

        $removed = $this->payments->map(fn (Payment $p) => [$p->billing_id, (float) $p->amount])
            ->concat($this->allocations->map(fn (DepositAllocation $a) => [$a->billing_id, (float) $a->amount]))
            ->groupBy(0)->map(fn (Collection $rows) => round($rows->sum(1), 2));
        if ($removed->isEmpty()) {
            return;
        }

        foreach ($this->get(Billing::withTrashed()->whereIn('id', $removed->keys())->orderBy('id')) as $billing) {
            $paid = (float) $this->get($billing->payments())->sum('amount');
            $after = round($paid - $removed[$billing->id], 2);
            if ($after < 0) {
                $this->block("Tagihan {$billing->invoice_number} pernah disesuaikan dan sebagian pembayarannya sudah dipindah ke saldo; tidak bisa dibatalkan.");
            }
            $this->billings[] = [
                'billing' => $billing,
                'removed' => $removed[$billing->id],
                'paid_after' => $after,
                'reopens' => $billing->status === Billing::STATUS_PAID && $after < round((float) $billing->total_amount, 2),
            ];
        }

        // Dikunci juga: pencairan yang sedang berjalan bersamaan menunggu, lalu melihat status terbarunya.
        $paidShare = $this->get(RevenueShare::query()->whereIn('billing_id', $removed->keys()))->firstWhere('status', RevenueShare::STATUS_PAID);
        if ($paidShare) {
            $this->block("Revenue share mitra {$paidShare->number} untuk tagihan {$paidShare->invoice_number} sudah dicairkan; batalkan pencairannya dulu.");
        }
    }

    /** Alasan pertama yang ditemukan yang dipakai. */
    private function block(string $reason): void
    {
        $this->block ??= $reason;
    }

    private function get($query): Collection
    {
        return $query->when($this->lock, fn ($q) => $q->lockForUpdate())->get()->toBase();
    }
}
