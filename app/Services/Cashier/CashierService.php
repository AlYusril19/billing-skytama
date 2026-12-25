<?php

namespace App\Services\Cashier;

use App\Models\Billing;
use App\Models\CashierReceipt;
use App\Models\Customer;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Deposit\DepositService;
use App\Services\Payment\PaymentService;
use App\Services\Receipts\ReceiptPrintGuard;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kasir loket: pembayaran TUNAI di kantor, langsung sah (tanpa pengesahan seperti kolektif).
 *
 * Satu transaksi → satu kwitansi (KWK-yymmdd-nnnn). Uang dipakai untuk tagihan yang
 * dipilih, jatuh tempo terlama dulu; tagihan terakhir boleh terbayar sebagian.
 * Kelebihan uang menjadi kembalian, atau — bila diminta & tidak ada tunggakan
 * tersisa — dititipkan sebagai deposit.
 */
class CashierService
{
    public function __construct(
        private PaymentService $payments,
        private DepositService $deposits,
        private AuditLogger $audit,
    ) {}

    /** Cari pelanggan untuk loket (nama KTP / alias / kode / No. HP / desa). */
    public function searchCustomers(string $term, int $limit = 20): Collection
    {
        $term = trim($term);
        if (mb_strlen($term) < 2) {
            return collect();
        }

        $customers = Customer::query()
            ->where(fn ($q) => $q->search($term)->orWhere('village', 'like', "%{$term}%"))
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'customer_code', 'name', 'alias', 'phone', 'village', 'status']);

        $outstanding = $this->outstandingByCustomer($customers->pluck('id')->all());

        return $customers->map(fn (Customer $c) => [
            'id' => $c->id,
            'text' => $c->displayName().' — '.$c->customer_code,
            'name' => $c->name,
            'alias' => $c->alias,
            'code' => $c->customer_code,
            'village' => $c->village,
            'phone' => $c->phone,
            'outstanding' => $outstanding[$c->id]['amount'] ?? 0,
            'bills' => $outstanding[$c->id]['count'] ?? 0,
        ]);
    }

    /** Tagihan belum lunas pelanggan, jatuh tempo terlama dulu. */
    public function unpaidBillings(Customer $customer): Collection
    {
        return Billing::query()
            ->where('customer_id', $customer->id)
            ->unpaid()
            ->with('billingPeriod:id,year,month')
            ->withSum('payments', 'amount')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->filter(fn (Billing $b) => $b->outstandingAmount() > 0)
            ->values();
    }

    /**
     * @param  list<int>  $billingIds  tagihan yang dibayar (milik pelanggan ini)
     * @param  ?string  $clientUuid  kunci idempotency dari APK: UUID yang sama → kwitansi yang sama (tidak bayar dua kali)
     *
     * @throws ValidationException
     */
    public function pay(Customer $customer, array $billingIds, float $cashReceived, bool $toDeposit, User $cashier, ?string $notes = null, ?string $clientUuid = null): CashierReceipt
    {
        $clientUuid = $clientUuid !== null ? strtolower($clientUuid) : null;
        if ($clientUuid !== null && ($existing = $this->existingForUuid($clientUuid, $cashier))) {
            return $existing;
        }

        try {
            return $this->payOnce($customer, $billingIds, $cashReceived, $toDeposit, $cashier, $notes, $clientUuid);
        } catch (UniqueConstraintViolationException $e) {
            // Dua kiriman bersamaan dengan UUID sama: yang kalah mengembalikan kwitansi yang menang.
            if ($clientUuid !== null && ($existing = $this->existingForUuid($clientUuid, $cashier))) {
                return $existing;
            }
            throw $e;
        }
    }

    /** Transaksi yang sudah tersimpan untuk UUID ini (ditandai duplicate = true). */
    private function existingForUuid(string $clientUuid, User $cashier): ?CashierReceipt
    {
        $existing = CashierReceipt::query()->where('client_uuid', $clientUuid)->first();
        if (! $existing) {
            return null;
        }
        if ($existing->cashier_user_id !== $cashier->id) {
            throw ValidationException::withMessages(['client_uuid' => 'ID transaksi sudah dipakai. Ulangi transaksi.']);
        }
        $this->audit->record('cashier.payment_duplicate', 'payments', $existing, null, ['client_uuid' => $clientUuid],
            'Kiriman ulang pembayaran kasir '.$existing->receipt_number.' diabaikan (sudah tersimpan)');

        $existing = $existing->fresh(['customer', 'cashier']);
        $existing->setAttribute('duplicate', true);

        return $existing;
    }

    private function payOnce(Customer $customer, array $billingIds, float $cashReceived, bool $toDeposit, User $cashier, ?string $notes, ?string $clientUuid): CashierReceipt
    {
        $cashReceived = round($cashReceived, 2);
        if ($cashReceived <= 0) {
            throw ValidationException::withMessages(['cash_received' => 'Isi uang yang diterima dari pelanggan.']);
        }

        $receipt = DB::transaction(function () use ($customer, $billingIds, $cashReceived, $toDeposit, $cashier, $notes, $clientUuid) {
            // Kunci pelanggan: dua kasir tidak bisa memproses pelanggan yang sama bersamaan.
            Customer::query()->whereKey($customer->id)->lockForUpdate()->first();

            $bills = Billing::query()
                ->where('customer_id', $customer->id)
                ->whereIn('id', array_map('intval', $billingIds))
                ->unpaid()
                ->withSum('payments', 'amount')
                ->orderBy('due_date')->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->filter(fn (Billing $b) => $b->outstandingAmount() > 0)
                ->values();

            if (count(array_unique($billingIds)) !== $bills->count()) {
                throw ValidationException::withMessages(['billing_ids' => 'Ada tagihan yang sudah lunas atau bukan milik pelanggan ini. Muat ulang halaman.']);
            }
            if ($bills->isEmpty() && ! $toDeposit) {
                throw ValidationException::withMessages(['billing_ids' => 'Pilih minimal satu tagihan yang dibayar.']);
            }

            $selectedTotal = round($bills->sum(fn (Billing $b) => $b->outstandingAmount()), 2);
            $toBills = min($cashReceived, $selectedTotal);
            $leftover = round($cashReceived - $toBills, 2);
            $depositAmount = $toDeposit ? $leftover : 0.0;
            $change = $toDeposit ? 0.0 : $leftover;

            $receipt = CashierReceipt::create([
                'receipt_number' => $this->nextNumber(now()),
                'client_uuid' => $clientUuid,
                'customer_id' => $customer->id,
                'cashier_user_id' => $cashier->id,
                'received_at' => now(),
                'cash_received' => $cashReceived,
                'change_amount' => $change,
                'items' => [],
                'notes' => $notes,
            ]);

            // Tanggal uang masuk kas untuk finance, dalam WIB: server UTC baru berganti hari pukul 07.00 WIB.
            // payment_date tetap memakai hari server (laporan billing).
            $bookDate = now(ReceiptPrintGuard::OFFICE_TIMEZONE)->toDateString();

            $items = [];
            $remaining = $toBills;
            foreach ($bills as $bill) {
                if ($remaining <= 0) {
                    break;
                }
                $outstanding = $bill->outstandingAmount();
                $amount = round(min($remaining, $outstanding), 2);

                $payment = $this->payments->record($bill, [
                    'amount' => $amount,
                    'payment_date' => today()->toDateString(),
                    'book_date' => $bookDate,
                    'payment_method' => 'cash',
                    'reference_number' => $receipt->receipt_number,
                    'notes' => 'Loket kasir '.$receipt->receipt_number,
                    'receipt_group' => 'kasir-'.$receipt->id,
                ], $cashier->id);
                $payment->forceFill(['cashier_receipt_id' => $receipt->id])->saveQuietly();

                $bill->loadMissing('billingPeriod:id,year,month');
                $items[] = [
                    'billing_id' => $bill->id,
                    'payment_id' => $payment->id,
                    'invoice_number' => $bill->invoice_number,
                    'period' => $bill->billingPeriod
                        ? Carbon::create($bill->billingPeriod->year, $bill->billingPeriod->month, 1)->translatedFormat('F Y')
                        : $bill->period_start?->translatedFormat('F Y'),
                    'package' => $bill->package_name,
                    'amount' => $amount,
                    'outstanding_after' => round($outstanding - $amount, 2),
                    'paid_off' => $amount >= $outstanding,
                ];
                $remaining = round($remaining - $amount, 2);
            }

            $deposit = null;
            if ($depositAmount > 0) {
                // Sumber "manual": ditolak bila masih ada tunggakan (harus dilunasi dulu).
                $deposit = $this->deposits->record($customer, [
                    'amount' => $depositAmount,
                    'source' => 'manual',
                    'payment_method' => 'cash',
                    'reference_number' => $receipt->receipt_number,
                    'received_date' => $bookDate,
                    'notes' => 'Titipan di loket kasir '.$receipt->receipt_number,
                    'receipt_group' => 'kasir-'.$receipt->id,
                ], $cashier->id);
            }

            $receipt->update([
                'total_paid' => round($toBills, 2),
                'deposit_amount' => $depositAmount,
                'customer_deposit_id' => $deposit?->id,
                'items' => $items,
            ]);

            $this->audit->record('cashier.payment', 'payments', $receipt, null, [
                'receipt_number' => $receipt->receipt_number,
                'cash_received' => $cashReceived,
                'total_paid' => round($toBills, 2),
                'deposit' => $depositAmount,
                'change' => $change,
                'invoices' => array_column($items, 'invoice_number'),
            ], 'Kasir '.$receipt->receipt_number.' — '.$customer->displayName(), ['customer_id' => $customer->id]);

            return $receipt;
        });

        return $receipt->fresh(['customer', 'cashier']);
    }

    /**
     * Laporan kas: ringkasan & daftar transaksi pada satu tanggal.
     *
     * @return array{date: CarbonInterface, receipts: Collection, summary: array, byCashier: Collection}
     */
    public function report(CarbonInterface $date, ?int $cashierId = null): array
    {
        $receipts = CashierReceipt::query()
            ->with(['customer:id,customer_code,name,alias,village', 'cashier:id,name'])
            ->whereDate('received_at', $date->toDateString())
            ->when($cashierId, fn ($q) => $q->where('cashier_user_id', $cashierId))
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->get();

        $summarize = fn (Collection $rows) => [
            'count' => $rows->count(),
            'customers' => $rows->pluck('customer_id')->unique()->count(),
            'bills' => $rows->sum(fn ($r) => count($r->items)),
            'total_paid' => round((float) $rows->sum('total_paid'), 2),
            'deposit' => round((float) $rows->sum('deposit_amount'), 2),
            'cash_kept' => round($rows->sum(fn ($r) => $r->cashKept()), 2),
            'cash_received' => round((float) $rows->sum('cash_received'), 2),
            'change' => round((float) $rows->sum('change_amount'), 2),
        ];

        // Kwitansi yang dibatalkan tetap ditampilkan, tetapi tidak dihitung.
        $valid = $receipts->reject(fn (CashierReceipt $r) => $r->isCancelled());

        return [
            'date' => $date,
            'receipts' => $receipts,
            'summary' => $summarize($valid),
            'byCashier' => $valid->groupBy('cashier_user_id')->map(fn ($rows) => ['name' => $rows->first()->cashier?->name] + $summarize($rows))->values(),
        ];
    }

    /** KWK-yymmdd-nnnn, berurutan per hari (dipanggil di dalam transaksi). */
    private function nextNumber(CarbonInterface $at): string
    {
        $prefix = 'KWK-'.$at->format('ymd').'-';
        $last = CashierReceipt::query()->where('receipt_number', 'like', $prefix.'%')
            ->lockForUpdate()->orderByDesc('receipt_number')->value('receipt_number');
        $seq = $last ? ((int) substr($last, -4)) + 1 : 1;

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    /** @return array<int, array{amount: float, count: int}> */
    private function outstandingByCustomer(array $customerIds): array
    {
        if ($customerIds === []) {
            return [];
        }

        $result = [];
        Billing::query()->whereIn('customer_id', $customerIds)->unpaid()->withSum('payments', 'amount')
            ->get(['id', 'customer_id', 'total_amount', 'status'])
            ->each(function (Billing $b) use (&$result) {
                $amount = $b->outstandingAmount();
                if ($amount <= 0) {
                    return;
                }
                $result[$b->customer_id]['amount'] = ($result[$b->customer_id]['amount'] ?? 0) + $amount;
                $result[$b->customer_id]['count'] = ($result[$b->customer_id]['count'] ?? 0) + 1;
            });

        return $result;
    }
}
