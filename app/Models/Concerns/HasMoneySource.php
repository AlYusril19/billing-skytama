<?php

namespace App\Models\Concerns;

use App\Models\CashAccount;
use App\Models\CompanyBankAccount;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sumber uang keluar: rekening bank atau kas tunai perusahaan. */
trait HasMoneySource
{
    public function sourceAccount(): BelongsTo
    {
        return $this->belongsTo(CompanyBankAccount::class, 'source_account_id');
    }

    public function sourceCash(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'source_cash_id');
    }

    /** Untuk tampilan, mis. "BCA · 123 · a.n. PT" atau "Kas Brankas" (null bila tidak dicatat). */
    public function sourceLabel(): ?string
    {
        return $this->sourceAccount?->displayName() ?? $this->sourceCash?->name;
    }
}
