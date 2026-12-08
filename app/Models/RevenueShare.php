<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Revenue share / cashback pelanggan mitra (reseller). Dokumen terpisah dari invoice
 * tagihan: dibuat saat tagihan mitra lunas, nominal & tanggal cair diatur admin, lalu
 * ditandai dicairkan. Tidak mengurangi tagihan pelanggan.
 */
class RevenueShare extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_PENDING => 'Menunggu dicairkan',
        self::STATUS_PAID => 'Sudah dicairkan',
        self::STATUS_CANCELLED => 'Dibatalkan',
    ];

    public const PAYOUT_METHODS = [
        'transfer' => 'Transfer bank',
        'cash' => 'Tunai',
        'deposit' => 'Dijadikan saldo (dicatat manual)',
        'other' => 'Lainnya',
    ];

    protected $fillable = [
        'number', 'customer_id', 'customer_service_id', 'billing_id', 'customer_name', 'service_number',
        'invoice_number', 'period_start', 'period_end', 'billing_total', 'amount', 'status', 'payout_date',
        'paid_at', 'paid_by', 'payout_method', 'payout_reference', 'notes', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'billing_total' => 'decimal:2',
            'amount' => 'decimal:2',
            'payout_date' => 'date',
            'paid_at' => 'datetime',
        ];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function service()
    {
        return $this->belongsTo(CustomerService::class, 'customer_service_id')->withTrashed();
    }

    public function billing()
    {
        return $this->belongsTo(Billing::class);
    }

    public function payer()
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Menunggu cair dan tanggal cair sudah tiba / lewat. */
    public function isDue(): bool
    {
        return $this->isPending() && $this->payout_date->lte(today());
    }
}
