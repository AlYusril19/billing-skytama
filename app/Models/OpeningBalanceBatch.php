<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu batch impor saldo awal (cut-over). Lihat App\Services\Billing\OpeningBalanceService.
 */
class OpeningBalanceBatch extends Model
{
    public const STATUS_POSTED = 'posted';

    public const STATUS_REVERTED = 'reverted';

    public const STATUSES = [
        self::STATUS_POSTED => 'Diposting',
        self::STATUS_REVERTED => 'Dibatalkan',
    ];

    protected $fillable = [
        'code', 'cutover_date', 'status', 'file_name', 'file_hash', 'rows_total',
        'billing_count', 'billing_amount', 'deposit_count', 'deposit_amount',
        'control_receivable', 'control_deposit', 'items', 'notes',
        'posted_by', 'posted_at', 'reverted_by', 'reverted_at', 'revert_reason',
    ];

    protected function casts(): array
    {
        return [
            'cutover_date' => 'date',
            'billing_amount' => 'decimal:2',
            'deposit_amount' => 'decimal:2',
            'control_receivable' => 'decimal:2',
            'control_deposit' => 'decimal:2',
            'items' => 'array',
            'posted_at' => 'datetime',
            'reverted_at' => 'datetime',
        ];
    }

    public function poster()
    {
        return $this->belongsTo(User::class, 'posted_by', 'id');
    }

    public function reverter()
    {
        return $this->belongsTo(User::class, 'reverted_by', 'id');
    }

    /** @return list<int> */
    public function billingIds(): array
    {
        return array_map('intval', (array) ($this->items['billing_ids'] ?? []));
    }

    /** @return list<int> */
    public function depositIds(): array
    {
        return array_map('intval', (array) ($this->items['deposit_ids'] ?? []));
    }

    public function billings()
    {
        return Billing::query()->whereIn('id', $this->billingIds());
    }

    public function deposits()
    {
        return CustomerDeposit::query()->whereIn('id', $this->depositIds());
    }

    public function isPosted(): bool
    {
        return $this->status === self::STATUS_POSTED;
    }
}
