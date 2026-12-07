<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Riwayat gangguan jaringan (dipangkas 90 hari setelah selesai):
 * - client : PPPoE pelanggan terputus melewati masa tenggang;
 * - router : router tidak merespons melewati batas menit;
 * - area   : banyak client satu desa / satu router down bersamaan (dugaan gangguan massal).
 */
class NetworkMonitorEvent extends Model
{
    use Prunable;

    public const KIND_CLIENT = 'client';

    public const KIND_ROUTER = 'router';

    public const KIND_AREA = 'area';

    public const KINDS = [self::KIND_CLIENT, self::KIND_ROUTER, self::KIND_AREA];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'duration_seconds' => 'integer',
        ];
    }

    public function prunable(): Builder
    {
        return static::whereNotNull('ended_at')->where('ended_at', '<', now()->subDays(90));
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(NetworkRouter::class, 'network_router_id')->withTrashed();
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(CustomerService::class, 'customer_service_id');
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereNull('ended_at');
    }

    public function isOpen(): bool
    {
        return $this->ended_at === null;
    }

    public function close(string $reason, $at = null): void
    {
        $at ??= now();

        $this->forceFill([
            'ended_at' => $at,
            'duration_seconds' => max(0, (int) $this->started_at->diffInSeconds($at, true)),
            'end_reason' => $reason,
        ])->save();
    }

    /** Durasi dalam bahasa sehari-hari, mis. "1 jam 5 menit". */
    public static function humanDuration(int $seconds): string
    {
        $minutes = intdiv(max(0, $seconds), 60);
        if ($minutes < 1) {
            return 'kurang dari 1 menit';
        }

        $days = intdiv($minutes, 1440);
        $hours = intdiv($minutes % 1440, 60);
        $mins = $minutes % 60;

        return implode(' ', array_filter([
            $days ? "{$days} hari" : null,
            $hours ? "{$hours} jam" : null,
            $mins ? "{$mins} menit" : null,
        ]));
    }
}
