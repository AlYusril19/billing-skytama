<?php

namespace App\Models;

use App\Models\Concerns\HasMoneySource;
use Illuminate\Database\Eloquent\Model;

/** Antrian refund pelanggan saat layanan diputus (dibayar admin). */
class ServiceRefund extends Model
{
    use HasMoneySource;

    protected $table = 'service_refunds';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_PENDING => 'Menunggu dibayar',
        self::STATUS_PAID => 'Sudah dibayar',
        self::STATUS_CANCELLED => 'Dibatalkan',
    ];

    protected $fillable = [
        'refund_number', 'customer_id', 'customer_service_id', 'amount', 'reason', 'status', 'details',
        'paid_date', 'payment_method', 'reference_number', 'paid_by', 'paid_at',
        'cancel_reason', 'cancelled_by', 'cancelled_at', 'created_by',
        'source_account_id', 'source_cash_id', 'recipient_bank', 'recipient_account_number', 'recipient_account_name', 'proof_path',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'details' => 'array',
        'paid_date' => 'date',
        'paid_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function service()
    {
        return $this->belongsTo(CustomerService::class, 'customer_service_id')->withTrashed();
    }

    public function payer()
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
