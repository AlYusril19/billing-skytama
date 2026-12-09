<?php

namespace App\Services\Payment;

use App\Models\CompanyBankAccount;
use App\Models\Payment;
use App\Support\Banks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Daftar & laporan pembayaran untuk Finance (cek mutasi bank). Dipakai web & API.
 *
 * Filter: start_date, end_date (tanggal bayar), payment_method, bank (kode | OTHER),
 * verification (verified | unverified), reference, search (invoice / pelanggan /
 * no. layanan / referensi), billing_period_id, destination_account_id (id rekening perusahaan |
 * "none" = transfer tanpa rekening tujuan). Filter hanya membaca — tidak mengubah data.
 * Filter bank & rekening tujuan hanya berlaku untuk metode transfer.
 */
class PaymentQueryService
{
    public static function rules(): array
    {
        return [
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'payment_method' => ['nullable', 'string', 'max:50'],
            'bank' => ['nullable', 'string', 'in:'.implode(',', Banks::codes())],
            'verification' => ['nullable', 'in:verified,unverified'],
            'reference' => ['nullable', 'string', 'max:100'],
            'search' => ['nullable', 'string', 'max:100'],
            'billing_period_id' => ['nullable', 'integer'],
            'destination_account_id' => ['nullable', 'string', 'regex:/^(none|[0-9]+)$/'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
        ];
    }

    /** @param  array<string, mixed>  $f */
    public function query(array $f, bool $withBank = true): Builder
    {
        $bank = $withBank ? ($f['bank'] ?? null) : null;
        $dest = $f['destination_account_id'] ?? null;

        return Payment::query()
            ->when($dest !== null && $dest !== '', fn ($q) => $q->where('payment_method', Payment::METHOD_TRANSFER)
                ->when($dest === 'none', fn ($q) => $q->whereNull('destination_account_id'), fn ($q) => $q->where('destination_account_id', (int) $dest)))
            ->when($f['start_date'] ?? null, fn ($q, $d) => $q->whereDate('payment_date', '>=', $d))
            ->when($f['end_date'] ?? null, fn ($q, $d) => $q->whereDate('payment_date', '<=', $d))
            // Memilih bank otomatis membatasi ke transfer.
            ->when($bank ? Payment::METHOD_TRANSFER : ($f['payment_method'] ?? null), fn ($q, $m) => $q->where('payment_method', $m))
            ->when($bank, fn ($q, $b) => $q->where('sender_bank', $b))
            ->when(($f['verification'] ?? null) === 'verified', fn ($q) => $q->whereNotNull('verified_at'))
            ->when(($f['verification'] ?? null) === 'unverified', fn ($q) => $q->whereNull('verified_at'))
            ->when($f['reference'] ?? null, fn ($q, $r) => $q->where('reference_number', 'like', '%'.trim($r).'%'))
            ->when($f['billing_period_id'] ?? null, fn ($q, $id) => $q->whereHas('billing', fn ($b) => $b->where('billing_period_id', $id)))
            ->when($f['search'] ?? null, function ($q, $s) {
                $s = trim($s);
                $q->where(fn ($q) => $q->where('reference_number', 'like', "%{$s}%")
                    ->orWhereHas('billing', fn ($b) => $b->where(fn ($b) => $b
                        ->where('invoice_number', 'like', "%{$s}%")
                        ->orWhere('customer_name', 'like', "%{$s}%")
                        ->orWhereHas('customer', fn ($c) => $c->withTrashed()->where('alias', 'like', "%{$s}%"))
                        ->orWhere('service_number', 'like', "%{$s}%"))));
            });
    }

    /** Halaman daftar (terbaru dulu). */
    public function paginate(array $f)
    {
        return $this->query($f)
            ->with(['billing:id,customer_id,invoice_number,customer_name,service_number,billing_period_id', 'billing.customer:id,name,alias', 'creator:id,name', 'verifier:id,name', 'destinationAccount'])
            ->latest('payment_date')->latest('id')
            ->paginate((int) ($f['per_page'] ?? 25))->withQueryString();
    }

    /**
     * Deretan pilihan bank (abjad) + jumlah transaksi transfer per bank, mengikuti filter
     * aktif kecuali filter bank itu sendiri. Hanya bank yang ada datanya + "Lainnya".
     *
     * @return Collection<int, array{code: string, label: string, count: int}>
     */
    public function bankChips(array $f): Collection
    {
        $counts = $this->query(['payment_method' => Payment::METHOD_TRANSFER] + $f, false)
            ->where('payment_method', Payment::METHOD_TRANSFER)
            ->reorder()->selectRaw('sender_bank, COUNT(*) as n')->groupBy('sender_bank')->pluck('n', 'sender_bank');

        return collect(Banks::options())
            ->filter(fn ($label, $code) => ($counts[$code] ?? 0) > 0 || $code === Banks::OTHER)
            ->map(fn ($label, $code) => ['code' => $code, 'label' => $label, 'count' => (int) ($counts[$code] ?? 0)])
            ->values();
    }

    /**
     * Rekap transfer bank mengikuti filter aktif.
     *
     * @return array<string, mixed>
     */
    public function transferRecap(array $f): array
    {
        $base = $this->query($f)->where('payment_method', Payment::METHOD_TRANSFER)->reorder();

        $perBank = (clone $base)->selectRaw('sender_bank, MAX(sender_bank_name) as other_name, COUNT(*) as n, SUM(amount) as total')
            ->groupBy('sender_bank')->get()
            ->map(fn ($r) => [
                'code' => $r->sender_bank,
                'label' => $r->sender_bank ? (Banks::options()[$r->sender_bank] ?? $r->sender_bank) : 'Tanpa bank (data lama)',
                'count' => (int) $r->n,
                'total' => round((float) $r->total, 2),
            ])->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)->values();

        $verified = (clone $base)->whereNotNull('verified_at')->selectRaw('COUNT(*) as n, COALESCE(SUM(amount), 0) as total')->first();
        $unverified = (clone $base)->whereNull('verified_at')->selectRaw('COUNT(*) as n, COALESCE(SUM(amount), 0) as total')->first();
        $noRef = (clone $base)->where(fn ($q) => $q->whereNull('reference_number')->orWhere('reference_number', ''))->count();

        $accounts = CompanyBankAccount::query()->get()->keyBy('id');
        $perDestination = (clone $base)->selectRaw('destination_account_id, COUNT(*) as n, SUM(amount) as total')
            ->groupBy('destination_account_id')->get()
            ->map(fn ($r) => [
                'account_id' => $r->destination_account_id ? (int) $r->destination_account_id : null,
                'label' => $r->destination_account_id && isset($accounts[$r->destination_account_id])
                    ? $accounts[$r->destination_account_id]->displayName() : 'Tanpa rekening tujuan',
                'count' => (int) $r->n,
                'total' => round((float) $r->total, 2),
            ])->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)->values();

        return [
            'count' => (int) $perBank->sum('count'),
            'total' => round((float) $perBank->sum('total'), 2),
            'per_bank' => $perBank,
            'per_destination' => $perDestination,
            'verified' => ['count' => (int) $verified->n, 'total' => round((float) $verified->total, 2)],
            'unverified' => ['count' => (int) $unverified->n, 'total' => round((float) $unverified->total, 2)],
            'without_reference' => $noRef,
        ];
    }

    /** Ringkasan per metode mengikuti filter aktif. */
    public function byMethod(array $f): Collection
    {
        return $this->query($f)->reorder()
            ->selectRaw('payment_method, COUNT(*) as transactions, SUM(amount) as total')
            ->groupBy('payment_method')->get()
            ->map(fn ($row) => [
                'method' => $row->payment_method,
                'label' => $row->payment_method ? Payment::labelFor($row->payment_method) : 'Tanpa metode',
                'transactions' => (int) $row->transactions,
                'total' => (float) $row->total,
            ])->sortByDesc('total')->values();
    }
}
