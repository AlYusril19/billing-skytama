<?php

namespace App\Services\Payment;

use App\Models\CompanyBankAccount;
use App\Models\CustomerDeposit;
use App\Models\Payment;
use App\Support\Banks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Data uang masuk lewat transfer bank untuk dicocokkan dengan mutasi rekening perusahaan
 * (integrasi API mutasi bank nanti). Hanya membaca.
 *
 * Satu transfer pelanggan bisa tercatat sebagai beberapa baris: pembayaran beberapa
 * tagihan + sisa menjadi deposit (sumber overpayment) — barisnya berbagi tanggal,
 * rekening tujuan & nomor referensi yang sama. Deposit manual via transfer ikut
 * sebagai baris type=deposit.
 */
class TransferReconciliationService
{
    public const MAX_DAYS = 92;

    public static function rules(): array
    {
        return [
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date', 'before_or_equal:'.now()->addDay()->toDateString()],
            'destination_account_id' => ['nullable', 'string', 'regex:/^(none|[0-9]+)$/'],
            'verification' => ['nullable', 'in:verified,unverified'],
            'date_field' => ['nullable', 'in:payment_date,transfer_date'],
        ];
    }

    /**
     * @param  array{start_date: string, end_date: string, destination_account_id?: ?string, verification?: ?string, date_field?: ?string}  $f
     * @return array{rows: Collection<int, array<string, mixed>>, summary: array<string, mixed>}
     */
    public function feed(array $f): array
    {
        $start = Carbon::parse($f['start_date'])->startOfDay();
        $end = Carbon::parse($f['end_date'])->startOfDay();
        if ($start->diffInDays($end) > self::MAX_DAYS) {
            throw new \DomainException('Rentang tanggal maksimal '.self::MAX_DAYS.' hari.');
        }

        $dest = $f['destination_account_id'] ?? null;
        // Tanggal transfer (bila diisi) lebih dekat ke tanggal mutasi; jatuh ke tanggal bayar bila kosong.
        $byTransferDate = ($f['date_field'] ?? 'payment_date') === 'transfer_date';
        $accounts = CompanyBankAccount::query()->get()->keyBy('id');

        $payments = Payment::query()
            ->where('payment_method', Payment::METHOD_TRANSFER)
            ->when($byTransferDate,
                fn ($q) => $q->whereRaw('DATE(COALESCE(transfer_date, payment_date)) BETWEEN ? AND ?', [$start->toDateString(), $end->toDateString()]),
                fn ($q) => $q->whereDate('payment_date', '>=', $start->toDateString())->whereDate('payment_date', '<=', $end->toDateString()))
            ->when($dest === 'none', fn ($q) => $q->whereNull('destination_account_id'))
            ->when($dest !== null && $dest !== 'none', fn ($q) => $q->where('destination_account_id', (int) $dest))
            ->when(($f['verification'] ?? null) === 'verified', fn ($q) => $q->whereNotNull('verified_at'))
            ->when(($f['verification'] ?? null) === 'unverified', fn ($q) => $q->whereNull('verified_at'))
            ->with(['billing:id,customer_id,invoice_number,customer_name,service_number'])
            ->orderBy('payment_date')->orderBy('id')
            ->get()
            ->map(fn (Payment $p) => [
                'type' => 'payment',
                'id' => $p->id,
                'payment_date' => $p->payment_date->toDateString(),
                'transfer_date' => $p->transfer_date?->toDateString(),
                'amount' => number_format((float) $p->amount, 2, '.', ''),
                'destination_account' => $p->destination_account_id ? $accounts->get($p->destination_account_id)?->toApiArray() : null,
                'sender' => $p->sender_bank ? [
                    'bank_code' => $p->sender_bank,
                    'bank_name' => Banks::label($p->sender_bank, $p->sender_bank_name),
                    'account_number' => $p->sender_account_number,
                    'account_name' => $p->sender_account_name,
                ] : null,
                'reference_number' => $p->reference_number,
                'invoice_number' => $p->billing?->invoice_number,
                'deposit_number' => null,
                'customer' => ['id' => $p->billing?->customer_id, 'name' => $p->billing?->customer_name, 'service_number' => $p->billing?->service_number],
                'deposit_source' => null,
                'payment_id' => null,
                'verified' => $p->verified_at !== null,
                'verified_at' => $p->verified_at?->toIso8601String(),
                'created_at' => $p->created_at?->toIso8601String(),
            ]);

        // Deposit dicatat dengan tanggal diterima (tidak punya tanggal transfer terpisah).
        $deposits = CustomerDeposit::query()
            ->where('payment_method', Payment::METHOD_TRANSFER)
            ->where('is_cash', true)
            ->whereDate('received_date', '>=', $start->toDateString())->whereDate('received_date', '<=', $end->toDateString())
            ->when($dest === 'none', fn ($q) => $q->whereNull('destination_account_id'))
            ->when($dest !== null && $dest !== 'none', fn ($q) => $q->where('destination_account_id', (int) $dest))
            // Deposit tidak punya status verifikasi sendiri: ikut hanya bila filter verifikasi kosong.
            ->when(filled($f['verification'] ?? null), fn ($q) => $q->whereRaw('1 = 0'))
            ->with('customer:id,name')
            ->orderBy('received_date')->orderBy('id')
            ->get()
            ->map(fn (CustomerDeposit $d) => [
                'type' => 'deposit',
                'id' => $d->id,
                'payment_date' => $d->received_date->toDateString(),
                'transfer_date' => null,
                'amount' => number_format((float) $d->amount, 2, '.', ''),
                'destination_account' => $d->destination_account_id ? $accounts->get($d->destination_account_id)?->toApiArray() : null,
                'sender' => null,
                'reference_number' => $d->reference_number,
                'invoice_number' => null,
                'deposit_number' => $d->deposit_number,
                'customer' => ['id' => $d->customer_id, 'name' => $d->customer?->name, 'service_number' => null],
                'deposit_source' => $d->source,          // manual | overpayment | ...
                'payment_id' => $d->payment_id,           // overpayment: pembayaran asal
                'verified' => null,
                'verified_at' => null,
                'created_at' => $d->created_at?->toIso8601String(),
            ]);

        $rows = $payments->concat($deposits)
            ->sortBy(fn ($r) => ($r['transfer_date'] && $byTransferDate ? $r['transfer_date'] : $r['payment_date']).sprintf('%s%012d', $r['type'], $r['id']))
            ->values();

        $perAccount = $rows->groupBy(fn ($r) => $r['destination_account']['id'] ?? 'none')
            ->map(fn (Collection $g, $key) => [
                'account_id' => $key === 'none' ? null : (int) $key,
                'label' => $key === 'none' ? 'Tanpa rekening tujuan' : $accounts->get((int) $key)?->displayName(),
                'count' => $g->count(),
                'total' => number_format($g->sum(fn ($r) => (float) $r['amount']), 2, '.', ''),
            ])->values();

        return [
            'rows' => $rows,
            'summary' => [
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'date_field' => $byTransferDate ? 'transfer_date' : 'payment_date',
                'count' => $rows->count(),
                'total' => number_format($rows->sum(fn ($r) => (float) $r['amount']), 2, '.', ''),
                'per_account' => $perAccount,
            ],
        ];
    }
}
