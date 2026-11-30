<?php

namespace App\Models;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Snapshot Target 1 & Target 2 untuk satu periode billing. */
class CollectionTarget extends Model
{
    protected $table = 'collection_targets';

    use HasAuditUsers;

    protected $fillable = ['billing_period_id', 'target_1', 'target_2', 'created_by', 'updated_by'];

    protected $casts = [
        'target_1' => 'decimal:2',
        'target_2' => 'decimal:2',
    ];

    public function period(): BelongsTo
    {
        return $this->belongsTo(BillingPeriod::class, 'billing_period_id')->withTrashed();
    }
}
