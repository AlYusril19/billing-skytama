<?php

namespace App\Models;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Billing extends Model
{
    use HasAuditUsers, SoftDeletes;

    protected $fillable = [
        'billing_period_id',
        'customer_id',
        'customer_service_id',

        'invoice_number',
        'billing_type',
        'billing_term',

        'customer_name',
        'service_number',
        'package_name',
        'period_start',
        'period_end',
        'period_days',
        'billed_days',

        'monthly_price',
        'subscription_amount',
        'prorate_snapshot',
        'price_breakdown',
        'installation_fee',
        'discount',
        'tax',
        'total_amount',

        'due_date',

        'status',

        'paid_at',

        'notes',

        'created_by',
        'updated_by',
    ];

    protected $casts = [

        'monthly_price' => 'decimal:2',

        'subscription_amount' => 'decimal:2',

        'prorate_snapshot' => 'array',

        'price_breakdown' => 'array',

        'period_start' => 'date',

        'period_end' => 'date',

        'period_days' => 'integer',

        'billed_days' => 'integer',

        'installation_fee' => 'decimal:2',

        'discount' => 'decimal:2',

        'tax' => 'decimal:2',

        'total_amount' => 'decimal:2',

        'due_date' => 'date',

        'paid_at' => 'datetime',

    ];

    protected static function booted(): void
    {
        // Tagihan Rp 0 (pelanggan digratiskan) tidak perlu dibayar: langsung lunas dari jalur mana pun dibuat.
        static::saving(function (Billing $billing) {
            if ($billing->status === self::STATUS_UNPAID && (float) $billing->total_amount <= 0) {
                $billing->status = self::STATUS_PAID;
                $billing->paid_at ??= now();
            }
        });

        // Revenue share mitra dibuat saat tagihan lunas (dokumen terpisah dari invoice).
        static::updated(function (Billing $billing) {
            if ($billing->wasChanged('status')) {
                app(\App\Services\RevenueShare\RevenueShareService::class)
                    ->billingStatusChanged($billing, $billing->getOriginal('status'), $billing->status);
            }
        });
    }

    public function revenueShare()
    {
        // Pencairan yang dibatalkan punya pengganti: yang berlaku = yang terbaru.
        return $this->hasOne(RevenueShare::class)->latestOfMany();
    }

    /*
    |--------------------------------------------------------------------------
    | Relations
    |--------------------------------------------------------------------------
    */

    public function billingPeriod()
    {
        return $this->belongsTo(BillingPeriod::class);
    }

