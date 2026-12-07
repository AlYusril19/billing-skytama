<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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
        'ppp_last_seen_at', 'ppp_down_since', 'ppp_down_event_id', 'last_synced_at',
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
            'ppp_last_seen_at' => 'datetime',
            'ppp_down_since' => 'datetime',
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

    public function downEvent(): BelongsTo
    {
        return $this->belongsTo(NetworkMonitorEvent::class, 'ppp_down_event_id');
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
     * Apakah koneksi ini ikut dipantau: layanan aktif, pelanggan tidak diarsipkan,
     * sudah dipetakan, secret ada, tidak disabled, dan tidak memakai profile isolir.
     * Butuh relasi customerService.customer (withTrashed) & router.
     */
    public function isMonitored(): bool
    {
        $service = $this->customerService;

        return $this->isMapped()
            && $service !== null
            && $service->status === CustomerService::STATUS_ACTIVE
            && $service->customer !== null
            && ! $service->customer->trashed()
            && $this->networkState() !== 'isolated'
            && $this->secret_exists === true;
    }

    /**
     * Status monitoring client:
     * not_monitored | unknown (router mati/nonaktif) | online | reconnecting (terputus < masa tenggang)
     * | down | never_online (belum pernah terlihat online sejak dipantau).
     */
    public function monitorState(): string
    {
        if (! $this->isMonitored()) {
            return 'not_monitored';
        }

        $router = $this->router;
        if (! $router || ! $router->is_active || $router->last_status !== NetworkRouter::STATUS_ONLINE) {
            return 'unknown';
        }

        if ($this->ppp_online) {
            return 'online';
        }

        if ($this->ppp_down_since === null) {
            return $this->ppp_last_seen_at === null ? 'never_online' : 'reconnecting';
        }

        return $this->ppp_down_since->lte(now()->subMinutes(self::downGraceMinutes())) ? 'down' : 'reconnecting';
    }

    /**
     * Versi SQL dari monitorState() === 'down' (untuk badge menu tanpa memuat semua baris).
     */
    public function scopeMonitoredDown(Builder $query): Builder
    {
        return $query
            ->whereNotNull('network_router_id')
            ->whereNotNull('pppoe_username')
            ->where('ppp_online', false)
            ->whereNotNull('ppp_down_since')
            ->where('ppp_down_since', '<=', now()->subMinutes(self::downGraceMinutes()))
            ->where('secret_exists', true)
            ->where(fn ($q) => $q->where('secret_disabled', false)->orWhereNull('secret_disabled'))
            ->whereHas('router', fn ($q) => $q->where('is_active', true)
                ->where('last_status', NetworkRouter::STATUS_ONLINE)
                ->where(fn ($q) => $q->whereNull('network_routers.isolation_profile')
                    ->orWhere('network_routers.isolation_profile', '')
                    ->orWhereNull('service_connections.secret_profile')
                    ->orWhereColumn('network_routers.isolation_profile', '!=', 'service_connections.secret_profile')))
            ->whereHas('customerService', fn ($q) => $q->where('status', CustomerService::STATUS_ACTIVE)->whereHas('customer'));
    }

    public static function downGraceMinutes(): int
    {
        return max(1, (int) config('services.routeros.client_down_grace_minutes', 5));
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
