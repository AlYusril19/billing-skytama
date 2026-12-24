<?php

namespace App\Services\RevenueShare;

use App\Models\Billing;
use App\Models\CustomerService;
use App\Models\RevenueShare;
use App\Services\Audit\AuditLogger;
use App\Services\Deposit\DepositService;
use App\Services\Finance\MoneyTrail;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Cashback / revenue share pelanggan mitra (reseller).
 *
 * - Nominal = cashback bulan itu yang disimpan di invoice mitra (price_breakdown.cashback.amount, lihat
 *   MitraInvoicing): tagihan (pokok + admin + BHP USO) − rincian tagihan internet; 0 = tidak ada revenue share;
 * - dibuat otomatis saat invoice mitra bulan itu LUNAS (satu per invoice), tidak masuk invoice;
 * - tanggal cair = tanggal cashback_payout_day berikutnya sejak lunas (kosong = tanggal lunas);
 * - admin boleh mengubah nominal & tanggal cair selama belum dicairkan, lalu menandai dicairkan;
 * - tagihan batal lunas (pembayaran dibatalkan) → revenue share yang belum cair ikut dibatalkan;
 * - pencairan yang salah catat dibatalkan lewat PaymentCancellationService, lalu dibuat pengganti yang menunggu dicairkan.
 */
class RevenueShareService
{
    public function __construct(private AuditLogger $audit) {}

    /** Dipanggil saat status tagihan berubah (Billing::updated). */
    public function billingStatusChanged(Billing $billing, ?string $from, string $to): void
    {
        // Hanya invoice mitra (rinciannya bertanda mitra_invoice); invoice biasa tidak memicu query apa pun.
        if (! isset(((array) $billing->price_breakdown)['mitra_invoice'])) {
            return;
        }

        if ($to === Billing::STATUS_PAID) {
            $this->accrue($billing);
        } elseif ($from === Billing::STATUS_PAID) {
            $share = RevenueShare::query()->where('billing_id', $billing->id)->where('status', RevenueShare::STATUS_PENDING)->first();
            $share?->update([
                'status' => RevenueShare::STATUS_CANCELLED,
                'notes' => trim(($share->notes ?? '')."\nDibatalkan otomatis: tagihan {$billing->invoice_number} tidak lunas lagi."),
            ]);
        }
    }

    /** Buat revenue share bulan itu bila invoice mitra lunas (idempoten per invoice). */
    public function accrue(Billing $billing, ?CarbonInterface $paidAt = null): ?RevenueShare
    {
        $service = CustomerService::withTrashed()->with('package.catalog')->find($billing->customer_service_id);
        if (! $service?->isMitra() || $billing->status !== Billing::STATUS_PAID) {
            return null;
        }

        $amount = round((float) ($billing->price_breakdown['cashback']['amount'] ?? 0), 2);
        if ($amount <= 0) {
            return null;
        }

        // Pencairan yang dibatalkan punya pengganti; yang berlaku = yang terbaru.
        $existing = RevenueShare::query()->where('billing_id', $billing->id)->latest('id')->first();
        if ($existing) {
            // Lunas lagi setelah sempat dibatalkan otomatis: aktifkan kembali.
            if ($existing->status === RevenueShare::STATUS_CANCELLED && $existing->paid_at === null) {
                $existing->update(['status' => RevenueShare::STATUS_PENDING]);
            }

            return $existing;
        }

        $paidAt = Carbon::parse($paidAt ?? $billing->paid_at ?? now());
        $share = RevenueShare::create([
            'number' => 'RS-'.$paidAt->format('Ym').'-'.str_pad((string) $billing->id, 6, '0', STR_PAD_LEFT),
            'customer_id' => $billing->customer_id,
            'customer_service_id' => $service->id,
            'billing_id' => $billing->id,
            'customer_name' => $billing->customer_name,
            'service_number' => $billing->service_number,
            'invoice_number' => $billing->invoice_number,
            'period_start' => $billing->period_start,
            'period_end' => $billing->period_end,
            'billing_total' => $billing->total_amount,
            'amount' => $amount,
            'status' => RevenueShare::STATUS_PENDING,
            'payout_date' => self::payoutDate($paidAt, $service->cashback_payout_day)->toDateString(),
            'created_by' => Auth::id(),
        ]);

        $this->audit->record('revenue_share.created', 'revenue_shares', $share, null,
            ['amount' => $amount, 'payout_date' => $share->payout_date->toDateString()],
            "{$share->number}: cashback mitra {$billing->customer_name} dari {$billing->invoice_number}");

        return $share;
    }

