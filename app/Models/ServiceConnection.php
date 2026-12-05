<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Data koneksi layanan + pemetaan ke PPPoE secret di router (Phase 11).
 *
 * Kolom secret_* dan ppp_* adalah snapshot jaringan hasil sync/tindakan,
 * terpisah dari status bisnis layanan (customer_services.status).
 */
class ServiceConnection extends Model
{
    protected $fillable = [
        'customer_service_id', 'network_router_id', 'pppoe_username', 'ip_address', 'mac_address',
        'olt', 'pon', 'onu_sn', 'onu_model', 'port', 'vlan', 'profile', 'is_active', 'notes',
        'secret_ref', 'original_profile', 'mapped_at', 'mapped_by',
        'secret_exists', 'secret_disabled', 'secret_profile', 'ppp_online', 'ppp_address', 'ppp_uptime',
        'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'vlan' => 'integer',
            'secret_exists' => 'boolean',
            'secret_disabled' => 'boolean',
            'ppp_online' => 'boolean',
            'mapped_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function customerService(): BelongsTo
    {
        return $this->belongsTo(CustomerService::class);
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(NetworkRouter::class, 'network_router_id');
    }

    public function mapper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mapped_by');
    }

    public function isMapped(): bool
    {
        return $this->network_router_id !== null && filled($this->pppoe_username);
    }

    /**
     * Ringkasan status jaringan untuk badge:
     * unmapped | unknown | missing | isolated | online | offline.
     */
    public function networkState(): string
    {
        if (! $this->isMapped()) {
            return 'unmapped';
        }

        if ($this->secret_exists === null) {
            return 'unknown';
        }

        if ($this->secret_exists === false) {
            return 'missing';
        }

        $router = $this->router;
        $isolated = $this->secret_disabled
            || ($router && filled($router->isolation_profile) && $this->secret_profile === $router->isolation_profile);

        if ($isolated) {
            return 'isolated';
        }

        return $this->ppp_online ? 'online' : 'offline';
    }

    /**
     * Status online/offline terakhir dicek ke router (health check tiap 5 menit).
     * Dianggap basi bila lebih dari 15 menit — biasanya scheduler tidak jalan.
     */
    public function onlineStatusStale(): bool
    {
        $checked = $this->router?->last_checked_at;

        return $this->isMapped() && ($checked === null || $checked->lt(now()->subMinutes(15)));
    }
}
