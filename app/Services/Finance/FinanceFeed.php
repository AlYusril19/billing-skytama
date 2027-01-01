<?php

namespace App\Services\Finance;

use App\Models\CancelledTransaction;
use App\Models\CashAccount;
use App\Models\CollectionReceipt;
use App\Models\CompanyBankAccount;
use App\Models\Customer;
use App\Models\CustomerDeposit;
use App\Models\DepositRefund;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Models\RevenueShare;
use App\Models\ServiceRefund;
use App\Models\User;
use App\Services\PaymentGateway\GatewayFeeService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Sumber data API finance (hanya baca). Setiap uang masuk / keluar tepat satu baris, dibaca langsung dari
 * tabel aslinya. Aturan sumber mana yang dikirim ada di query(); lihat docs/API-FINANCE-V1.md §5.
 */
class FinanceFeed
{
    public const TIMEZONE = 'Asia/Jakarta';

    /** Urutan sumber = bagian dari kursor; tambah sumber baru di akhir. */
    public const INCOMING = ['bayar', 'bayar-batal', 'deposit', 'duitku', 'deposit-batal'];

    public const OUTGOING = ['refund', 'refund-layanan', 'revenue-share', 'refund-batal'];

    /** Akhiran sumber yang barisnya sudah dipindah ke arsip pembatalan; id di API tetap id aslinya. */
    private const ARCHIVED = '-batal';

    private const METHODS = ['cash' => 'tunai', 'other' => 'lainnya'];

