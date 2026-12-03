<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Status online user (dipakai di chat). Sumber: users.last_seen_at yang diperbarui middleware
 * TrackPresence pada setiap request web (termasuk polling /live/summary tiap ±60 detik selama
 * aplikasi terbuka). "Online" = terlihat dalam ONLINE_SECONDS terakhir.
 */
class Presence
{
    public const ONLINE_SECONDS = 180;

    /** Jeda minimal antar-penulisan last_seen_at per session (hemat query). */
    public const WRITE_EVERY_SECONDS = 60;

    public static function isOnline(?User $user): bool
    {
        return (bool) $user?->last_seen_at && $user->last_seen_at->gt(now()->subSeconds(self::ONLINE_SECONDS));
    }

    /** "Online", "Aktif 5 menit lalu", "Aktif kemarin 14:20", … */
    public static function label(?User $user): string
    {
        $seen = $user?->last_seen_at;
        if (! $seen) {
            return 'Belum pernah aktif';
        }
        if (self::isOnline($user)) {
            return 'Online';
        }

        return 'Aktif '.self::ago($seen);
    }

    /** @return array{online: bool, label: string} */
    public static function payload(?User $user): array
    {
        return ['online' => self::isOnline($user), 'label' => self::label($user)];
    }

    private static function ago(Carbon $at): string
    {
        $minutes = (int) $at->diffInMinutes(now());

        return match (true) {
            $minutes < 60 => max(1, $minutes).' menit lalu',
            $at->isToday() => (int) $at->diffInHours(now()).' jam lalu',
            $at->isYesterday() => 'kemarin '.$at->format('H:i'),
            default => $at->format('d/m/Y H:i'),
        };
    }
}
