<?php

namespace App\Services\Mitra;

use App\Models\Billing;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\MitraBandwidthChange;
use App\Models\RevenueShare;
use App\Models\ServiceCatalog;
use App\Models\ServicePackage;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\BillingService;
use App\Services\BillingPeriod\BillingPeriodService;
use App\Services\Configuration\ConfigurationService;
use App\Services\CustomerService\CustomerServiceService;
use App\Services\CustomerService\DedicatedPricing;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mitra reseller (keputusan pengguna 2026-12-08):
 * - satu layanan sistem "Mitra Reseller" untuk semua mitra (tidak tampil di katalog / paket / daftar layanan);
 * - tiap mitra punya bandwidth, harga internet per Mbps, dan tarif (biaya admin %, BHP USO %, komponen lain) sendiri;
 * - tagihan TIDAK dibuat generate bulanan: tiap bulan admin memasukkan harga pokok (total penjualan mitra),
 *   sistem menghitung pokok + biaya admin + BHP USO lalu membuat invoice mitra di periode itu;
 * - cashback dihitung per invoice (MitraCashback): invoice − (harga/Mbps × bandwidth prorata upgrade & SLA
 *   + komponen invoice); dokumen revenue share dibuat saat invoice lunas (RevenueShareService).
 */
class MitraService
{
    public function __construct(
        private DedicatedPricing $pricing,
        private BillingService $billing,
        private BillingPeriodService $periods,
        private AuditLogger $audit,
        private MitraCashback $cashback,
        private ConfigurationService $config,
    ) {}

    /** Paket sistem tunggal untuk semua mitra; dibuat otomatis bila belum ada. */
    public function package(): ServicePackage
    {
        return DB::transaction(function () {
            $catalog = ServiceCatalog::withTrashed()->where('service_type', ServiceCatalog::TYPE_MITRA)->orderBy('id')->first();

            if ($catalog?->trashed()) {
                $catalog->restore();
            }

            $catalog ??= ServiceCatalog::create([
                'code' => $this->freeCode(ServiceCatalog::class, 'code', ServiceCatalog::MITRA_CODE),
                'name' => 'Mitra Reseller',
                'service_type' => ServiceCatalog::TYPE_MITRA,
                'description' => 'Katalog sistem mitra reseller (dikelola di menu Mitra Reseller).',
                'is_active' => true,
            ]);

            $package = ServicePackage::withTrashed()->where('service_catalog_id', $catalog->id)->orderBy('id')->first();

            if ($package?->trashed()) {
                $package->restore();
            }

            return $package ?? ServicePackage::create([
                'service_catalog_id' => $catalog->id,
                'package_code' => $this->freeCode(ServicePackage::class, 'package_code', ServiceCatalog::MITRA_CODE),
                'name' => 'Mitra Reseller',
                'monthly_price' => 0,
                'installation_fee' => 0,
                'description' => 'Harga dihitung per mitra tiap bulan (harga pokok penjualan + biaya admin + BHP USO).',
                'is_active' => true,
            ]);
        });
    }

    private function freeCode(string $model, string $column, string $code): string
    {
        $candidate = $code;
        $n = 2;
        while ($model::withTrashed()->where($column, $candidate)->exists()) {
            $candidate = $code.'-'.$n++;
        }

        return $candidate;
    }

