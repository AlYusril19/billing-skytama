<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Riwayat sinkronisasi PPPoE / health check per router (dipangkas setelah 90 hari). */
class NetworkSyncLog extends Model
{
    use Prunable;

    public const UPDATED_AT = null;

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(90));
    }

    public const TYPE_SYNC = 'sync';

    public const TYPE_HEALTH = 'health';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(NetworkRouter::class, 'network_router_id')->withTrashed();
    }

    public function trigger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }
}
