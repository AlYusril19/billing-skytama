<?php

namespace App\Models;

use App\Support\Banks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Rekening milik perusahaan yang menerima transfer pelanggan (rekening tujuan).
 * Dirujuk payments / customer_deposits / collection_receipts.destination_account_id
 * untuk pencocokan dengan mutasi bank. Bank & nomor rekening dikunci setelah dipakai.
 */
class CompanyBankAccount extends Model
{
    protected $fillable = [
        'bank_code', 'bank_name', 'account_number', 'account_name', 'label',
        'is_active', 'sort_order', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('bank_code')->orderBy('id');
    }

    /** Ada rekening aktif → rekening tujuan wajib dipilih untuk transfer baru. */
    public static function hasActive(): bool
    {
        return static::query()->active()->exists();
    }

    /**
     * Pilihan untuk form: rekening aktif + (opsional) rekening yang sedang dipakai
     * walau sudah nonaktif, agar ubah info pembayaran lama tidak kehilangan pilihannya.
     *
     * @return Collection<int, self>
     */
    public static function options(?int $keepId = null): Collection
    {
        return static::query()
            ->where(fn ($q) => $q->where('is_active', true)->when($keepId, fn ($q) => $q->orWhere('id', $keepId)))
            ->ordered()->get();
    }

    public function bankLabel(): string
    {
        return $this->bank_code === Banks::OTHER
            ? ($this->bank_name ?: 'Lainnya')
            : (Banks::LIST[$this->bank_code] ?? $this->bank_code);
    }

    /** Mis. "BCA · 1234567890 · a.n. PT Skytama". */
    public function displayName(): string
    {
        return $this->bankLabel().' · '.$this->account_number.' · a.n. '.$this->account_name
            .($this->label ? ' ('.$this->label.')' : '');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'destination_account_id');
    }

    public function deposits(): HasMany
    {
        return $this->hasMany(CustomerDeposit::class, 'destination_account_id');
    }

    public function collectionReceipts(): HasMany
    {
        return $this->hasMany(CollectionReceipt::class, 'destination_account_id');
    }

    /** Sudah dirujuk transaksi → tidak boleh dihapus, bank & nomor rekening tidak boleh diubah. */
    public function isUsed(): bool
    {
        return $this->payments()->exists() || $this->deposits()->exists() || $this->collectionReceipts()->exists()
            || DepositRefund::where('source_account_id', $this->id)->exists()
            || ServiceRefund::where('source_account_id', $this->id)->exists()
            || RevenueShare::where('source_account_id', $this->id)->exists();
    }

    /** Ringkas untuk API. */
    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'bank_code' => $this->bank_code,
            'bank_name' => $this->bankLabel(),
            'account_number' => $this->account_number,
            'account_name' => $this->account_name,
            'label' => $this->label,
            'is_active' => $this->is_active,
        ];
    }
}
