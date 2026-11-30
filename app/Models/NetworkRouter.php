<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Router MikroTik (Phase 11). Password API disimpan terenkripsi (APP_KEY)
 * dan tidak pernah ikut ke JSON / audit / log.
 */
class NetworkRouter extends Model
{
    use Auditable, HasAuditUsers, SoftDeletes;

    public const AUDIT_MODULE = 'network';

    public const STATUS_UNKNOWN = 'unknown';

    public const STATUS_ONLINE = 'online';

    public const STATUS_OFFLINE = 'offline';

    protected $fillable = [
        'name', 'host', 'port', 'use_ssl', 'username', 'password', 'timeout',
        'isolation_profile', 'location', 'notes', 'is_active', 'created_by', 'updated_by',
    ];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'port' => 'integer',
            'use_ssl' => 'boolean',
            'timeout' => 'integer',
            'is_active' => 'boolean',
            'health' => 'array',
            'active_sessions' => 'integer',
            'last_seen_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'offline_alerted_at' => 'datetime',
        ];
    }

    public function connections(): HasMany
    {
        return $this->hasMany(ServiceConnection::class);
    }

    public function syncLogs(): HasMany
    {
        return $this->hasMany(NetworkSyncLog::class);
    }

    public function actions(): HasMany
    {
        return $this->hasMany(NetworkAction::class);
    }

    /** Metode suspend: ganti ke profile isolir bila diisi, selain itu disable secret. */
    public function suspendMethod(): string
    {
        return filled($this->isolation_profile) ? NetworkAction::METHOD_PROFILE : NetworkAction::METHOD_DISABLE;
    }

    public function address(): string
    {
        return ($this->use_ssl ? 'ssl' : 'tcp').'://'.$this->host.':'.$this->port;
    }

    public function isOnline(): bool
    {
        return $this->last_status === self::STATUS_ONLINE;
    }
}
