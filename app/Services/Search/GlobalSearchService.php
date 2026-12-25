<?php

namespace App\Services\Search;

use App\Http\Controllers\MitraPortalController;
use App\Models\Billing;
use App\Models\CollectionAssignment;
use App\Models\Collector;
use App\Models\Customer;
use App\Models\CustomerCompensation;
use App\Models\CustomerDeposit;
use App\Models\CustomerService;
use App\Models\NetworkRouter;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Models\RevenueShare;
use App\Models\ServicePackage;
use App\Models\ServiceRefund;
use App\Models\User;
use App\Services\Billing\BillingQueryService;
use App\Services\Cashier\CashierService;
use App\Services\Compensation\CompensationService;
use App\Services\Customer\CustomerService as Customers;
use App\Services\CustomerService\CustomerServiceService;
use App\Services\Deposit\DepositService;
use App\Services\Mitra\MitraService;
use App\Services\Payment\PaymentQueryService;
use App\Services\PaymentGateway\OnlinePaymentQueryService;
use App\Services\Refund\ServiceRefundService;
use App\Services\RevenueShare\RevenueShareService;
use App\Support\UserGuides;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Pencarian menyeluruh di bar atas. Setiap kelompok hanya dicari bila user punya permission halamannya
 * (sama dengan `perm:` di routes/web.php), dan memakai query yang sama dengan halaman daftarnya supaya
 * "Lihat semua" selalu cocok. Menu dicari di browser dari menu samping (public/assets/js/search.js).
 */
class GlobalSearchService
{
    public const MIN_LENGTH = 2;

    /** Hasil per kelompok: di dropdown dan di halaman hasil. */
    public const QUICK = 4;

    public const FULL = 10;

    private const BILLING_STATUSES = ['unpaid' => 'Belum lunas', 'paid' => 'Lunas', 'cancelled' => 'Dibatalkan'];

    private const SERVICE_STATUSES = ['pending' => 'Pending', 'active' => 'Aktif', 'suspended' => 'Suspend', 'terminated' => 'Diputus'];

    /**
     * @return list<array{key: string, label: string, icon: string, total: int, more: ?string, items: list<array{title: string, subtitle: string, url: string}>}>
     */
    public function search(User $user, string $term, int $limit = self::QUICK): array
    {
        $term = trim($term);
        if (mb_strlen($term) < self::MIN_LENGTH) {
            return [];
        }

        $groups = $user->isMitraAccount() ? [$this->ownInvoices($user, $term, $limit)] : $this->staffGroups($user, $term, $limit);

        return array_values(array_filter($groups, fn (?array $group) => $group !== null && $group['items'] !== []));
    }

