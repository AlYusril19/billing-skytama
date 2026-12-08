<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasAuditUsers;
use App\Services\Billing\ServiceBillingLifecycle;
use App\Services\Notification\PortalNotifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CustomerService extends Model
{
    use Auditable, HasAuditUsers, SoftDeletes;

    public const AUDIT_MODULE = 'services';

    protected $fillable = [
        'customer_id',
        'service_package_id',
        'service_number',
        'activation_date',
        'billing_start_date',
        'billing_day',
        'billing_term',
        'first_billing_policy',
        'first_billing_snapshot',
        'monthly_price',
        'base_price',
        'price_components',
        'bandwidth_down',
        'bandwidth_up',
        'price_per_mbps',
        'cashback_amount',
        'cashback_payout_day',
        'installation_fee',
        'status',
        'notes',
        'suspension_tolerance_until',
        'suspension_tolerance_note',
        'created_by',
        'updated_by',
    ];

    protected $attributes = [
        'billing_term' => self::TERM_PREPAID,
    ];

    protected $casts = [
        'activation_date' => 'date',
        'billing_start_date' => 'date',
        'billing_day' => 'integer',
        'monthly_price' => 'decimal:2',
        'base_price' => 'decimal:2',
        'price_components' => 'array',
        'bandwidth_down' => 'integer',
        'bandwidth_up' => 'integer',
        'price_per_mbps' => 'decimal:2',
        'cashback_amount' => 'decimal:2',
        'cashback_payout_day' => 'integer',
        'installation_fee' => 'decimal:2',
        'suspension_tolerance_until' => 'date',
        'first_billing_snapshot' => 'array',
    ];

    /** Kebijakan tagihan awal (dipilih saat layanan dibuat / diaktifkan). */
    public const FIRST_BILLING_POLICIES = [
        'prorate_only' => 'Prorata saja',
        'prorate_next' => 'Prorata + bulan berikutnya',
        'full_next' => 'Mulai bulan berikutnya (tanpa prorata)',
    ];

    /**
     * Kebijakan yang untuk sementara disembunyikan dari form & ditolak validasi
     * (keputusan user 2026-11-27). Logika & label tetap ada agar data lama tetap
     * terbaca dan bisa diaktifkan lagi cukup dengan menghapusnya dari daftar ini.
     */
    public const HIDDEN_FIRST_BILLING_POLICIES = ['full_next'];

    /** @return array<string, string> kebijakan tagihan awal yang boleh dipilih */
    public static function availableFirstBillingPolicies(): array
    {
        return array_diff_key(self::FIRST_BILLING_POLICIES, array_flip(self::HIDDEN_FIRST_BILLING_POLICIES));
    }

    /**
     * Aturan bayar (jatuh tempo sama di tanggal tagih):
     * - prepaid  : tagihan tgl 5 Nov untuk pemakaian 5 Nov – 4 Des (default).
     * - postpaid : tagihan tgl 5 Des untuk pemakaian 5 Nov – 4 Des (aturan lama).
     */
    public const TERM_PREPAID = 'prepaid';

    public const TERM_POSTPAID = 'postpaid';

    public const BILLING_TERMS = [
        self::TERM_PREPAID => 'Bayar di awal',
        self::TERM_POSTPAID => 'Bayar di akhir',
    ];

    public function isPostpaid(): bool
    {
        return $this->billing_term === self::TERM_POSTPAID;
    }

    public function billingTermLabel(): string
    {
        return self::BILLING_TERMS[$this->billing_term ?: self::TERM_PREPAID];
    }

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_TERMINATED = 'terminated';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_ACTIVE,
        self::STATUS_SUSPENDED,
        self::STATUS_TERMINATED,
    ];

    protected static function booted(): void
    {
        // Aturan ISP: 1 customer = 1 layanan. Ganti paket lewat Ubah Paket; layanan
        // yang diputus diaktifkan kembali (nomor layanan & riwayat tagihan tetap).
        static::creating(function (CustomerService $service) {
            $existing = static::query()->where('customer_id', $service->customer_id)->value('service_number');

            if ($existing) {
                throw new \DomainException("Customer ini sudah memiliki layanan {$existing}. Satu customer hanya boleh satu layanan: gunakan Ubah Paket, atau aktifkan kembali layanan yang diputus.");
            }
        });

        // Prorata suspend / restore: semua jalur perubahan status (Review Suspend,
        // tindakan jaringan, Review Restore, form layanan) lewat event ini.
        static::updated(function (CustomerService $service) {
            if ($service->wasChanged('status')) {
                app(ServiceBillingLifecycle::class)
                    ->statusChanged($service, $service->getOriginal('status'), $service->status);

                // Phase 12: kabari pelanggan (WA). Kegagalan notifikasi tidak membatalkan perubahan.
                rescue(fn () => app(PortalNotifier::class)
                    ->serviceStatusChanged($service, $service->getOriginal('status'), $service->status), report: false);
            }
        });
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id');
    }

    public function package()
    {
        return $this->belongsTo(ServicePackage::class, 'service_package_id', 'id');
    }

    public function connection()
    {
        return $this->hasOne(ServiceConnection::class);
    }

    public function networkActions()
    {
        return $this->hasMany(NetworkAction::class);
    }

    /**
     * Layanan dedicated internet (katalog berjenis dedicated): harga kesepakatan,
     * tanpa PPPoE / isolir, dipantau lewat IP client, prioritas tinggi di monitoring.
     */
    public function isDedicated(): bool
    {
        return (bool) $this->package?->catalog?->isDedicated();
    }

    /**
     * Mitra reseller (paket sistem "Mitra Reseller"): tagihan dibuat manual tiap bulan dari
     * harga pokok (penjualan mitra) + tarif admin / BHP USO mitra, plus cashback di luar invoice.
     */
    public function isMitra(): bool
    {
        return (bool) $this->package?->catalog?->isMitra();
    }

    /** Bandwidth kesepakatan (dedicated / mitra), mis. "300/300 Mbps"; null = ikut paket. */
    public function bandwidthLabel(): ?string
    {
        if ($this->bandwidth_down === null && $this->bandwidth_up === null) {
            return null;
        }

        return ($this->bandwidth_down ?? '-').'/'.($this->bandwidth_up ?? $this->bandwidth_down ?? '-').' Mbps';
    }

    public function revenueShares()
    {
        return $this->hasMany(RevenueShare::class);
    }

    /** Riwayat bandwidth & harga/Mbps mitra (tanggal berlaku), terlama dulu. */
    public function bandwidthChanges()
    {
        return $this->hasMany(MitraBandwidthChange::class)->orderBy('effective_date');
    }

    /** Query: hanya layanan mitra reseller, atau hanya yang bukan mitra. */
    public function scopeMitra($query, bool $mitra = true)
    {
        $has = fn ($q) => $q->where('service_type', ServiceCatalog::TYPE_MITRA);

        return $mitra
            ? $query->whereHas('package.catalog', $has)
            : $query->whereDoesntHave('package.catalog', $has);
    }

    /** Query: hanya layanan dedicated / mitra, atau hanya bukan keduanya. */
    public function scopeDedicated($query, bool $dedicated = true)
    {
        $has = fn ($q) => $q->whereIn('service_type', ServiceCatalog::DEDICATED_TYPES);

        return $dedicated
            ? $query->whereHas('package.catalog', $has)
            : $query->whereDoesntHave('package.catalog', $has);
    }

    /**
     * Rincian harga bulanan dedicated (pokok + komponen), null untuk layanan biasa.
     *
     * @return array{base_price: float, components: list<array<string, mixed>>, total: float}|null
     */
    public function priceBreakdown(): ?array
    {
        if ($this->base_price === null) {
            return null;
        }

        return app(\App\Services\CustomerService\DedicatedPricing::class)
            ->compute((float) $this->base_price, (array) ($this->price_components ?? [])) + [
                'bandwidth_down' => $this->bandwidth_down,
                'bandwidth_up' => $this->bandwidth_up,
            ];
    }

    /** Layanan sudah dipetakan ke router + PPPoE secret (Phase 11). */
    public function isNetworkMapped(): bool
    {
        // getRelationValue: di dalam model, $this->connection adalah nama koneksi database Eloquent.
        return (bool) $this->getRelationValue('connection')?->isMapped();
    }

    public function billings()
    {
        return $this->hasMany(Billing::class);
    }

    public function deposits()
    {
        return $this->hasMany(CustomerDeposit::class);
    }

    public function compensations()
    {
        return $this->hasMany(CustomerCompensation::class);
    }

    public function packageChanges()
    {
        return $this->hasMany(ServicePackageChange::class);
    }
}
