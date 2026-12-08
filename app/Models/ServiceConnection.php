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
        'monitor_method', 'monitor_port', 'ip_online', 'ip_latency_ms', 'ip_loss_percent',
        'ip_checked_at', 'ip_last_seen_at', 'ip_down_since', 'ip_down_event_id',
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
            'monitor_port' => 'integer',
            'ip_online' => 'boolean',
            'ip_latency_ms' => 'float',
            'ip_loss_percent' => 'integer',
            'ip_checked_at' => 'datetime',
            'ip_last_seen_at' => 'datetime',
            'ip_down_since' => 'datetime',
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

    public function ipDownEvent(): BelongsTo
    {
        return $this->belongsTo(NetworkMonitorEvent::class, 'ip_down_event_id');
    }

    /** Monitoring IP sudah diatur (IP + metode). */
    public function hasIpMonitor(): bool
    {
        return filled($this->ip_address) && filled($this->monitor_method);
    }

    /**
     * Monitoring IP dedicated berjalan: IP & metode diatur, layanan dedicated aktif, pelanggan
     * tidak diarsipkan. Butuh relasi customerService.customer (withTrashed) & customerService.package.catalog.
     */
    public function isIpMonitored(): bool
    {
        $service = $this->customerService;

        return $this->hasIpMonitor()
            && $service !== null
            && $service->status === CustomerService::STATUS_ACTIVE
            && $service->customer !== null
            && ! $service->customer->trashed()
            && $service->isDedicated();
    }

    /**
     * Status monitoring IP: not_monitored | unknown (belum / lama tidak dicek) | online
     * | reconnecting (gagal < masa tenggang) | down | never_online.
     */
    public function ipMonitorState(): string
    {
        if (! $this->isIpMonitored()) {
            return 'not_monitored';
        }

        if ($this->ip_checked_at === null || $this->ip_checked_at->lt(now()->subMinutes(self::ipStaleMinutes()))) {
            return 'unknown';
        }

        if ($this->ip_online) {
            return 'online';
        }

        if ($this->ip_down_since === null) {
            return $this->ip_last_seen_at === null ? 'never_online' : 'reconnecting';
        }

        return $this->ip_down_since->lte(now()->subMinutes(self::ipDownGraceMinutes())) ? 'down' : 'reconnecting';
    }

    public static function ipDownGraceMinutes(): int
    {
        return max(1, (int) config('services.dedicated_monitor.down_grace_minutes', 3));
    }

    public static function ipStaleMinutes(): int
    {
        return max(2, (int) config('services.dedicated_monitor.stale_minutes', 10));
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