    /** @return list<?array> */
    private function staffGroups(User $user, string $term, int $limit): array
    {
        $filter = ['search' => $term, 'per_page' => $limit];
        $when = fn (string|array $permissions, callable $group) => $user->canAny((array) $permissions) ? $group() : null;

        return [
            $when('customers.view', fn () => $this->customers($term, $limit)),
            // Kasir tidak punya daftar customer, tetapi boleh melayani pembayaran pelanggan mana pun.
            $user->can('customers.view') ? null : $when('cashier.operate', fn () => $this->cashier($term, $limit)),
            $when('collection.tasks', fn () => $this->collectorTasks($user, $term, $limit)),
            $when('services.view', fn () => $this->fromPage('services', 'Layanan', 'bx-wifi', app(CustomerServiceService::class)->filter($filter), $limit,
                fn (CustomerService $s) => [$s->service_number, [$s->customer?->displayName(), $s->package?->name, self::SERVICE_STATUSES[$s->status] ?? $s->status], route('customers.services.index', $s->customer_id)],
                route('services.index', ['search' => $term]))),
            $when('mitras.view', fn () => $this->fromPage('mitras', 'Mitra reseller', 'bx-buildings', app(MitraService::class)->filter($filter), $limit,
                fn (CustomerService $s) => [$s->customer?->displayName(), [$s->customer?->customer_code, $s->service_number], route('mitras.show', $s)],
                route('mitras.index', ['search' => $term]))),
            $when('billings.view', fn () => $this->fromPage('billings', 'Tagihan', 'bx-receipt', app(BillingQueryService::class)->filter($filter), $limit,
                fn (Billing $b) => [$b->invoice_number, [$b->customer_name, $this->rupiah($b->total_amount), self::BILLING_STATUSES[$b->status] ?? $b->status], route('billings.show', $b)],
                route('billings.index', ['search' => $term]))),
            $when(['payments.view', 'reports.view'], fn () => $this->fromPage('payments', 'Pembayaran', 'bx-money', app(PaymentQueryService::class)->paginate($filter), $limit,
                fn (Payment $p) => [$this->rupiah($p->amount).' dari '.$p->billing?->customer_name, [$p->billing?->invoice_number, $this->date($p->payment_date), $p->methodLabel(), $p->reference_number],
                    $user->can('billings.view') ? route('billings.show', $p->billing_id) : route('payments.report', ['search' => $p->billing?->invoice_number])],
                route('payments.report', ['search' => $term]))),
            $when('payments.online', fn () => $this->fromPage('online-payments', 'Pembayaran online', 'bx-credit-card', app(OnlinePaymentQueryService::class)->filter($filter, $limit), $limit,
                fn (OnlinePayment $p) => [$p->merchant_order_id, [$p->customer?->displayName() ?? $p->billing?->customer_name, $this->rupiah($p->amount), $p->statusLabel()], route('online-payments.index', ['search' => $p->merchant_order_id])],
                route('online-payments.index', ['search' => $term]))),
            $when('deposits.view', fn () => $this->fromPage('deposits', 'Deposit', 'bx-wallet', app(DepositService::class)->filter($filter, $limit), $limit,
                fn (CustomerDeposit $d) => [$d->deposit_number, [$d->customer?->displayName(), $this->rupiah($d->amount), $this->date($d->received_date)], route('deposits.show', $d)],
                route('deposits.index', ['search' => $term]))),
            $when('deposits.view', fn () => $this->fromPage('refunds', 'Refund', 'bx-undo', app(ServiceRefundService::class)->filter($filter, $limit), $limit,
                fn (ServiceRefund $r) => [$r->refund_number, [$r->customer?->displayName(), $this->rupiah($r->amount), $r->statusLabel()], route('refunds.index', ['search' => $r->refund_number])],
                route('refunds.index', ['search' => $term]))),
            $when('compensations.view', fn () => $this->fromPage('compensations', 'Kompensasi', 'bx-gift', app(CompensationService::class)->filter($filter, $limit), $limit,
                fn (CustomerCompensation $c) => [$c->compensation_number, [$c->customer?->displayName(), $this->rupiah($c->amount), $c->statusLabel()], route('compensations.show', $c)],
                route('compensations.index', ['search' => $term]))),
            $when('revenue-shares.view', fn () => $this->fromPage('revenue-shares', 'Cashback mitra', 'bx-transfer', app(RevenueShareService::class)->filter($filter, $limit), $limit,
                fn (RevenueShare $s) => [$s->number, [$s->customer_name, $this->rupiah($s->amount), $s->statusLabel()], route('revenue-shares.show', $s)])),
            $when('network.view', fn () => $this->connections($term, $limit)),
            $when('network.view', fn () => $this->routers($term, $limit)),
            $when(['catalog.view', 'catalog.manage'], fn () => $this->packages($user, $term, $limit)),
            $when('customers.archive', fn () => $this->fromPage('archived', 'Arsip customer', 'bx-archive', app(Customers::class)->paginateArchived($term), $limit,
                fn (Customer $c) => [$c->displayName(), [$c->customer_code, $c->phone], route('customers.archived', ['search' => $c->customer_code])],
                route('customers.archived', ['search' => $term]))),
            $when('access.users', fn () => $this->users($term, $limit)),
            $this->guides($user, $term, $limit),
        ];
    }

    private function customers(string $term, int $limit): ?array
    {
        $query = Customer::query()->regular()->search($term);

        // Kode, nomor, atau nama yang persis sama, lalu nama yang berawalan kata itu, tampil lebih dulu.
        return $this->group('customers', 'Pelanggan', 'bx-user', (clone $query)
            ->orderByRaw('CASE WHEN customer_code = ? OR phone = ? OR name = ? THEN 0 WHEN alias = ? OR name LIKE ? OR alias LIKE ? THEN 1 ELSE 2 END', [$term, $term, $term, $term, $term.'%', $term.'%'])
            ->orderBy('name')->limit($limit)->get(),
            fn (Customer $c) => [$c->displayName(), [$c->customer_code, $c->phone, $c->village], route('customers.show', $c)],
            $query->count(), route('customers.index', ['search' => $term]));
    }

    private function cashier(string $term, int $limit): ?array
    {
        return $this->group('cashier', 'Layani pembayaran', 'bx-store-alt', app(CashierService::class)->searchCustomers($term, $limit),
            fn (array $c) => [$c['alias'] ? "{$c['name']} ({$c['alias']})" : $c['name'], [$c['code'], $c['phone'], $c['village']], route('cashier.index', ['pelanggan' => $c['id']])]);
    }

    /** Petugas kolektif hanya menemukan pelanggan yang sedang ditugaskan kepadanya. */
    private function collectorTasks(User $user, string $term, int $limit): ?array
    {
        if (! Collector::where('user_id', $user->id)->where('is_active', true)->exists()) {
            return null;
        }
        $tasks = CollectionAssignment::query()->with('customer')
            ->where('collector_user_id', $user->id)->whereNull('ended_at')
            ->whereHas('customer', fn ($c) => $c->where(fn ($c) => $c->nameLike($term)->orWhere('customer_code', 'like', "%{$term}%")))
            ->latest('id')->get()->unique('customer_id');

        return $this->group('tasks', 'Tugas saya', 'bx-task', $tasks->take($limit),
            fn (CollectionAssignment $a) => [$a->customer->displayName(), [$a->customer->customer_code, $a->village_name], route('collection.my.show', $a)],
            $tasks->count(), route('collection.my.index', ['q' => $term]));
    }