    /** @return array<string, mixed> */
    public static function listRules(): array
    {
        return [
            'dari' => ['nullable', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:dari'],
            'diubah_sejak' => ['nullable', 'string', 'max:40'],
            'per_halaman' => ['nullable', 'integer', 'min:1', 'max:500'],
            'kursor' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * Satu halaman, urut waktu perubahan → sumber → id.
     *
     * @param  list<string>  $sources
     * @return array{data: list<array<string, mixed>>, kursor_berikut: ?string}
     */
    public function page(array $sources, array $params): array
    {
        $limit = (int) ($params['per_halaman'] ?? 100);
        $since = $this->parseSince($params['diubah_sejak'] ?? null);
        $cursor = $this->parseCursor($params['kursor'] ?? null, count($sources));

        $rows = collect();
        foreach ($sources as $index => $source) {
            $query = $this->query($source);
            $changed = $this->changedColumn($source);
            $this->between($query, $source, $params['dari'] ?? null, $params['sampai'] ?? null);
            if ($since) {
                $query->where($changed, '>=', $since);
            }
            if ($cursor) {
                $query->where(function (Builder $q) use ($cursor, $changed, $index) {
                    $q->where($changed, '>', $cursor['u']);
                    if ($index > $cursor['s']) {
                        $q->orWhere($changed, $cursor['u']);
                    } elseif ($index === $cursor['s']) {
                        $q->orWhere(fn (Builder $q) => $q->where($changed, $cursor['u'])->where($q->getModel()->getQualifiedKeyName(), '>', $cursor['i']));
                    }
                });
            }
            foreach ($query->orderBy($changed)->orderBy($query->getModel()->getQualifiedKeyName())->limit($limit + 1)->get() as $model) {
                $rows->push(['u' => $this->changedAt($source, $model)->format('Y-m-d H:i:s'), 's' => $index, 'i' => (int) $model->getKey(), 'model' => $model]);
            }
        }

        $rows = $rows->sort(fn ($a, $b) => [$a['u'], $a['s'], $a['i']] <=> [$b['u'], $b['s'], $b['i']])->values();
        $more = $rows->count() > $limit;
        $rows = $rows->take($limit);
        $last = $rows->last();

        // Bentuk per sumber (relasi dimuat sekaligus), lalu kembalikan ke urutan gabungan.
        $shaped = [];
        foreach ($rows->groupBy('s') as $index => $group) {
            $source = $sources[$index];
            foreach ($this->present($source, $group->pluck('model')) as $key => $row) {
                $shaped[$index.'-'.$key] = $row['data'];
            }
        }

        return [
            'data' => $rows->map(fn ($r) => $shaped[$r['s'].'-'.$r['i']])->all(),
            'kursor_berikut' => $more ? rtrim(strtr(base64_encode(json_encode(['u' => $last['u'], 's' => $last['s'], 'i' => $last['i']])), '+/', '-_'), '=') : null,
        ];
    }

    /**
     * Satu baris dari id API (mis. "bayar-12"); transaksi yang dibatalkan memakai id yang sama.
     *
     * @param  list<string>  $sources
     * @return array{data: array<string, mixed>, bukti: ?string}|null
     */
    public function find(array $sources, string $id): ?array
    {
        if (! preg_match('/^([a-z-]+)-(\d+)$/', $id, $m)) {
            return null;
        }
        foreach ($sources as $source) {
            if ($source !== $m[1] && $source !== $m[1].self::ARCHIVED) {
                continue;
            }
            $column = str_ends_with($source, self::ARCHIVED) ? 'original_id' : 'id';
            $model = $this->query($source)->where($this->query($source)->getModel()->qualifyColumn($column), $m[2])->first();
            if ($model) {
                return array_values($this->present($source, collect([$model])))[0];
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    public function accounts(): array
    {
        return CompanyBankAccount::query()->ordered()->get()
            ->concat(CashAccount::query()->orderBy('sort_order')->orderBy('id')->get())
            ->map(fn ($a) => $this->account($a) + ['aktif' => (bool) $a->is_active, 'diubah_at' => $this->time($a->updated_at)])
            ->values()->all();
    }

    /** Total periode dari kueri yang sama dengan daftar, jadi selalu cocok dengan jumlah barisnya. */
    public function summary(string $from, string $to): array
    {
        $groups = fn (string $source, string $method, string $bank, string $cash) => $this->between($this->query($source), $source, $from, $to)
            ->when(in_array($source, ['refund-layanan', 'revenue-share'], true), fn (Builder $q) => $q->where('status', 'paid'))
            ->when(in_array($source, ['bayar', 'deposit'], true), fn (Builder $q) => $q->notCashPending())
            ->toBase()->selectRaw("$method as metode, $bank as bank_id, $cash as kas_id, COUNT(*) as banyak, SUM(ROUND(amount)) as jumlah")
            ->groupBy('metode', 'bank_id', 'kas_id')->get();

        $in = $groups('bayar', 'payment_method', 'destination_account_id', 'cash_account_id')
            ->concat($groups('deposit', 'payment_method', 'destination_account_id', 'cash_account_id'));
        $duitku = $this->between($this->query('duitku'), 'duitku', $from, $to)->toBase()
            ->selectRaw('COUNT(*) as banyak, COALESCE(SUM(ROUND(amount)), 0) as kotor, COALESCE(SUM(ROUND(fee)), 0) as biaya, COALESCE(SUM(ROUND(net_amount)), 0) as bersih')
            ->selectRaw('SUM(CASE WHEN fee IS NULL THEN 1 ELSE 0 END) as tanpa_biaya, COALESCE(SUM(CASE WHEN fee IS NULL THEN ROUND(amount) ELSE 0 END), 0) as kotor_tanpa_biaya')
            ->first();
        if ($duitku->banyak > 0) {
            $in->push((object) ['metode' => 'duitku', 'bank_id' => null, 'kas_id' => null, 'banyak' => $duitku->banyak, 'jumlah' => $duitku->kotor]);
        }
        $cancelled = function (array $sources) use ($from, $to): array {
            $rows = collect($sources)->map(fn (string $source) => $this->between($this->query($source), $source, $from, $to)
                ->when(! str_ends_with($source, self::ARCHIVED), fn (Builder $q) => $q->where('status', 'cancelled'))
                ->toBase()->selectRaw('COUNT(*) as banyak, COALESCE(SUM(ROUND(amount)), 0) as jumlah')->first());

            return ['jumlah' => (int) $rows->sum('jumlah'), 'banyak' => (int) $rows->sum('banyak')];
        };
        $out = $groups('refund', 'payment_method', 'source_account_id', 'source_cash_id')
            ->concat($groups('refund-layanan', 'payment_method', 'source_account_id', 'source_cash_id'))
            ->concat($groups('revenue-share', 'payout_method', 'source_account_id', 'source_cash_id'));
        $field = CollectionReceipt::query()->where('status', CollectionReceipt::STATUS_PENDING)->toBase()
            ->selectRaw('COUNT(*) as banyak, COALESCE(SUM(ROUND(amount)), 0) as jumlah')->first();

        return [
            'dari' => $from,
            'sampai' => $to,
            'uang_masuk' => $this->totals($in) + ['dibatalkan' => $cancelled(['bayar-batal', 'deposit-batal'])],
            'duitku' => [
                'banyak' => (int) $duitku->banyak,
                'kotor' => (int) $duitku->kotor,
                'biaya_admin' => (int) $duitku->biaya,
                'bersih' => (int) $duitku->bersih,
                'biaya_belum_diketahui' => ['banyak' => (int) $duitku->tanpa_biaya, 'kotor' => (int) $duitku->kotor_tanpa_biaya],
            ],
            'uang_keluar' => $this->totals($out) + ['dibatalkan' => $cancelled(['refund-batal', 'refund-layanan', 'revenue-share'])],
            // Keadaan saat ini (bukan per periode): sudah diterima petugas, belum disahkan.
            'tunai_belum_diterima' => $this->heldCash(),
            'menunggu_pengesahan_kolektor' => ['jumlah' => (int) $field->jumlah, 'banyak' => (int) $field->banyak],
        ];
    }

    /**
     * Uang yang sudah benar-benar masuk / keluar dalam periode, dijumlah per pelanggan. Aturannya sama dengan summary():
     * tanpa tunai yang belum diterima admin dan tanpa transaksi yang dibatalkan.
     *
     * @return Collection<int, object{sumber: string, pelanggan_id: ?int, metode: ?string, jumlah: int, bersih: int, banyak: int}>
     */
    public function realizedByCustomer(string $from, string $to): Collection
    {
        return collect(self::REALIZED)->flatMap(function (string $source) use ($from, $to) {
            $method = ['duitku' => "'duitku'", 'revenue-share' => 'payout_method'][$source] ?? 'payment_method';
            // Duitku: yang diterima perusahaan = setelah biaya admin (bila sudah diketahui).
            $net = $source === 'duitku' ? 'COALESCE(net_amount, amount)' : 'amount';

            return $this->realized($source, $from, $to)->toBase()
                ->selectRaw($this->customerColumn($source)." as pelanggan_id, $method as metode, COUNT(*) as banyak, SUM(ROUND(amount)) as jumlah, SUM(ROUND($net)) as bersih")
                ->groupBy('pelanggan_id', 'metode')->get()
                ->map(fn ($r) => (object) ['sumber' => $source, 'pelanggan_id' => $r->pelanggan_id === null ? null : (int) $r->pelanggan_id,
                    'metode' => $r->metode, 'jumlah' => (int) $r->jumlah, 'bersih' => (int) $r->bersih, 'banyak' => (int) $r->banyak]);
        })->values();
    }

    /**
     * Baris transaksinya (bentuk sama dengan API) untuk pelanggan tertentu, urut tanggal. Cocok dengan realizedByCustomer().
     *
     * @param  Builder  $customers  kueri id pelanggan
     * @return Collection<int, array<string, mixed>>
     */
    public function realizedRows(string $from, string $to, Builder $customers): Collection
    {
        return collect(self::REALIZED)->flatMap(fn (string $source) => collect($this->present($source,
            $this->realized($source, $from, $to)->whereRaw($this->customerColumn($source).' IN ('.$customers->toSql().')', $customers->getBindings())->get()->toBase()
        ))->map(fn (array $row) => $row['data'] + ['keluar' => in_array($source, self::OUTGOING, true)])->values())
            ->sortBy([['tanggal_bayar', 'asc'], ['id', 'asc']])->values();
    }

    /**
     * Uang masuk dalam periode per layanan, beserta bulan tagihan yang dibayar (null = deposit / belum tercatat).
     * Jumlah yang tidak `ditahan` sama dengan uang masuk di summary(); `ditahan` = tunai yang belum diterima admin.
     *
     * @return Collection<int, object{layanan_id: ?int, pelanggan_id: ?int, bulan: string, periode: ?string, jumlah: int, ditahan: bool}>
     */
    public function incomingByService(string $from, string $to): Collection
    {
        $held = fn (string $table) => "CASE WHEN $table.cash_holder_id IS NOT NULL AND $table.verified_at IS NULL THEN 1 ELSE 0 END as ditahan";
        $row = fn (?int $service, ?int $customer, string $month, ?string $period, float $amount, bool $held = false) => (object) [
            'layanan_id' => $service, 'pelanggan_id' => $customer, 'bulan' => $month, 'periode' => $period, 'jumlah' => $this->rupiah($amount), 'ditahan' => $held,
        ];
        $int = fn ($v) => $v === null ? null : (int) $v;

        $payments = $this->between($this->query('bayar'), 'bayar', $from, $to)
            ->leftJoin('billings', 'billings.id', '=', 'payments.billing_id')->leftJoin('billing_periods', 'billing_periods.id', '=', 'billings.billing_period_id')->toBase()
            ->selectRaw('billings.customer_service_id as layanan_id, billings.customer_id as pelanggan_id, billing_periods.year as y, billing_periods.month as m, DATE('.self::MONEY_DATE['bayar'].') as tanggal, SUM(ROUND(payments.amount)) as jumlah, '.$held('payments'))
            ->groupBy('layanan_id', 'pelanggan_id', 'y', 'm', 'tanggal', 'ditahan')->get()
            ->map(fn ($r) => $row($int($r->layanan_id), $int($r->pelanggan_id), substr($r->tanggal, 0, 7), $r->y ? sprintf('%04d-%02d', $r->y, $r->m) : null, (float) $r->jumlah, (bool) $r->ditahan));
        $deposits = $this->between($this->query('deposit'), 'deposit', $from, $to)->toBase()
            ->selectRaw('customer_deposits.customer_service_id as layanan_id, customer_deposits.customer_id as pelanggan_id, DATE('.self::MONEY_DATE['deposit'].') as tanggal, SUM(ROUND(customer_deposits.amount)) as jumlah, '.$held('customer_deposits'))
            ->groupBy('layanan_id', 'pelanggan_id', 'tanggal', 'ditahan')->get()
            ->map(fn ($r) => $row($int($r->layanan_id), $int($r->pelanggan_id), substr($r->tanggal, 0, 7), null, (float) $r->jumlah, (bool) $r->ditahan));

        // Satu transaksi Duitku bisa melunasi beberapa tagihan sekaligus: dipecah per tagihan, sisanya deposit / belum tercatat.
        $billing = fn ($q) => $q->withTrashed()->with(['billingPeriod' => fn ($q) => $q->withTrashed()]);
        $online = $this->between($this->query('duitku'), 'duitku', $from, $to)
            ->with(['payment.billing' => $billing, 'payments.billing' => $billing, 'billing' => fn ($q) => $q->withTrashed()])->get()
            ->flatMap(function (OnlinePayment $o) use ($row) {
                $month = $o->paid_at->copy()->setTimezone(self::TIMEZONE)->format('Y-m');
                $parts = $o->payments->concat($o->payment ? [$o->payment] : [])->unique('id')->map(function (Payment $p) use ($row, $o, $month) {
                    $period = $p->billing?->billingPeriod;

                    return $row($p->billing?->customer_service_id, $o->customer_id ?? $p->billing?->customer_id, $month, $period ? sprintf('%04d-%02d', $period->year, $period->month) : null, (float) $p->amount);
                })->values();
                $rest = $this->rupiah($o->amount) - (int) $parts->sum('jumlah');

                return $rest === 0 ? $parts : $parts->push($row($o->billing?->customer_service_id, $o->customer_id, $month, null, $rest));
            });

        return $payments->concat($deposits)->concat($online)->values();
    }

    /** Tunai dalam periode yang masih dipegang operator / kasir, jadi belum dihitung sebagai uang masuk. */
    public function heldByCustomer(string $from, string $to): Collection
    {
        return collect(['bayar', 'deposit'])->flatMap(fn (string $source) => $this->between($this->query($source), $source, $from, $to)->cashPending()->toBase()
            ->selectRaw($this->customerColumn($source).' as pelanggan_id, SUM(ROUND(amount)) as jumlah')->groupBy('pelanggan_id')->get())->values();
    }

    /** Tanggal uang masuk / keluar (kolom tanggal; Duitku & revenue share memakai waktu, lihat between()). */
    private const MONEY_DATE = [
        'bayar' => 'COALESCE(payments.cash_received_date, payments.book_date, payments.payment_date)',
        'bayar-batal' => 'cancelled_transactions.transaction_date',
        'deposit-batal' => 'cancelled_transactions.transaction_date',
        'refund-batal' => 'cancelled_transactions.transaction_date',
        'deposit' => 'COALESCE(customer_deposits.cash_received_date, customer_deposits.received_date)',
        'refund' => 'deposit_refunds.refund_date',
        'refund-layanan' => 'service_refunds.paid_date',
    ];

    private const REALIZED = ['bayar', 'deposit', 'duitku', 'refund', 'refund-layanan', 'revenue-share'];

    private function realized(string $source, string $from, string $to): Builder
    {
        return $this->between($this->query($source), $source, $from, $to)
            ->when(in_array($source, ['refund-layanan', 'revenue-share'], true), fn (Builder $q) => $q->where($q->qualifyColumn('status'), 'paid'))
            ->when(in_array($source, ['bayar', 'deposit'], true), fn (Builder $q) => $q->notCashPending());
    }

    private function customerColumn(string $source): string
    {
        return match ($source) {
            'bayar' => '(SELECT billings.customer_id FROM billings WHERE billings.id = payments.billing_id)',
            'refund' => '(SELECT customer_deposits.customer_id FROM customer_deposits WHERE customer_deposits.id = deposit_refunds.customer_deposit_id)',
            'deposit' => 'customer_deposits.customer_id',
            'duitku' => 'online_payments.customer_id',
            'refund-layanan' => 'service_refunds.customer_id',
            'revenue-share' => 'revenue_shares.customer_id',
        };
    }

    /** Tunai yang belum diterima admin, per akun yang mencatatnya. */
    private function heldCash(): array
    {
        $rows = collect(['bayar', 'deposit'])->flatMap(fn (string $source) => $this->query($source)->cashPending()->toBase()
            ->selectRaw('cash_holder_id, COUNT(*) as banyak, SUM(ROUND(amount)) as jumlah')->groupBy('cash_holder_id')->get());
        $names = User::query()->whereKey($rows->pluck('cash_holder_id')->unique()->all())->pluck('name', 'id');

        return [
            'jumlah' => (int) $rows->sum('jumlah'),
            'banyak' => (int) $rows->sum('banyak'),
            'per_orang' => $rows->groupBy('cash_holder_id')->map(fn (Collection $same, $id) => [
                'id' => (int) $id, 'nama' => $names->get($id), 'jumlah' => (int) $same->sum('jumlah'), 'banyak' => (int) $same->sum('banyak'),
            ])->values()->all(),
        ];
    }

    /* ------------------------------------------------------------------
     | Sumber data: aturan "tepat satu kali"
     * ------------------------------------------------------------------ */

    private function query(string $source): Builder
    {
        return match ($source) {
            // Pembayaran tagihan, kecuali yang uangnya sudah diwakili deposit atau transaksi Duitku. Metode deposit /
            // duitku tanpa hubungan itu tetap dikirim (ditandai perlu_dicek) supaya uang tidak hilang diam-diam.
            'bayar' => Payment::query()
                ->where(fn (Builder $q) => $q->whereNull('payments.payment_method')
                    ->orWhereNotIn('payments.payment_method', [Payment::METHOD_DEPOSIT, 'duitku'])
                    ->orWhere(fn (Builder $q) => $q->where('payments.payment_method', Payment::METHOD_DEPOSIT)
                        ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('deposit_allocations')->whereColumn('deposit_allocations.payment_id', 'payments.id'))
                        ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('customer_deposits')->whereColumn('customer_deposits.payment_id', 'payments.id')->where('customer_deposits.is_cash', false)))
                    ->orWhere(fn (Builder $q) => $q->where('payments.payment_method', 'duitku')
                        ->whereNull('payments.online_payment_id')
                        ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('online_payments')->whereColumn('online_payments.payment_id', 'payments.id')))),
            'bayar-batal' => CancelledTransaction::query()->where('cancelled_transactions.source', CancelledTransaction::PAYMENT),
            'deposit-batal' => CancelledTransaction::query()->where('cancelled_transactions.source', CancelledTransaction::DEPOSIT),
            'refund-batal' => CancelledTransaction::query()->where('cancelled_transactions.source', CancelledTransaction::REFUND),
            'deposit' => CustomerDeposit::query()->where('customer_deposits.is_cash', true)->whereNull('customer_deposits.online_payment_id'),
            // Sandbox di production bukan uang sungguhan.
            'duitku' => OnlinePayment::query()->where('online_payments.status', OnlinePayment::STATUS_PAID)
                ->when(app()->environment('production'), fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('online_payments.is_sandbox')->orWhere('online_payments.is_sandbox', false))),
            'refund' => DepositRefund::query()->whereNull('deposit_refunds.service_refund_id'),
            // Termasuk yang dibatalkan setelah dibayar; yang batal sebelum dibayar tidak pernah menjadi uang keluar.
            'refund-layanan' => ServiceRefund::query()->whereNotNull('service_refunds.paid_at')
                ->whereIn('service_refunds.status', [ServiceRefund::STATUS_PAID, ServiceRefund::STATUS_CANCELLED]),
            'revenue-share' => RevenueShare::query()->whereNotNull('revenue_shares.paid_at')
                ->whereIn('revenue_shares.status', [RevenueShare::STATUS_PAID, RevenueShare::STATUS_CANCELLED])
                ->where(fn (Builder $q) => $q->whereNull('revenue_shares.payout_method')->orWhere('revenue_shares.payout_method', '!=', 'deposit')),
        };
    }

    private function changedColumn(string $source): string
    {
        return match ($source) {
            'bayar' => 'payments.updated_at',
            'bayar-batal', 'deposit-batal', 'refund-batal' => 'cancelled_transactions.cancelled_at',
            'deposit' => 'customer_deposits.updated_at',
            'duitku' => 'online_payments.updated_at',
            'refund' => 'deposit_refunds.created_at', // tidak pernah diubah
            'refund-layanan' => 'service_refunds.updated_at',
            'revenue-share' => 'revenue_shares.updated_at',
        };
    }

    private function changedAt(string $source, Model $model): CarbonInterface
    {
        return $model->{substr(strrchr($this->changedColumn($source), '.'), 1)};
    }

    /** Batasi tanggal transaksi. Kolom waktu (Duitku, revenue share) dihitung sebagai tanggal WIB. */
    private function between(Builder $query, string $source, ?string $from, ?string $to): Builder
    {
        $time = ['duitku' => 'online_payments.paid_at', 'revenue-share' => 'revenue_shares.paid_at'][$source] ?? null;
        if ($time) {
            $local = fn (string $date) => Carbon::parse($date, self::TIMEZONE)->startOfDay()->setTimezone(config('app.timezone'));

            return $query->when($from, fn (Builder $q) => $q->where($time, '>=', $local($from)))
                ->when($to, fn (Builder $q) => $q->where($time, '<', $local(Carbon::parse($to)->addDay()->toDateString())));
        }
        $date = self::MONEY_DATE[$source];

        return $query->when($from, fn (Builder $q) => $q->whereRaw("DATE($date) >= ?", [$from]))
            ->when($to, fn (Builder $q) => $q->whereRaw("DATE($date) <= ?", [$to]));
    }

    /* ------------------------------------------------------------------
     | Bentuk baris
     * ------------------------------------------------------------------ */

    /**
     * @param  Collection<int, Model>  $models
     * @return array<int, array{data: array<string, mixed>, bukti: ?string}> kunci = id model
     */
    private function present(string $source, Collection $models): array
    {
        if (str_ends_with($source, self::ARCHIVED)) {
            return $this->presentArchived(substr($source, 0, -strlen(self::ARCHIVED)), new EloquentCollection($models->all()));
        }

        $models = new EloquentCollection($models->all());
        $customer = fn ($q) => $q->withTrashed()->select('id', 'name', 'is_mitra');
        $billing = ['billing' => fn ($q) => $q->withTrashed()->select('id', 'invoice_number', 'customer_id', 'customer_name'), 'billing.customer' => $customer];
        $bukti = fn (Model $m) => $m->proof_path;

        [$relations, $shape] = match ($source) {
            'bayar' => [$billing + ['creator:id,name', 'verifier:id,name', 'destinationAccount', 'cashAccount'], $this->payment(...)],
            'deposit' => [['customer' => $customer, 'creator:id,name', 'verifier:id,name', 'destinationAccount', 'cashAccount'], $this->deposit(...)],
            'duitku' => [['customer' => $customer, 'creator:id,name', 'payment.billing' => $billing['billing'], 'payments.billing' => $billing['billing'], 'deposit',
                'billing' => $billing['billing']], $this->online(...)],
            'refund' => [['deposit.customer' => $customer, 'creator:id,name', 'sourceAccount', 'sourceCash'], $this->depositRefund(...)],
            'refund-layanan' => [['customer' => $customer, 'payer:id,name', 'canceller:id,name', 'sourceAccount', 'sourceCash'], $this->serviceRefund(...)],
            'revenue-share' => [['customer' => $customer, 'payer:id,name', 'canceller:id,name', 'sourceAccount', 'sourceCash'], $this->revenueShare(...)],
        };
        if ($source === 'duitku') {
            $bukti = fn () => null;
        }
        $models->loadMissing($relations);

        return $models->mapWithKeys(fn (Model $m) => [$m->getKey() => ['data' => $shape($m), 'bukti' => $bukti($m)]])->all();
    }

    /**
     * Baris yang sudah dihapus: dibentuk ulang dari salinannya lewat jalur yang sama, lalu diberi status dibatalkan.
     *
     * @param  EloquentCollection<int, CancelledTransaction>  $archived
     * @return array<int, array{data: array<string, mixed>, bukti: ?string}>
     */
    private function presentArchived(string $source, EloquentCollection $archived): array
    {
        $archived->load(['cancellation.decider:id,name', 'customer:id,name,is_mitra']);
        $class = ['bayar' => Payment::class, 'deposit' => CustomerDeposit::class, 'refund' => DepositRefund::class][$source];
        $originals = $class::hydrate($archived->map(fn (CancelledTransaction $c) => ['id' => $c->original_id] + $c->snapshot)->all());
        if ($source === 'refund') {
            // Depositnya bisa saja ikut dibatalkan belakangan: nomor & pelanggannya diambil dari arsip.
            foreach ($archived->values() as $i => $c) {
                $originals[$i]->setRelation('deposit', (new CustomerDeposit(['customer_id' => $c->customer_id, 'deposit_number' => $c->number]))->setRelation('customer', $c->customer));
            }
        }
        $rows = $this->present($source, $originals->toBase());

        return $archived->mapWithKeys(fn (CancelledTransaction $c) => [$c->id => [
            'data' => ['diubah_at' => $this->time($c->cancelled_at)]
                + $this->cancelled($rows[$c->original_id]['data'], $c->cancellation?->decider, $c->cancellation?->decided_by, $c->cancelled_at, $c->cancellation?->reason),
            'bukti' => $rows[$c->original_id]['bukti'],
        ]])->all();
    }

    /** Baris yang sama, berstatus dibatalkan. */
    private function cancelled(array $row, ?User $by, ?int $byId, ?CarbonInterface $at, ?string $reason): array
    {
        return array_merge($row, [
            'status' => 'dibatalkan',
            'dibatalkan' => $this->actor($by, $byId, $at) + ['alasan' => $reason],
        ]);
    }

    private function payment(Payment $p): array
    {
        $method = $p->payment_method;
        $sender = array_filter([$p->sender_account_name, $p->sender_bank, $p->sender_account_number]);

        return $this->incoming($p, 'bayar', 'pembayaran', [
            'tanggal_bayar' => $this->date($p->moneyDate()),
            'tanggal_transfer' => $this->date($p->transfer_date),
            'tagihan' => $p->billing ? ['id' => $p->billing->id, 'nomor' => $p->billing->invoice_number] : null,
            'pelanggan' => $this->customer($p->billing?->customer, $p->billing?->customer_id, $p->billing?->customer_name),
            'pengirim' => $sender ? ['nama' => $p->sender_account_name, 'bank' => $p->bankLabel(), 'rekening' => $p->sender_account_number] : null,
        ], match (true) {
            $method === Payment::METHOD_DEPOSIT => ['deposit_tanpa_saldo'],
            $method === 'duitku' => ['duitku_tanpa_transaksi'],
            default => [],
        });
    }

    private function deposit(CustomerDeposit $d): array
    {
        return $this->incoming($d, 'deposit', 'deposit', [
            'tanggal_bayar' => $this->date($d->moneyDate()),
            'tanggal_transfer' => null,
            'tagihan' => null,
            'pelanggan' => $this->customer($d->customer, $d->customer_id),
            'pengirim' => null,
        ], $d->payment_method === 'duitku' ? ['duitku_tanpa_transaksi'] : []);
    }

    /** Bagian yang sama untuk pembayaran & deposit. */
    private function incoming(Payment|CustomerDeposit $m, string $prefix, string $kind, array $own, array $checks): array
    {
        $method = $m->payment_method;
        if ($checks === [] && ! array_key_exists((string) $method, Payment::METHODS)) {
            $checks[] = 'metode_tidak_dikenal';
        }
        if ($method === Payment::METHOD_TRANSFER && ! $m->destination_account_id) {
            $checks[] = 'rekening_tujuan_kosong';
        }
        if ($method === 'cash' && ! $m->cash_account_id) {
            $checks[] = 'kas_kosong';
        }

        return [
            'id' => $prefix.'-'.$m->id,
            'jenis' => $kind,
            // Tunai dari operator / kasir / owner belum menjadi uang masuk sampai diterima admin.
            'status' => $m->isCashPending() ? 'belum_diterima' : 'dikonfirmasi',
            'metode' => $this->method($method),
            'jumlah' => $this->rupiah($m->amount),
            'tanggal_bayar' => $own['tanggal_bayar'],
            'waktu_transfer' => null, // billing hanya menyimpan tanggal transfer
            'tanggal_transfer' => $own['tanggal_transfer'],
            'tagihan' => $own['tagihan'],
            'pelanggan' => $own['pelanggan'],
            'rekening_tujuan' => $m->isCashPending() ? null : $this->account($m->destinationAccount ?? $m->cashAccount),
            'pengirim' => $own['pengirim'],
            'nomor_referensi' => $m->reference_number,
            'kelompok' => $m->receipt_group,
            'catatan' => $m->notes,
            'dicatat' => $this->actor($m->creator, $m->created_by, $m->created_at),
            'diverifikasi' => $m->verified_at ? $this->actor($m->verifier, $m->verified_by, $m->verified_at) : null,
            'dibatalkan' => null,
            'ada_bukti' => filled($m->proof_path),
            'perlu_dicek' => [...$checks, ...$this->fraction($m->amount)],
            'diubah_at' => $this->time($m->updated_at),
        ];
    }

    private function online(OnlinePayment $o): array
    {
        $payments = $o->payments->concat($o->payment ? [$o->payment] : [])->unique('id')->sortBy('id');
        $parts = $payments->map(fn (Payment $p) => ['jenis' => 'tagihan', 'pembayaran_id' => $p->id,
            'tagihan' => $p->billing ? ['id' => $p->billing->id, 'nomor' => $p->billing->invoice_number] : null, 'jumlah' => $this->rupiah($p->amount)])->values()->all();
        if ($o->deposit) {
            $parts[] = ['jenis' => 'saldo', 'deposit_id' => $o->deposit->id, 'nomor' => $o->deposit->deposit_number, 'jumlah' => $this->rupiah($o->deposit->amount)];
        }
        $recorded = (float) $payments->sum('amount') + (float) ($o->deposit?->amount ?? 0);

        return [
            'id' => 'duitku-'.$o->id,
            'jenis' => 'duitku',
            'status' => 'dikonfirmasi',
            'metode' => 'duitku',
            'jumlah' => $this->rupiah($o->amount),
            'biaya_admin' => $o->fee === null ? null : $this->rupiah($o->fee),
            'jumlah_bersih' => $o->net_amount === null ? null : $this->rupiah($o->net_amount),
            'penanggung_biaya' => GatewayFeeService::feeBearer() === 'customer' ? 'pelanggan' : 'perusahaan',
            'tanggal_settlement' => $this->date($o->settlement_date),
            'kanal' => $o->payment_code ? $o->paymentCodeLabel() : null,
            'tanggal_bayar' => $o->paid_at?->copy()->setTimezone(self::TIMEZONE)->toDateString(),
            'waktu_transfer' => $this->time($o->paid_at),
            'tanggal_transfer' => null,
            'tagihan' => $o->billing ? ['id' => $o->billing->id, 'nomor' => $o->billing->invoice_number] : null,
            'pelanggan' => $this->customer($o->customer, $o->customer_id),
            'rekening_tujuan' => null,
            'pengirim' => null,
            'nomor_referensi' => $o->reference ?: $o->merchant_order_id,
            'nomor_pesanan' => $o->merchant_order_id,
            'kelompok' => null,
            'catatan' => $o->review_note,
            'rincian' => $parts,
            'dicatat' => $this->actor($o->creator, $o->created_by, $o->paid_at),
            'diverifikasi' => null,
            'dibatalkan' => null,
            'ada_bukti' => false,
            'uji_coba' => (bool) $o->is_sandbox,
            'perlu_dicek' => match (true) {
                $parts === [] => ['belum_tercatat'],
                abs($recorded - (float) $o->amount) >= 1 => ['rincian_berbeda'],
                default => [],
            },
            'diubah_at' => $this->time($o->updated_at),
        ];
    }

    private function depositRefund(DepositRefund $r): array
    {
        return $this->outgoing($r, 'refund', 'refund_deposit', $r->payment_method, $this->date($r->refund_date), $r->deposit?->customer, $r->deposit?->customer_id,
            $r->reference_number, $r->reason, $this->actor($r->creator, $r->created_by, $r->created_at), $r->deposit?->deposit_number, $r->created_at);
    }

    private function serviceRefund(ServiceRefund $r): array
    {
        $row = $this->outgoing($r, 'refund-layanan', 'refund_layanan', $r->payment_method, $this->date($r->paid_date), $r->customer, $r->customer_id,
            $r->reference_number, $r->reason, $this->actor($r->payer, $r->paid_by, $r->paid_at), $r->refund_number, $r->updated_at);

        return $r->status === ServiceRefund::STATUS_CANCELLED ? $this->cancelled($row, $r->canceller, $r->cancelled_by, $r->cancelled_at, $r->cancel_reason) : $row;
    }

    private function revenueShare(RevenueShare $r): array
    {
        // paid_at bisa diisi mundur; data sebelum payout_recorded_at ada memakai perubahan terakhirnya.
        $row = $this->outgoing($r, 'revenue-share', 'revenue_share', $r->payout_method, $r->paid_at?->copy()->setTimezone(self::TIMEZONE)->toDateString(), $r->customer,
            $r->customer_id, $r->payout_reference, $r->notes, $this->actor($r->payer, $r->paid_by, $r->payout_recorded_at ?? $r->updated_at), $r->number, $r->updated_at);

        return $r->status === RevenueShare::STATUS_CANCELLED ? $this->cancelled($row, $r->canceller, $r->cancelled_by, $r->cancelled_at, $r->cancel_reason) : $row;
    }

    private function outgoing(DepositRefund|ServiceRefund|RevenueShare $m, string $prefix, string $kind, ?string $method, ?string $date, ?Customer $customer, ?int $customerId,
        ?string $reference, ?string $notes, array $recorded, ?string $number, ?CarbonInterface $changed): array
    {
        $checks = [];
        if (! array_key_exists((string) $method, Payment::METHODS)) {
            $checks[] = 'metode_tidak_dikenal';
        }
        if (! $m->source_account_id && ! $m->source_cash_id) {
            $checks[] = 'sumber_kosong';
        }

        return [
            'id' => $prefix.'-'.$m->id,
            'jenis' => $kind,
            'nomor' => $number,
            'status' => 'dibayar',
            'metode' => $this->method($method),
            'jumlah' => $this->rupiah($m->amount),
            'tanggal_bayar' => $date,
            'penerima' => $this->customer($customer, $customerId, $m->customer_name ?? null) + [
                'bank' => $m->recipient_bank, 'rekening' => $m->recipient_account_number, 'atas_nama' => $m->recipient_account_name,
            ],
            'rekening_sumber' => $this->account($m->sourceAccount ?? $m->sourceCash),
            'nomor_referensi' => $reference,
            'catatan' => $notes,
            'dicatat' => $recorded,
            'dibatalkan' => null,
            'ada_bukti' => filled($m->proof_path),
            'perlu_dicek' => [...$checks, ...$this->fraction($m->amount)],
            'diubah_at' => $this->time($changed),
        ];
    }

    /** Rekening bank / kas dengan id teks yang sama di semua endpoint ("bank-1", "kas-2"). */
    private function account(CompanyBankAccount|CashAccount|null $a): ?array
    {
        return match (true) {
            $a instanceof CompanyBankAccount => ['id' => 'bank-'.$a->id, 'jenis' => 'bank', 'nama' => $a->label ?: $a->bankLabel().' '.$a->account_number,
                'bank' => $a->bankLabel(), 'kode_bank' => $a->bank_code, 'nomor' => $a->account_number, 'atas_nama' => $a->account_name],
            $a instanceof CashAccount => ['id' => 'kas-'.$a->id, 'jenis' => 'kas', 'nama' => $a->name, 'bank' => null, 'kode_bank' => null, 'nomor' => null, 'atas_nama' => null],
            default => null,
        };
    }

    private function customer(?Customer $c, ?int $id, ?string $name = null): array
    {
        return ['jenis' => $c?->is_mitra ? 'mitra' : 'pelanggan', 'id' => $id, 'nama' => $c?->name ?? $name];
    }

    private function actor(?User $user, ?int $id, ?CarbonInterface $at): array
    {
        return ['oleh_id' => $id, 'oleh' => $user?->name, 'pada' => $this->time($at)];
    }

    /** @param Collection<int, object> $groups */
    private function totals(Collection $groups): array
    {
        $banks = CompanyBankAccount::query()->get()->keyBy('id');
        $cash = CashAccount::query()->get()->keyBy('id');

        return [
            'jumlah' => (int) $groups->sum('jumlah'),
            'banyak' => (int) $groups->sum('banyak'),
            'per_rekening' => $groups->groupBy(fn ($g) => $g->metode.'|'.$g->bank_id.'|'.$g->kas_id)->map(fn (Collection $same) => [
                'metode' => $this->method($same[0]->metode),
                'rekening' => $this->account($banks->get($same[0]->bank_id) ?? $cash->get($same[0]->kas_id)),
                'jumlah' => (int) $same->sum('jumlah'),
                'banyak' => (int) $same->sum('banyak'),
            ])->values()->all(),
        ];
    }

    private function method(?string $method): ?string
    {
        return self::METHODS[$method] ?? $method;
    }

    private function rupiah(mixed $value): int
    {
        return (int) round((float) $value);
    }

    /** @return list<string> */
    private function fraction(mixed $value): array
    {
        return abs((float) $value - round((float) $value)) >= 0.005 ? ['nominal_berpecahan'] : [];
    }

    private function date(?CarbonInterface $value): ?string
    {
        return $value?->toDateString();
    }

    private function time(?CarbonInterface $value): ?string
    {
        return $value?->copy()->setTimezone(self::TIMEZONE)->toIso8601String();
    }

    /** Waktu dari finance → jam yang tersimpan di database. Tanpa zona = WIB. */
    private function parseSince(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }
        // "+07:00" yang tidak di-encode di URL sampai sebagai spasi.
        $value = preg_replace('/(T\d{2}:\d{2}\S*) (\d{2}:?\d{2})$/', '$1+$2', trim($value));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?)?$/', $value) || strtotime($value) === false) {
            throw ValidationException::withMessages(['diubah_sejak' => 'Waktu tidak valid. Contoh: 2026-12-24T09:00:00+07:00.']);
        }

        return Carbon::parse($value, self::TIMEZONE)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
    }

    /** @return array{u: string, s: int, i: int}|null */
    private function parseCursor(?string $value, int $sources): ?array
    {
        if (blank($value)) {
            return null;
        }
        $data = json_decode((string) base64_decode(strtr($value, '-_', '+/'), true), true);
        if (! is_array($data) || ! is_string($data['u'] ?? null) || ! preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $data['u'])
            || ! is_int($data['s'] ?? null) || $data['s'] < 0 || $data['s'] >= $sources || ! is_int($data['i'] ?? null)) {
            throw ValidationException::withMessages(['kursor' => 'Kursor tidak valid.']);
        }

        return ['u' => $data['u'], 's' => $data['s'], 'i' => $data['i']];
    }
}
