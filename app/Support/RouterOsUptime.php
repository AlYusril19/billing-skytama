<?php

namespace App\Support;

/**
 * Uptime MikroTik ditampilkan dalam hari, tanpa minggu:
 * "1w2d3h4m5s" → "9d3h4m5s", "3w" → "21d", "2w1d03:04:05" → "15d03:04:05" (format ROS6/ROS7).
 * Bagian jam/menit/detik dibiarkan apa adanya.
 */
class RouterOsUptime
{
    public static function days(?string $uptime): ?string
    {
        if ($uptime === null) {
            return null;
        }

        $uptime = trim($uptime);

        return preg_replace_callback(
            '/^(\d+)w(?:(\d+)d)?/i',
            fn (array $m) => ((int) $m[1] * 7 + (int) ($m[2] ?? 0)).'d',
            $uptime
        );
    }
}