    /** Tanggal cair: tanggal $day berikutnya (hari ini termasuk); null = tanggal lunas. */
    public static function payoutDate(CarbonInterface $paidAt, ?int $day): Carbon
    {
        $date = Carbon::parse($paidAt)->startOfDay();
        if (! $day) {
            return $date;
        }

        $target = $date->copy()->day(min($day, $date->daysInMonth));

        return $target->lt($date) ? $date->copy()->addMonthNoOverflow()->day(min($day, $date->copy()->addMonthNoOverflow()->daysInMonth)) : $target;
    }

    /** @return array<string, mixed> */
    public static function filterRules(): array
    {
        return [
            'status' => ['nullable', Rule::in(array_merge(array_keys(RevenueShare::STATUSES), ['due']))],
            'customer_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'payout_from' => ['nullable', 'date'],
            'payout_to' => ['nullable', 'date'],
        ];
    }

    public function filter(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        return $this->query($filters)->with(['payer'])->orderByRaw("case when status = 'pending' then 0 else 1 end")
            ->orderBy('payout_date')->orderBy('id')->paginate($perPage)->withQueryString();
    }

    /** @return array{pending_amount: float, pending_count: int, due_amount: float, due_count: int, paid_amount: float} */
    public function summary(array $filters = []): array
    {
        $base = $this->query(array_diff_key($filters, ['status' => 0]));
        $pending = (clone $base)->where('status', RevenueShare::STATUS_PENDING);
        $due = (clone $pending)->whereDate('payout_date', '<=', today()->toDateString());

        return [
            'pending_amount' => (float) (clone $pending)->sum('amount'),
            'pending_count' => (clone $pending)->count(),
            'due_amount' => (float) (clone $due)->sum('amount'),
            'due_count' => (clone $due)->count(),
            'paid_amount' => (float) (clone $base)->where('status', RevenueShare::STATUS_PAID)->sum('amount'),
        ];
    }

    /** Ubah nominal / tanggal cair / catatan (hanya yang belum dicairkan). */
    public function update(RevenueShare $share, array $data): RevenueShare
    {
        $this->assertPending($share);
        $old = ['amount' => (float) $share->amount, 'payout_date' => $share->payout_date->toDateString(), 'notes' => $share->notes];

        $share->update([
            'amount' => round((float) ($data['amount'] ?? $share->amount), 2),
            'payout_date' => $data['payout_date'] ?? $share->payout_date,
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $share->notes,
            'updated_by' => Auth::id(),
        ]);

        $this->audit->record('revenue_share.updated', 'revenue_shares', $share, $old,
            ['amount' => (float) $share->amount, 'payout_date' => $share->payout_date->toDateString(), 'notes' => $share->notes],
            "{$share->number}: nominal / tanggal cair diubah");

        return $share->fresh();
    }

