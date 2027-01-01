<?php

namespace App\Services\Billing;

use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\CollectionAssignment;
use App\Models\CustomerService;
use App\Models\Payment;
use App\Models\User;
use App\Services\Finance\FinanceFeed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rekap bayar tahunan: satu baris per layanan, kolom Jan–Des.
 *
 * Isi sel (per layanan per bulan periode; beberapa tagihan di bulan yang sama dijumlah):
 * - none      : belum ada tagihan bulan itu (sebelum aktif / belum generate).
 * - unpaid    : kosong = belum dibayar sama sekali (overdue bila lewat jatuh tempo).
 * - partial   : baru dibayar sebagian; tampil yang sudah dibayar + sisa.
 * - paid      : lunas dengan uang (tunai/transfer/online); tampil nominal yang dibayar.
 * - deposit   : lunas seluruhnya dari saldo deposit = dibayar di muka / kelebihan bulan
 *               sebelumnya → tampil "lunas" (seperti rekap manual).
 * - compensated: lunas karena kompensasi gangguan (tanpa uang masuk).
 * - cancelled : tagihan dibatalkan.
 * `cash` = uang untuk bulan itu: pembayaran di web (tanpa kelebihan yang sudah dipindah ke saldo, karena saldo itu
 * melunasi bulan lain) + `before`, yang dibayar sebelum migrasi (Tagihan Manual & saldo awal).
 *
 * Dua sudut pandang (kolom `received` = uang di sel itu):
 * - BASIS_PAYMENT: uang ditaruh di bulan DITERIMA (sumber FinanceFeed, cocok dengan Pendapatan Bersih & web finance).
 *   Tunggakan Maret + Juni yang dibayar Desember → Desember berisi keduanya; Maret & Juni tampil "lunas".
 * - BASIS_INVOICE: uang ditaruh di bulan TAGIHAN yang dibayar.
 * Tanda tambahan: `comp` (ada potongan kompensasi), `deposit` (sebagian dari deposit).
 */
class PaymentMatrixService
{
    public const BASIS_PAYMENT = 'payment';

    public const BASIS_INVOICE = 'invoice';

    public const BASES = [
        self::BASIS_PAYMENT => 'Menurut pembayaran',
        self::BASIS_INVOICE => 'Menurut invoice',
    ];

    public function __construct(private FinanceFeed $feed) {}

    public const STATUS_FILTERS = [
        'arrears' => 'Ada tunggakan',
        'clear' => 'Lunas semua',
    ];

    /** Petugas kolektif hanya melihat pelanggan yang ditugaskan kepadanya. */
    public static function scopedToCollector(User $user): bool
    {
        return ! $user->canAny(['reports.view', 'collection.view', 'collection.report'])
            && $user->can('collection.tasks');
    }

    /**
     * @param  array{village?: ?string, package_id?: ?int, service_status?: ?string, status?: ?string, search?: ?string}  $filters
     */
    public function build(int $year, array $filters = [], ?User $collector = null, string $basis = self::BASIS_INVOICE): array
    {
        $money = $basis === self::BASIS_PAYMENT ? $this->money($year) : null;
        $months = range(1, $this->lastMonth($year));
        $today = now()->toDateString();

        $services = $this->services($year, $filters, $collector, $money === null ? null : array_keys($money));
        $cells = $this->cells($year, $services->pluck('id')->all(), $today);

        $rows = $services->map(function (CustomerService $service) use ($months, $cells, $money) {
            $row = [
                'service' => $service,
                'customer' => $service->customer,
                'village' => trim((string) $service->customer?->village) ?: 'Tanpa desa',
                'package' => $service->package?->name ?? '-',
                'monthly_price' => (float) $service->monthly_price,
                'cells' => [],
                'outstanding' => 0.0,
                'arrears_months' => 0,
            ];

            foreach ($months as $month) {
                $cell = $cells[$service->id][$month] ?? ['state' => 'none'];
                $cell['received'] = $money === null ? ($cell['cash'] ?? 0) + ($cell['deposit'] ?? 0)
                    : ($money[$service->id][$month]['received'] ?? 0) + ($cell['before'] ?? 0);
                $cell['held'] = $money[$service->id][$month]['held'] ?? 0;
                $row['cells'][$month] = $cell;
                if (in_array($cell['state'], ['unpaid', 'partial'], true)) {
                    $row['outstanding'] += $cell['outstanding'];
                    $row['arrears_months']++;
                }
            }

            return $row;
        });

        if (($filters['status'] ?? null) === 'arrears') {
            $rows = $rows->filter(fn ($r) => $r['arrears_months'] > 0);
        } elseif (($filters['status'] ?? null) === 'clear') {
            $rows = $rows->filter(fn ($r) => $r['arrears_months'] === 0);
        }

        $rows = $rows->sortBy([
            fn ($a, $b) => strnatcasecmp($a['village'], $b['village']),
            fn ($a, $b) => strnatcasecmp((string) $a['customer']?->fieldName(), (string) $b['customer']?->fieldName()),
        ])->values();

        return [
            'year' => $year,
            'basis' => $basis,
            'months' => $months,
            'rows' => $rows,
            'totals' => $this->totals($rows, $months),
        ];
    }