    public function customer()
    {
        // Customer yang diarsipkan tetap harus bisa dibaca dari histori billing.
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function customerService()
    {
        return $this->belongsTo(CustomerService::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function depositAllocations()
    {
        return $this->hasMany(DepositAllocation::class);
    }

    public function compensationApplications()
    {
        return $this->hasMany(CompensationApplication::class);
    }

    public const TYPE_REGULAR = 'regular';

    public const TYPE_PRORATE = 'prorate';

    public const TYPE_RESTORE = 'restore';

    /** Bayar di akhir: pemakaian sampai sehari sebelum suspend / putus. */
    public const TYPE_FINAL = 'final';

    /**
     * Saldo awal dari pembukuan lama (migrasi cut-over). Nominal = sisa yang belum
     * dibayar; tidak pernah dihitung ulang oleh prorata, kompensasi, atau ubah paket.
     */
    public const TYPE_OPENING = 'opening';

    public const TYPES = [
        self::TYPE_REGULAR => 'Bulanan',
        self::TYPE_PRORATE => 'Prorata aktivasi',
        self::TYPE_RESTORE => 'Prorata restore',
        self::TYPE_FINAL => 'Tagihan akhir pemakaian',
        self::TYPE_OPENING => 'Saldo awal',
    ];

    public function isOpening(): bool
    {
        return $this->billing_type === self::TYPE_OPENING;
    }

    /** Nominalnya diisi lewat Tagihan Manual masa migrasi (bukan hasil impor saldo awal)? */
    public function isManual(): bool
    {
        return $this->isOpening() && isset($this->prorate_snapshot['manual']);
    }

    /** Label jenis tagihan untuk ditampilkan. */
    public function typeLabel(): string
    {
        return $this->isManual() ? 'Manual (migrasi)' : (self::TYPES[$this->billing_type] ?? $this->billing_type);
    }

    /**
     * Keterangan saldo awal (nominal asli, dibayar sebelum migrasi, batch).
     *
     * @return array{original_amount: float, paid_before_cutover: float, batch: ?string, month: ?string, note: ?string}|null
     */
    public function openingInfo(): ?array
    {
        if (! $this->isOpening()) {
            return null;
        }

        $snapshot = (array) $this->prorate_snapshot;

        return [
            'original_amount' => (float) ($snapshot['original_amount'] ?? $this->total_amount),
            'paid_before_cutover' => (float) ($snapshot['paid_before_cutover'] ?? 0),
            'batch' => $snapshot['batch'] ?? null,
            'month' => $snapshot['month'] ?? null,
            'note' => $snapshot['source_note'] ?? null,
        ];
    }

    /** Tagihan yang boleh dihitung ulang sistem (bukan saldo awal). */
    public function scopeSystemManaged(Builder $query): Builder
    {
        return $query->where('billing_type', '!=', self::TYPE_OPENING);
    }

    public function isPostpaid(): bool
    {
        return $this->billing_term === CustomerService::TERM_POSTPAID;
    }

    /** Invoice mitra reseller (rincian bertanda mitra_invoice)? */
    public function isMitraInvoice(): bool
    {
        return isset(((array) $this->price_breakdown)['mitra_invoice']);
    }

    /**
     * Baris invoice 1 (tagihan ke mitra): pokok tagihan + biaya admin & BHP USO dari pokok.
     *
     * @return list<array{description: string, note: ?string, amount: float}>|null
     */
    public function mitraInvoiceRows(): ?array
    {
        $b = (array) $this->price_breakdown;
        if (! isset($b['mitra_invoice'])) {
            return null;
        }

        $month = isset($b['month']) ? \Carbon\Carbon::createFromFormat('Y-m-d', $b['month'].'-01')->translatedFormat('F Y') : '';

        return [
            ['description' => trim('Pokok tagihan mitra, pemakaian '.$month), 'note' => null, 'amount' => (float) ($b['base_price'] ?? 0)],
            ...self::feeRows($b),
        ];
    }

    /**
     * Baris invoice 2 (rincian tagihan internet, hanya informasi): bandwidth prorata, potongan SLA,
     * biaya admin & BHP USO yang sama dengan invoice 1.
     *
     * @return list<array{description: string, note: ?string, amount: float}>|null
     */
    public function mitraInternetRows(): ?array
    {
        $i = ((array) $this->price_breakdown)['internet'] ?? null;
        if (! is_array($i)) {
            return null;
        }

        $rupiah = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
        $rows = [];
        foreach ($i['lines'] ?? [] as $line) {
            $rows[] = [
                'description' => $line['description'],
                'note' => $line['bandwidth_down'].' Mbps × '.$rupiah($line['price_per_mbps']).' × '.$line['days'].'/'.($i['prorate_days'] ?? 30).' hari',
                'amount' => (float) $line['amount'],
            ];
        }
        if ((float) ($i['sla']['deduction'] ?? 0) > 0) {
            $hours = rtrim(rtrim(number_format((float) $i['sla']['downtime_hours'], 2, ',', '.'), '0'), ',');
            $rows[] = ['description' => 'Potongan SLA (gangguan '.$hours.' jam)', 'note' => null, 'amount' => -(float) $i['sla']['deduction']];
        }

        return [...$rows, ...self::feeRows($i)];
    }

    /** Total rincian tagihan internet (invoice 2). */
    public function mitraInternetTotal(): float
    {
        return (float) (((array) $this->price_breakdown)['internet']['total'] ?? 0);
    }

    /** Cashback / revenue share bulan itu = invoice 1 − invoice 2 (minimal 0). */
    public function mitraCashback(): float
    {
        return (float) (((array) $this->price_breakdown)['cashback']['amount'] ?? 0);
    }

    /** Baris biaya admin / BHP USO (komponen tarif mitra, persen dari pokok). */
    private static function feeRows(array $b): array
    {
        $rupiah = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
        $rows = [];
        foreach ($b['components'] ?? [] as $c) {
            $rate = ($c['type'] ?? '') === 'percent' ? rtrim(rtrim(number_format((float) $c['value'], 4, ',', '.'), '0'), ',').'% ' : '';
            $rows[] = [
                'description' => $c['name'],
                'note' => $rate.'dari pokok tagihan '.$rupiah($b['base_price'] ?? 0),
                'amount' => (float) ($c['amount'] ?? 0),
            ];
        }

        return $rows;
    }

    /** Harga langganan setelah prorata (tagihan lama: harga bulanan penuh). */
    public function subscriptionAmount(): float
    {
        return (float) ($this->subscription_amount ?? $this->monthly_price);
    }

    /**
     * Rincian per harga bila paket diubah di tengah siklus (upgrade prorata selisih).
     *
     * @return list<array{start: string, end: string, days: int, price: float, amount: float}>
     */
    public function priceChangePieces(): array
    {
        return (array) ($this->prorate_snapshot['pieces'] ?? []);
    }

    public function isProrated(): bool
    {
        return $this->billed_days !== null && $this->period_days !== null && $this->billed_days < $this->period_days;
    }

    /*
    |--------------------------------------------------------------------------
    | Aturan tunggal piutang & overdue
    |--------------------------------------------------------------------------
    | - Status tersimpan: unpaid | paid | cancelled.
    | - "Overdue" TIDAK disimpan; dihitung otomatis: status unpaid dan hari
    |   ini sudah MELEWATI due_date (jatuh tempo hari ini belum overdue).
    | - Sisa tagihan hanya untuk status unpaid (cancelled/paid = 0).
    | Gunakan withSum('payments', 'amount') agar tidak terjadi N+1 query.
    */

    public const STATUS_UNPAID = 'unpaid';

    public const STATUS_PAID = 'paid';

    public const STATUS_CANCELLED = 'cancelled';

    public function scopeUnpaid(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_UNPAID);
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->unpaid()->whereDate('due_date', '<', today());
    }

    public function paidAmount(): float
    {
        if (array_key_exists('payments_sum_amount', $this->attributes)) {
            return (float) $this->attributes['payments_sum_amount'];
        }

        return (float) $this->payments()->sum('amount');
    }

    public function outstandingAmount(): float
    {
        if ($this->status !== self::STATUS_UNPAID) {
            return 0.0;
        }

        return max(0, round((float) $this->total_amount - $this->paidAmount(), 2));
    }

    /** Lunas karena gratis (Rp 0): bukan hasil pembayaran, saldo, atau kompensasi. */
    public function isFree(): bool
    {
        return $this->status === self::STATUS_PAID
            && (float) $this->total_amount <= 0
            && (float) $this->discount <= 0
            && ! $this->payments()->exists();
    }

    public function isOverdue(): bool
    {
        return $this->status === self::STATUS_UNPAID
            && $this->due_date !== null
            && $this->due_date->copy()->startOfDay()->lt(today());
    }

    /** Jumlah hari lewat jatuh tempo; negatif = belum jatuh tempo. */
    public function daysPastDue(): int
    {
        return (int) $this->due_date->copy()->startOfDay()->diffInDays(today(), false);
    }
}
