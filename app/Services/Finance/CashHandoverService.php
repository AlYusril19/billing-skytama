<?php

namespace App\Services\Finance;

use App\Models\CustomerDeposit;
use App\Models\Payment;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Payment\PaymentService;
use App\Services\Receipts\ReceiptPrintGuard;
use App\Support\Permissions;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Terima tunai: uang tunai dari pelanggan tertahan di billing sampai admin menerimanya, per hari pencatatan untuk semua orang.
 * Nama pencatat hanya informasi: serah terima antar orang (mis. kasir ke operator) tidak dicatat (keputusan owner 2026-12-29).
 * Setelah diterima barulah dihitung sebagai uang masuk kas finance (docs/API-FINANCE-V1.md).
 */
class CashHandoverService
{
    /** Berapa hari riwayat penerimaan ditampilkan (dan bisa dibatalkan dari halaman Terima Tunai). */
    public const HISTORY_DAYS = 30;

    private const MODELS = ['bayar' => Payment::class, 'deposit' => CustomerDeposit::class];

    public function __construct(private PaymentService $payments, private AuditLogger $audit) {}

    /**
     * Hanya admin: punya payments.verify lewat role selain superadmin. Tidak lewat can(), karena superadmin
     * (akun owner) selalu lolos di sana (keputusan owner 2026-12-29).
     */
    public static function canReceive(?User $user): bool
    {
        return $user !== null && $user->roles->where('name', '!=', Permissions::SUPERADMIN)
            ->contains(fn ($role) => $role->permissions->contains('name', 'payments.verify'));
    }

    /** Akun yang mencatat tunai dan menunggu diterima admin. Null = langsung masuk kas finance (dicatat admin / klien API). */
    public static function holderFor(?string $method, ?int $userId): ?int
    {
        $user = $method === 'cash' && $userId ? User::find($userId) : null;

        return $user && ! self::canReceive($user) ? $user->id : null;
    }

    public static function today(): string
    {
        return now(ReceiptPrintGuard::OFFICE_TIMEZONE)->toDateString();
    }