    /** @return array<string, mixed> aturan form / API daftar & ubah mitra */
    public static function rules(bool $create = true): array
    {
        $rules = DedicatedPricing::rules() + DedicatedPricing::cashbackRules() + [
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
        unset($rules['base_price'], $rules['cashback_amount']); // cashback dihitung per invoice, bukan nominal tetap
        $rules['bandwidth_down'] = ['required', 'integer', 'min:1', 'max:1000000'];
        // Harga internet per Mbps per bulan; kosong = bawaan Konfigurasi (mitra_price_per_mbps).
        $rules['price_per_mbps'] = ['nullable', 'numeric', 'min:0', 'max:9999999999'];

        // Data mitra diisi langsung (bukan memilih pelanggan SKYTAMA).
        $rules += [
            'name' => ['required', 'string', 'max:255'],
            'pic' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            // Akun Gudang ber-role "mitra" yang boleh login & melihat halaman mitra ini.
            'mitra_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
        ];

        if ($create) {
            $rules['activation_date'] = ['nullable', 'date'];
        } else {
            $rules['status'] = ['nullable', Rule::in([CustomerService::STATUS_ACTIVE, CustomerService::STATUS_SUSPENDED, CustomerService::STATUS_TERMINATED])];
            // Tanggal berlaku perubahan bandwidth / harga per Mbps (upgrade); kosong = hari ini.
            $rules['effective_date'] = ['nullable', 'date'];
            $rules['bandwidth_notes'] = ['nullable', 'string', 'max:255'];
        }

        return $rules;
    }

    /** @return array<string, mixed> aturan input tagihan bulanan mitra */
    public static function invoiceRules(): array
    {
        return [
            'period' => ['required', 'date_format:Y-m'],
            'base_price' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:150'],
            // Jam gangguan bulan itu (SLA); memotong biaya internet sehingga cashback naik.
            'sla_downtime_hours' => ['nullable', 'numeric', 'min:0', 'max:744'],
        ];
    }

    /** @return array<string, mixed> aturan ubah nominal invoice mitra (jam gangguan kosong = angka sebelumnya) */
    public static function reviseRules(): array
    {
        return array_intersect_key(self::invoiceRules(), array_flip(['base_price', 'due_date', 'notes', 'sla_downtime_hours']));
    }

    /** @return array<string, mixed> aturan filter daftar mitra */
    public static function filterRules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(CustomerService::STATUSES)],
        ];
    }

    public function query()
    {
        return CustomerService::query()->mitra()->whereHas('customer');
    }

    public function filter(array $filters)
    {
        $search = $filters['search'] ?? null;

        return $this->query()
            ->with(['customer', 'connection'])
            ->withCount(['billings as unpaid_invoices' => fn ($q) => $q->where('status', Billing::STATUS_UNPAID)])
            ->withSum(['billings as unpaid_total' => fn ($q) => $q->where('status', Billing::STATUS_UNPAID)], 'total_amount')
            ->withMax('billings as last_period_end', 'period_end')
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($search, fn ($q) => $q->where(fn ($q) => $q
                ->where('service_number', 'like', "%{$search}%")
                ->orWhereHas('customer', fn ($c) => $c->nameLike($search)->orWhere('customer_code', 'like', "%{$search}%"))))
            ->orderBy(fn ($q) => $q->select('name')->from('customers')->whereColumn('customers.id', 'customer_services.customer_id'))
            ->paginate(config('app.pagination'))
            ->withQueryString();
    }

    /** @return array{active: int, unpaid_invoices: int, unpaid_total: float, cashback_pending: float} */
    public function summary(): array
    {
        $ids = $this->query()->pluck('id');

        return [
            'active' => $this->query()->where('status', CustomerService::STATUS_ACTIVE)->count(),
            'unpaid_invoices' => Billing::whereIn('customer_service_id', $ids)->where('status', Billing::STATUS_UNPAID)->count(),
            'unpaid_total' => (float) Billing::whereIn('customer_service_id', $ids)->where('status', Billing::STATUS_UNPAID)->sum('total_amount'),
            'cashback_pending' => (float) RevenueShare::whereIn('customer_service_id', $ids)->where('status', RevenueShare::STATUS_PENDING)->sum('amount'),
        ];
    }

    /**
     * Akun Gudang ber-role mitra yang belum ditautkan (plus akun mitra $current sendiri).
     *
     * @return Collection<int, User>
     */
    public function accountOptions(?Customer $current = null): Collection
    {
        return User::query()
            ->mitraAccounts()
            ->active()
            ->where(fn ($q) => $q
                ->whereDoesntHave('mitraProfile')
                ->when($current?->mitra_user_id, fn ($q, $id) => $q->orWhere('id', $id)))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'nohp', 'alamat']);
    }

    /** Validasi akun yang ditautkan: harus akun mitra Gudang & belum dipakai mitra lain. */
    private function linkedUser(array $data, ?Customer $current = null): ?int
    {
        $id = filled($data['mitra_user_id'] ?? null) ? (int) $data['mitra_user_id'] : null;
        if ($id === null) {
            return null;
        }

        $user = User::find($id);
        if (! $user?->isMitraAccount()) {
            throw ValidationException::withMessages(['mitra_user_id' => 'Akun yang dipilih bukan akun mitra (role Gudang "mitra").']);
        }

        $taken = Customer::withTrashed()->where('mitra_user_id', $id)->when($current, fn ($q) => $q->whereKeyNot($current->id))->first();
        if ($taken) {
            throw ValidationException::withMessages(['mitra_user_id' => "Akun {$user->name} sudah ditautkan ke mitra {$taken->name}."]);
        }

        return $id;
    }

    /** Kode mitra MTR00001, terpisah dari kode pelanggan SKYTAMA. */
    private function nextCode(): string
    {
        $n = Customer::withTrashed()->where('is_mitra', true)->count() + 1;
        do {
            $code = 'MTR'.str_pad((string) $n++, 5, '0', STR_PAD_LEFT);
        } while (Customer::withTrashed()->where('customer_code', $code)->orWhere('nik', $code)->exists());

        return $code;
    }

    /** @return array<string, mixed> kolom identitas mitra di tabel customers */
    private function identity(array $data): array
    {
        return [
            'name' => trim((string) $data['name']),
            'pic' => $data['pic'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'address' => $data['address'] ?? null,
        ];
    }

    public function create(array $data): CustomerService
    {
        $userId = Auth::id();
        $components = $this->pricing->normalize($data['price_components'] ?? null);
        $package = $this->package();
        $date = Carbon::parse($data['activation_date'] ?? today())->toDateString();
        $pricePerMbps = $this->pricePerMbps($data);

        $service = DB::transaction(function () use ($data, $components, $package, $date, $userId, $pricePerMbps) {
            // Mitra disimpan sebagai baris customers (is_mitra) agar invoice & pembayaran berjalan,
            // tetapi tidak tampil di menu Pelanggan. Pelanggan milik mitra ada di project terpisah.
            $code = $this->nextCode();
            $customer = Customer::create($this->identity($data) + [
                'mitra_user_id' => $this->linkedUser($data),
                'customer_code' => $code,
                'nik' => $code, // kolom wajib & unik; mitra tidak memakai NIK pelanggan
                'google_maps_url' => '',
                'status' => 'active',
                'is_mitra' => true,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);

            try {
                $service = CustomerService::create([
                    'customer_id' => $customer->id,
                    'service_package_id' => $package->id,
                    'service_number' => app(CustomerServiceService::class)->generateServiceNumber(),
                    'activation_date' => $date,
                    'billing_start_date' => $date,
                    'billing_day' => 1,
                    'billing_term' => CustomerService::TERM_POSTPAID, // ditagih setelah penjualan bulan itu diketahui
                    'monthly_price' => 0,
                    'price_components' => $components,
                    'bandwidth_down' => (int) $data['bandwidth_down'],
                    'bandwidth_up' => filled($data['bandwidth_up'] ?? null) ? (int) $data['bandwidth_up'] : (int) $data['bandwidth_down'],
                    'price_per_mbps' => $pricePerMbps,
                    'cashback_amount' => null,
                    'cashback_payout_day' => filled($data['cashback_payout_day'] ?? null) ? (int) $data['cashback_payout_day'] : null,
                    'installation_fee' => 0,
                    'status' => CustomerService::STATUS_ACTIVE,
                    'notes' => $data['notes'] ?? null,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);
            } catch (\DomainException $e) {
                throw ValidationException::withMessages(['name' => $e->getMessage()]);
            }

            $this->recordBandwidth($service, $date, 'Bandwidth awal');

            return $service;
        });

        $this->audit->record('mitra.created', 'services', $service, null, $this->auditValues($service), $service->service_number);

        return $service->fresh(['customer', 'package.catalog']);
    }

    public function update(CustomerService $service, array $data): CustomerService
    {
        $this->ensureMitra($service);
        $before = $this->auditValues($service);

        $attributes = [
            'price_components' => $this->pricing->normalize($data['price_components'] ?? null),
            'bandwidth_down' => (int) $data['bandwidth_down'],
            'bandwidth_up' => filled($data['bandwidth_up'] ?? null) ? (int) $data['bandwidth_up'] : (int) $data['bandwidth_down'],
            'price_per_mbps' => $this->pricePerMbps($data, $service),
            'cashback_amount' => null,
            'cashback_payout_day' => filled($data['cashback_payout_day'] ?? null) ? (int) $data['cashback_payout_day'] : null,
            'notes' => $data['notes'] ?? $service->notes,
            'updated_by' => Auth::id(),
        ];

        if (filled($data['status'] ?? null)) {
            $attributes['status'] = $data['status'];
        }

        $changed = $attributes['bandwidth_down'] !== (int) $service->bandwidth_down
            || $attributes['bandwidth_up'] !== (int) $service->bandwidth_up
            || round($attributes['price_per_mbps'], 2) !== round((float) $service->price_per_mbps, 2);
        $effective = Carbon::parse($data['effective_date'] ?? today())->toDateString();

        DB::transaction(function () use ($service, $attributes, $data, $changed, $effective) {
            $service->update($attributes);
            if ($changed || ! $service->bandwidthChanges()->exists()) {
                $this->recordBandwidth($service, $effective, $data['bandwidth_notes'] ?? 'Perubahan bandwidth / harga per Mbps');
            }
            $customer = $service->customer()->first();
            $customer?->update($this->identity($data) + [
                'mitra_user_id' => $this->linkedUser($data, $customer),
                'updated_by' => Auth::id(),
            ]);
        });
        $this->audit->record('mitra.updated', 'services', $service, $before, $this->auditValues($service->fresh()), $service->service_number);

        return $service->fresh(['customer', 'package.catalog']);
    }

    /** Harga per Mbps dari input; kosong = harga mitra saat ini, lalu bawaan Konfigurasi. */
    private function pricePerMbps(array $data, ?CustomerService $service = null): float
    {
        if (filled($data['price_per_mbps'] ?? null)) {
            return round((float) $data['price_per_mbps'], 2);
        }

        return round((float) ($service?->price_per_mbps ?? $this->config->get('mitra_price_per_mbps', 0)), 2);
    }

    /** Simpan bandwidth & harga/Mbps saat ini ke riwayat pada tanggal berlaku (satu baris per tanggal). */
    private function recordBandwidth(CustomerService $service, string $date, ?string $notes = null): void
    {
        // whereDate: kolom date bisa tersimpan sebagai "Y-m-d H:i:s" (SQLite), jadi jangan cocokkan string mentah.
        $row = MitraBandwidthChange::query()->where('customer_service_id', $service->id)->whereDate('effective_date', $date)->first()
            ?? new MitraBandwidthChange(['customer_service_id' => $service->id, 'effective_date' => $date]);
        $row->fill([
            'bandwidth_down' => (int) $service->bandwidth_down,
            'bandwidth_up' => $service->bandwidth_up,
            'price_per_mbps' => (float) ($service->price_per_mbps ?? 0),
            'notes' => $notes,
            'created_by' => Auth::id(),
        ])->save();
    }

    /**
     * Rincian satu bulan: harga pokok (penjualan mitra) + komponen tarif mitra.
     * Dengan $period (Y-m) ikut dihitung cashback bulan itu (biaya internet prorata upgrade & SLA).
     *
     * @return array{base_price: float, components: list<array<string, mixed>>, total: float, cashback?: array<string, mixed>}
     */
    public function preview(CustomerService $service, mixed $basePrice, ?string $period = null, mixed $downtimeHours = null): array
    {
        $this->ensureMitra($service);
        $components = $service->price_components === null ? null : (array) $service->price_components;
        $breakdown = $this->pricing->fromInput($basePrice, $components);

        if ($period !== null) {
            $breakdown['cashback'] = $this->cashback->calculate(
                $service,
                Carbon::createFromFormat('Y-m-d', $period.'-01'),
                $breakdown,
                (float) ($downtimeHours ?? 0)
            );
        }

        return $breakdown;
    }

    /** Saran jam gangguan (SLA) bulan $period dari riwayat monitoring IP. */
    public function suggestedDowntime(CustomerService $service, string $period): float
    {
        return $this->cashback->suggestedDowntimeHours($service, Carbon::createFromFormat('Y-m-d', $period.'-01'));
    }

    /** Buat invoice mitra untuk satu bulan. */
    public function invoice(CustomerService $service, array $data): Billing
    {
        $this->ensureMitra($service);

        if ($service->status === CustomerService::STATUS_PENDING) {
            throw new \DomainException('Mitra belum aktif.');
        }

        $period = $this->periods->findOrCreateFor(Carbon::createFromFormat('Y-m-d', $data['period'].'-01'));

        return $this->billing->billMitra(
            $period,
            $service,
            $this->preview($service, $data['base_price'], $data['period'], $data['sla_downtime_hours'] ?? 0),
            filled($data['due_date'] ?? null) ? Carbon::parse($data['due_date'])->startOfDay() : null,
            $data['notes'] ?? null,
        );
    }

    /** Ubah nominal invoice mitra yang belum dibayar. */
    public function revise(Billing $billing, array $data): Billing
    {
        $service = $billing->customerService;
        $this->ensureMitra($service);

        // Jam gangguan kosong = pakai angka di invoice sebelumnya.
        $downtime = $data['sla_downtime_hours'] ?? ($billing->price_breakdown['cashback']['sla_downtime_hours'] ?? 0);

        return $this->billing->reviseMitra(
            $billing,
            $this->preview($service, $data['base_price'], Carbon::parse($billing->period_start)->format('Y-m'), $downtime),
            filled($data['due_date'] ?? null) ? Carbon::parse($data['due_date'])->startOfDay() : null,
            $data['notes'] ?? null,
        );
    }

    public function invoices(CustomerService $service)
    {
        return Billing::query()
            ->where('customer_service_id', $service->id)
            ->with('billingPeriod')
            ->withSum('payments', 'amount')
            ->orderByDesc('period_start')
            ->orderByDesc('id')
            ->paginate(12, ['*'], 'invoices_page')
            ->withQueryString();
    }

    public function ensureMitra(?CustomerService $service): void
    {
        if (! $service?->isMitra()) {
            throw new \DomainException('Layanan ini bukan mitra reseller.');
        }
    }

    private function auditValues(CustomerService $service): array
    {
        return [
            'name' => $service->customer()->value('name'),
            'mitra_user_id' => $service->customer()->value('mitra_user_id'),
            'bandwidth' => $service->bandwidthLabel(),
            'price_components' => $service->price_components,
            'price_per_mbps' => $service->price_per_mbps,
            'cashback_payout_day' => $service->cashback_payout_day,
            'status' => $service->status,
        ];
    }
}