    /** Bulan terakhir yang ditampilkan: tahun berjalan s/d bulan ini (atau periode terjauh yang sudah dibuat). */
    public function lastMonth(int $year): int
    {
        if ($year < now()->year) {
            return 12;
        }

        $maxPeriod = (int) BillingPeriod::where('year', $year)->max('month');

        return $year > now()->year ? max(1, $maxPeriod) : max(now()->month, $maxPeriod);
    }

    /** Pilihan filter: desa, paket, tahun. */
    public function options(?User $collector = null): array
    {
        $villages = DB::table('customers')->whereNull('deleted_at')
            ->whereNotNull('village')->where('village', '!=', '')
            ->distinct()->orderBy('village')->pluck('village')
            ->map(fn ($v) => trim($v))->unique()->values();

        $years = BillingPeriod::query()->distinct()->orderByDesc('year')->pluck('year')
            ->push(now()->year)->unique()->sortDesc()->values();

        return [
            'villages' => $villages,
            'packages' => DB::table('service_packages')->whereNull('deleted_at')->orderBy('monthly_price')->get(['id', 'name']),
            'years' => $years,
        ];
    }

    /**
     * Uang diterima per layanan per bulan. Deposit umum (tanpa layanan) ditaruh di layanan pertama pelanggannya.
     *
     * @return array<int, array<int, array{received: int, held: int}>> [service_id][month]
     */
    private function money(int $year): array
    {
        $rows = $this->feed->incomingByService("$year-01-01", "$year-12-31");
        $first = CustomerService::query()->whereIn('customer_id', $rows->whereNull('layanan_id')->pluck('pelanggan_id')->unique()->filter())
            ->orderByDesc('id')->pluck('id', 'customer_id');

        $money = [];
        foreach ($rows as $r) {
            if ($service = $r->layanan_id ?? $first[$r->pelanggan_id] ?? null) {
                $month = (int) substr($r->bulan, 5);
                $money[$service][$month] ??= ['received' => 0, 'held' => 0];
                $money[$service][$month][$r->ditahan ? 'held' : 'received'] += $r->jumlah;
            }
        }

        return $money;
    }