    /**
     * Tunai yang belum diterima, per hari pencatatan (WIB), terlama dulu. $holder: hanya yang dicatat akun ini.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function pending(?User $holder = null): Collection
    {
        return $this->groups(fn (Builder $q) => $q->cashPending()->when($holder, fn ($q) => $q->where('cash_holder_id', $holder->id)), false)->sortBy('date')->values();
    }

    /**
     * Tunai yang sudah diterima dalam HISTORY_DAYS terakhir, per hari pencatatan dan hari diterima, terbaru dulu.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function received(?User $holder = null): Collection
    {
        return $this->groups(fn (Builder $q) => $q->whereNotNull('cash_holder_id')->where('verified_at', '>=', now()->subDays(self::HISTORY_DAYS))
            ->when($holder, fn ($q) => $q->where('cash_holder_id', $holder->id)), true)
            ->sortBy([['received', 'desc'], ['date', 'desc']])->values();
    }

    /**
     * Tunai bulan ini (WIB) yang dicatat admin sendiri: langsung masuk kas finance tanpa dicentang.
     *
     * @return Collection<int, array{name: string, count: int, total: float}>
     */
    public function recordedByAdmins(): Collection
    {
        $since = now(ReceiptPrintGuard::OFFICE_TIMEZONE)->startOfMonth()->setTimezone(config('app.timezone'));

        return collect(self::MODELS)
            ->flatMap(fn (string $model) => $model::query()->where('payment_method', 'cash')->whereNull('cash_holder_id')
                ->when($model === CustomerDeposit::class, fn ($q) => $q->where('is_cash', true))
                ->where('created_at', '>=', $since)->with('creator.roles.permissions')->get(['id', 'amount', 'created_by']))
            ->filter(fn ($m) => self::canReceive($m->creator))
            ->groupBy('created_by')
            ->map(fn (Collection $rows) => ['name' => $rows[0]->creator->name, 'count' => $rows->count(), 'total' => round((float) $rows->sum('amount'), 2)])
            ->sortBy('name')->values();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function groups(callable $filter, bool $received): Collection
    {
        $customer = fn ($q) => $q->withTrashed()->select('id', 'name', 'alias');
        $rows = Payment::query()->tap($filter)
            ->with(['cashHolder:id,name', 'verifier:id,name', 'billing' => fn ($q) => $q->withTrashed()->select('id', 'invoice_number', 'customer_id', 'customer_name'), 'billing.customer' => $customer])
            ->orderBy('id')->get()->toBase()
            ->concat(CustomerDeposit::query()->tap($filter)->with(['cashHolder:id,name', 'verifier:id,name', 'customer' => $customer])->orderBy('id')->get());

        $day = fn ($at) => $at->copy()->setTimezone(ReceiptPrintGuard::OFFICE_TIMEZONE)->startOfDay();

        return $rows->groupBy(fn ($m) => $day($m->created_at)->toDateString().($received ? '|'.$day($m->verified_at)->toDateString().'|'.$m->verified_by : ''))
            ->map(function (Collection $items) use ($day, $received) {
                $date = $day($items[0]->created_at);

                return [
                    'date' => $date->toDateString(),
                    'day' => $date,
                    'days' => (int) $date->diffInDays($day(now())),
                    'received' => $received ? $day($items[0]->verified_at) : null,
                    'verifier' => $items[0]->verifier?->name,
                    'keys' => $items->map(fn ($m) => self::key($m))->implode(','),
                    'people' => $items->groupBy('cash_holder_id')->map(fn (Collection $own, int $id) => [
                        'name' => $own[0]->cashHolder?->name ?? 'Akun #'.$id,
                        'items' => $own->sortBy('created_at')->values(),
                    ] + self::sum($own))->sortBy('name')->values(),
                ] + self::sum($items);
            })->values();
    }

    /** @return array{count: int, total: float} */
    private static function sum(Collection $rows): array
    {
        return ['count' => $rows->count(), 'total' => round((float) $rows->sum('amount'), 2)];
    }

    public static function key(Payment|CustomerDeposit $money): string
    {
        return ($money instanceof Payment ? 'bayar-' : 'deposit-').$money->id;
    }

    /** Admin menerima uangnya. $keys = transaksi yang dilihat admin; bila ada yang berubah, semuanya ditolak. */
    public function receive(string $keys, User $actor): float
    {
        return $this->mark($keys, $actor, null, true);
    }

    /** Batalkan penerimaan yang salah centang: uangnya kembali menunggu diterima. */
    public function undo(string $keys, User $actor, string $note): float
    {
        return $this->mark($keys, $actor, $note, false);
    }

    private function mark(string $keys, User $actor, ?string $note, bool $received): float
    {
        $this->ensureCanReceive($actor);
        $ids = collect(explode(',', $keys))->unique()->map(function (string $key) {
            if (! preg_match('/^(bayar|deposit)-(\d{1,18})$/', $key, $m)) {
                throw new DomainException('Daftar transaksi tidak dikenali. Muat ulang halaman.');
            }

            return ['kind' => $m[1], 'id' => (int) $m[2]];
        })->groupBy('kind')->map->pluck('id');

        return DB::transaction(function () use ($ids, $actor, $note, $received) {
            $total = 0.0;
            foreach (self::MODELS as $kind => $model) {
                $wanted = $ids->get($kind, collect());
                $rows = $model::query()->whereKey($wanted->all())->whereNotNull('cash_holder_id')->orderBy('id')->lockForUpdate()->get();
                if ($rows->count() !== $wanted->count() || $rows->contains(fn ($m) => $m->isVerified() === $received)) {
                    throw new DomainException($received
                        ? 'Datanya berubah sejak halaman dibuka (sudah diterima atau dibatalkan). Periksa lagi daftarnya.'
                        : 'Datanya berubah sejak halaman dibuka. Periksa lagi daftarnya.');
                }
                foreach ($rows as $row) {
                    $row instanceof Payment ? $this->payments->verify($row, $actor, $note, $received) : $this->verifyDeposit($row, $actor, $note, $received);
                    $total += (float) $row->amount;
                }
            }

            return round($total, 2);
        });
    }

    private function verifyDeposit(CustomerDeposit $deposit, User $actor, ?string $note, bool $verified): void
    {
        $old = ['verified_at' => $deposit->verified_at?->toDateTimeString(), 'verified_by' => $deposit->verified_by];
        $deposit->forceFill(self::marks($verified, $actor, $note) + ['cash_received_date' => $verified ? self::today() : null])->save();
        $this->audit->record($verified ? 'deposit.cash_received' : 'deposit.cash_unreceived', 'deposits', $deposit, $old, [
            'verified_at' => $deposit->verified_at?->toDateTimeString(),
            'verified_by' => $deposit->verified_by,
            'cash_holder_id' => $deposit->cash_holder_id,
            'amount' => (float) $deposit->amount,
            'note' => $note,
        ], $deposit->deposit_number, ['customer_id' => $deposit->customer_id], $actor);
    }

    /** @return array<string, mixed> */
    public static function marks(bool $verified, User $actor, ?string $note): array
    {
        return ['verified_at' => $verified ? now() : null, 'verified_by' => $verified ? $actor->id : null, 'verification_note' => $note];
    }

    public function ensureCanReceive(User $actor): void
    {
        if (! self::canReceive($actor)) {
            throw new DomainException('Tunai dari operator, kasir, atau owner hanya bisa diterima oleh admin.');
        }
    }
}
