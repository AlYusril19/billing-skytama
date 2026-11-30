<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Snapshot / target khusus petugas (user_id) atau tim (team_id) per periode.
 * is_custom=false berarti salinan target umum saat daftar periode dibuat.
 * Tidak pernah mengubah target perusahaan (collection_targets).
 */
class CollectorTarget extends Model
{
    use Auditable, HasAuditUsers;

    public const AUDIT_MODULE = 'collection';

    protected $table = 'collection_collector_targets';

    protected $fillable = ['billing_period_id', 'user_id', 'team_id', 'target_1', 'target_2', 'is_custom', 'created_by', 'updated_by'];

    protected $casts = [
        'target_1' => 'decimal:2',
        'target_2' => 'decimal:2',
        'is_custom' => 'boolean',
    ];

    public function period(): BelongsTo
    {
        return $this->belongsTo(BillingPeriod::class, 'billing_period_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(CollectionTeam::class, 'team_id');
    }
}