    /** @param list<int>|null $paidIds layanan yang menerima uang tahun ini: selalu tampil, walau sudah putus / diarsipkan */
    private function services(int $year, array $filters, ?User $collector, ?array $paidIds = null): Collection
    {
        $search = trim((string) ($filters['search'] ?? ''));

        return CustomerService::query()
            ->with(['customer' => fn ($q) => $q->withTrashed()->select('id', 'customer_code', 'name', 'alias', 'village', 'phone'), 'package:id,name'])
            ->where(fn (Builder $q) => $q->whereHas('customer')->when($paidIds, fn (Builder $q) => $q->orWhereIn('id', $paidIds)))
            ->where(fn (Builder $q) => $q
                ->whereIn('status', [CustomerService::STATUS_ACTIVE, CustomerService::STATUS_SUSPENDED])
                ->orWhereHas('billings', fn (Builder $b) => $b->whereHas('billingPeriod', fn ($p) => $p->where('year', $year)))
                ->when($paidIds, fn (Builder $q) => $q->orWhereIn('id', $paidIds)))
            ->when($filters['village'] ?? null, fn (Builder $q, $village) => $q->whereHas('customer', fn ($c) => $c->withTrashed()->where('village', $village)))
            ->when($filters['package_id'] ?? null, fn (Builder $q, $id) => $q->where('service_package_id', $id))
            ->when($filters['service_status'] ?? null, fn (Builder $q, $status) => $q->where('status', $status))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('service_number', 'like', "%{$search}%")
                ->orWhereHas('customer', fn ($c) => $c->withTrashed()->where(fn ($c) => $c->nameLike($search)->orWhere('customer_code', 'like', "%{$search}%")))))
            ->when($collector, fn (Builder $q) => $q->whereIn('id', CollectionAssignment::query()
                ->where('collector_user_id', $collector->id)
                ->whereNull('ended_at')
                ->whereHas('period', fn ($p) => $p->where('year', $year))
                ->select('customer_service_id')))
            ->get();
    }

    /** @return array<int, array<int, array>> [service_id][month] => sel */
    private function cells(int $year, array $serviceIds, string $today): array
    {
        if ($serviceIds === []) {
            return [];
        }

        $billings = Billing::query()
            ->join('billing_periods', 'billing_periods.id', '=', 'billings.billing_period_id')
            ->where('billing_periods.year', $year)
            ->whereIn('billings.customer_service_id', $serviceIds)
            ->select('billings.id', 'billings.customer_service_id', 'billings.invoice_number', 'billings.total_amount',
                'billings.status', 'billings.due_date', 'billings.paid_at', 'billings.billing_type', 'billings.prorate_snapshot', 'billing_periods.month as period_month')
            ->withSum(['payments as cash_sum' => fn ($q) => $q->where('payment_method', '!=', Payment::METHOD_DEPOSIT)], 'amount')
            ->withSum(['payments as deposit_sum' => fn ($q) => $q->where('payment_method', Payment::METHOD_DEPOSIT)], 'amount')
            ->withSum('compensationApplications as comp_sum', 'amount')
            ->withMax(['payments as last_paid' => fn ($q) => $q->where('amount', '>', 0)], 'payment_date')
            ->get();

        $cells = [];
        foreach ($billings->groupBy(['customer_service_id', 'period_month']) as $serviceId => $byMonth) {
            foreach ($byMonth as $month => $items) {
                $cells[$serviceId][(int) $month] = $this->cell($items, $today);
            }
        }

        return $cells;
    }

    private function cell(Collection $items, string $today): array
    {
        $active = $items->where('status', '!=', Billing::STATUS_CANCELLED);
        $invoices = $items->pluck('invoice_number')->all();

        if ($active->isEmpty()) {
            return ['state' => 'cancelled', 'invoices' => $invoices, 'billing_id' => $items->first()->id];
        }

        $before = round((float) $active->sum(fn (Billing $b) => $b->openingInfo()['paid_before_cutover'] ?? 0), 2);
        $total = round((float) $active->sum('total_amount') + $before, 2);
        // Saldo deposit minus = kelebihan tagihan ini yang dipindah ke saldo.
        $moved = $active->sum(fn (Billing $b) => min(0, (float) $b->deposit_sum));
        $cash = round((float) $active->sum('cash_sum') + $before + $moved, 2);
        $deposit = round((float) $active->sum('deposit_sum') - $moved, 2);
        $comp = round((float) $active->sum('comp_sum'), 2);
        $unpaid = $active->where('status', Billing::STATUS_UNPAID);
        $outstanding = round(max(0, $total - $cash - $deposit), 2);

        if ($unpaid->isEmpty()) {
            $state = match (true) {
                $cash > 0 => 'paid',
                $deposit > 0 => 'deposit',
                $comp > 0 => 'compensated',
                default => 'paid',
            };
            $outstanding = 0.0;
        } else {
            $state = $cash + $deposit > 0 ? 'partial' : 'unpaid';
        }

        return [
            'state' => $state,
            'total' => $total,
            'cash' => $cash,
            'before' => $before,
            'paid_on' => $unpaid->isEmpty() ? $active->map(fn (Billing $b) => $b->last_paid ?? $b->paid_at?->toDateString())->max() : null,
            'deposit' => $deposit,
            'comp' => $comp,
            'outstanding' => $outstanding,
            'overdue' => $unpaid->contains(fn ($b) => $b->due_date && $b->due_date->toDateString() < $today),
            'opening' => $active->contains(fn ($b) => $b->billing_type === Billing::TYPE_OPENING),
            'invoices' => $invoices,
            'billing_id' => $active->first()->id,
        ];
    }

    private function totals(Collection $rows, array $months): array
    {
        $totals = [];
        foreach ($months as $month) {
            $cells = $rows->pluck("cells.$month");
            $totals[$month] = [
                'billed' => round($cells->sum(fn ($c) => $c['total'] ?? 0), 2),
                'received' => round($cells->sum('received'), 2),
                'outstanding' => round($cells->sum(fn ($c) => in_array($c['state'], ['unpaid', 'partial'], true) ? $c['outstanding'] : 0), 2),
                'unpaid_count' => $cells->filter(fn ($c) => in_array($c['state'], ['unpaid', 'partial'], true))->count(),
            ];
        }

        return $totals;
    }

    /** Nominal dalam ribuan seperti rekap manual: 150000 → "150", 37500 → "37,5". */
    public static function thousands(float $amount): string
    {
        $value = round($amount / 1000, 1);

        return number_format($value, fmod($value, 1.0) === 0.0 ? 0 : 1, ',', '.');
    }
}