    /** Tandai sudah dicairkan ke mitra. */
    public function pay(RevenueShare $share, array $data): RevenueShare
    {
        return DB::transaction(function () use ($share, $data) {
            $share = RevenueShare::query()->whereKey($share->id)->lockForUpdate()->firstOrFail();
            $this->assertPending($share);

            if ((float) $share->amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Nominal revenue share 0; ubah nominal atau batalkan.']);
            }

            $share->update([
                'status' => RevenueShare::STATUS_PAID,
                'paid_at' => Carbon::parse($data['paid_at'] ?? now()),
                'paid_by' => Auth::id(),
                'payout_method' => $data['payout_method'] ?? null,
                'payout_reference' => $data['payout_reference'] ?? null,
                'notes' => array_key_exists('notes', $data) && filled($data['notes']) ? $data['notes'] : $share->notes,
                'updated_by' => Auth::id(),
                'payout_recorded_at' => now(),
            ] + MoneyTrail::outgoingFields($data));

            // Dijadikan saldo: tidak ada uang yang berpindah, jadi saldonya nontunai (bukan uang masuk / keluar).
            if ($share->payout_method === 'deposit') {
                app(DepositService::class)->record($share->customer, [
                    'amount' => (float) $share->amount,
                    'source' => 'revenue_share',
                    'is_cash' => false,
                    'received_date' => $share->paid_at->toDateString(),
                    'customer_service_id' => $share->customer_service_id,
                    'reference_number' => $share->number,
                    'notes' => 'Revenue share '.$share->number.' dijadikan saldo',
                    'idempotency_key' => 'revenue-share:'.$share->id,
                ], Auth::id());
            }

            $this->audit->record('revenue_share.paid', 'revenue_shares', $share, null,
                ['amount' => (float) $share->amount, 'method' => $share->payout_method, 'reference' => $share->payout_reference],
                "{$share->number}: dicairkan Rp ".number_format((float) $share->amount, 0, ',', '.')." ke {$share->customer_name}");

            return $share->fresh();
        });
    }

    public function cancel(RevenueShare $share, ?string $reason = null): RevenueShare
    {
        $this->assertPending($share);

        $share->update([
            'status' => RevenueShare::STATUS_CANCELLED,
            'notes' => trim(($share->notes ?? '')."\nDibatalkan".($reason ? ": {$reason}" : '.')),
            'updated_by' => Auth::id(),
        ]);

        $this->audit->record('revenue_share.cancelled', 'revenue_shares', $share, null, ['reason' => $reason], "{$share->number}: dibatalkan");

        return $share->fresh();
    }

    /**
     * Pencairan dibatalkan karena salah catat (PaymentCancellationService). Yang lama tetap dibatalkan; penggantinya
     * menunggu dicairkan dengan nominal yang sama.
     */
    public function cancelPaid(RevenueShare $share, string $reason, int $userId): RevenueShare
    {
        $share->update([
            'status' => RevenueShare::STATUS_CANCELLED,
            'payout_recorded_at' => $share->payout_recorded_at ?? $share->updated_at,
            'cancelled_at' => now(),
            'cancelled_by' => $userId,
            'cancel_reason' => $reason,
            'updated_by' => $userId,
        ]);
        $attempt = RevenueShare::query()->where('billing_id', $share->billing_id)->count() + 1;

        return RevenueShare::create($share->only([
            'customer_id', 'customer_service_id', 'billing_id', 'customer_name', 'service_number', 'invoice_number',
            'period_start', 'period_end', 'billing_total', 'amount', 'payout_date',
        ]) + [
            'number' => preg_replace('/-U\d+$/', '', $share->number).'-U'.$attempt,
            'status' => RevenueShare::STATUS_PENDING,
            'notes' => "Pengganti {$share->number} yang dibatalkan.",
            'created_by' => $userId,
        ]);
    }

    private function assertPending(RevenueShare $share): void
    {
        if (! $share->isPending()) {
            throw ValidationException::withMessages(['status' => "Revenue share {$share->number} sudah {$share->statusLabel()}; tidak bisa diubah."]);
        }
    }

    private function query(array $filters)
    {
        $status = $filters['status'] ?? null;

        return RevenueShare::query()
            ->when($status === 'due', fn ($q) => $q->where('status', RevenueShare::STATUS_PENDING)->whereDate('payout_date', '<=', today()->toDateString()))
            ->when($status && $status !== 'due', fn ($q) => $q->where('status', $status))
            ->when($filters['customer_id'] ?? null, fn ($q, $id) => $q->where('customer_id', $id))
            ->when($filters['payout_from'] ?? null, fn ($q, $d) => $q->whereDate('payout_date', '>=', $d))
            ->when($filters['payout_to'] ?? null, fn ($q, $d) => $q->whereDate('payout_date', '<=', $d))
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q
                ->where('number', 'like', "%{$s}%")->orWhere('customer_name', 'like', "%{$s}%")
                ->orWhere('invoice_number', 'like', "%{$s}%")->orWhere('service_number', 'like', "%{$s}%")));
    }
}
