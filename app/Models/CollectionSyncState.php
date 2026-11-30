<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Status sinkronisasi terakhir PWA milik satu petugas (dipantau admin). */
class CollectionSyncState extends Model
{
    protected $fillable = [
        'user_id', 'last_snapshot_at', 'last_sync_at', 'last_success_at', 'last_heartbeat_at',
        'pending_count', 'failed_count', 'display_mode', 'storage_persisted', 'app_version', 'user_agent',
    ];

    protected $casts = [
        'last_snapshot_at' => 'datetime',
        'last_sync_at' => 'datetime',
        'last_success_at' => 'datetime',
        'last_heartbeat_at' => 'datetime',
        'pending_count' => 'integer',
        'failed_count' => 'integer',
        'storage_persisted' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