    /** Nama PPPoE & alamat IP saja; nama pelanggan sudah ada di kelompok Pelanggan. */
    private function connections(string $term, int $limit): ?array
    {
        $query = CustomerService::query()->with(['customer', 'connection'])->whereHas('customer')
            ->whereHas('connection', fn ($c) => $c->where(fn ($c) => $c->where('pppoe_username', 'like', "%{$term}%")->orWhere('ip_address', 'like', "%{$term}%")));

        return $this->group('connections', 'PPPoE & IP', 'bx-link', (clone $query)->orderBy('id')->limit($limit)->get(),
            fn (CustomerService $s) => [$s->connection->pppoe_username ?: $s->connection->ip_address, [$s->customer->displayName(), $s->service_number], route('network.mappings.index', ['search' => $s->service_number])],
            $query->count(), route('network.mappings.index', ['search' => $term]));
    }

    private function routers(string $term, int $limit): ?array
    {
        return $this->group('routers', 'Router', 'bx-server', NetworkRouter::query()
            ->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('host', 'like', "%{$term}%")->orWhere('location', 'like', "%{$term}%"))
            ->orderBy('name')->limit($limit)->get(),
            fn (NetworkRouter $r) => [$r->name, [$r->host, $r->location], route('network.routers.show', $r)]);
    }

    private function packages(User $user, string $term, int $limit): ?array
    {
        return $this->group('packages', 'Paket layanan', 'bx-package', ServicePackage::query()
            ->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('package_code', 'like', "%{$term}%"))
            ->orderBy('name')->limit($limit)->get(),
            fn (ServicePackage $p) => [$p->name, [$p->package_code, $this->rupiah($p->monthly_price).' / bulan'], $user->can('catalog.manage') ? route('service-packages.edit', $p) : route('service-packages.index')]);
    }

    private function users(string $term, int $limit): ?array
    {
        $query = User::query()->active()->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%"));

        return $this->group('users', 'Pengguna', 'bx-id-card', (clone $query)->orderBy('name')->limit($limit)->get(),
            fn (User $u) => [$u->name, [$u->email], $u->isMitraAccount() ? route('users.index', ['search' => $u->email]) : route('users.edit', $u)],
            $query->count(), route('users.index', ['search' => $term]));
    }

    private function guides(User $user, string $term, int $limit): ?array
    {
        $results = UserGuides::search($user, $term);

        return $this->group('guides', 'Panduan', 'bx-book-open', collect($results)->take($limit),
            fn (array $r) => [$r['heading'], [UserGuides::GUIDES[$r['guide']]['title']], route('guide.show', ['guide' => $r['guide'], 'sorot' => $term]).($r['id'] !== '' ? '#'.$r['id'] : '')],
            count($results), route('guide.search', ['q' => $term]));
    }

    /** Akun mitra hanya menemukan invoice miliknya sendiri. */
    private function ownInvoices(User $user, string $term, int $limit): ?array
    {
        $service = MitraPortalController::serviceFor($user);
        if (! $service) {
            return null;
        }

        return $this->group('billings', 'Tagihan', 'bx-receipt', Billing::query()
            ->where('customer_service_id', $service->id)->where('invoice_number', 'like', "%{$term}%")
            ->latest('id')->limit($limit)->get(),
            fn (Billing $b) => [$b->invoice_number, [$this->rupiah($b->total_amount), self::BILLING_STATUSES[$b->status] ?? $b->status], route('mitra-portal.billings.show', $b)]);
    }

    private function fromPage(string $key, string $label, string $icon, LengthAwarePaginator $page, int $limit, callable $item, ?string $more = null): ?array
    {
        return $this->group($key, $label, $icon, collect($page->items())->take($limit), $item, $page->total(), $more);
    }

    /** $item mengembalikan [judul, bagian keterangan, url]; $more hanya dipakai bila hasilnya lebih banyak dari yang tampil. */
    private function group(string $key, string $label, string $icon, Collection $rows, callable $item, ?int $total = null, ?string $more = null): array
    {
        $total ??= $rows->count();

        return [
            'key' => $key,
            'label' => $label,
            'icon' => $icon,
            'total' => $total,
            'more' => $total > $rows->count() ? $more : null,
            'items' => $rows->map(function ($row) use ($item) {
                [$title, $details, $url] = $item($row);

                return ['title' => (string) $title, 'subtitle' => implode(' · ', array_filter($details, fn ($d) => $d !== null && $d !== '')), 'url' => $url];
            })->values()->all(),
        ];
    }

    private function rupiah(float|string|null $amount): string
    {
        return 'Rp '.number_format((float) $amount, 0, ',', '.');
    }

    private function date(mixed $date): ?string
    {
        return $date instanceof CarbonInterface ? $date->format('d/m/Y') : ($date ? date('d/m/Y', strtotime((string) $date)) : null);
    }
}
