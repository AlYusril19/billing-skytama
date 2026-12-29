<?php

namespace App\Models\Concerns;

use App\Models\User;
use App\Services\Finance\CashHandoverService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tunai yang dicatat selain admin (cash_holder_id = pencatatnya) dan menunggu diterima admin (verified_at). */
trait HeldCash
{
    public function cashHolder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cash_holder_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    /** Belum diterima admin, jadi belum masuk kas finance. */
    public function isCashPending(): bool
    {
        return $this->cash_holder_id !== null && $this->verified_at === null;
    }

    public function scopeCashPending(Builder $query): Builder
    {
        return $query->whereNotNull($this->qualifyColumn('cash_holder_id'))->whereNull($this->qualifyColumn('verified_at'));
    }

    /** Uang yang sudah masuk perusahaan: bukan tunai yang belum diterima admin. */
    public function scopeNotCashPending(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull($this->qualifyColumn('cash_holder_id'))->orWhereNotNull($this->qualifyColumn('verified_at')));
    }

    /** Tunai seperti ini hanya dicentang admin; selain itu mengikuti izin payments.verify. */
    public function canBeVerifiedBy(?User $user): bool
    {
        return $this->cash_holder_id === null || CashHandoverService::canReceive($user);
    }
}
