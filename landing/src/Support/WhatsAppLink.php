<?php

namespace Landing\Support;

use App\Services\Notification\NotificationService;

/**
 * Link chat WhatsApp langsung (wa.me) dengan pesan otomatis.
 * Pesan di-encode penuh (rawurlencode) sehingga isian pengunjung tidak
 * bisa menyisipkan parameter lain ke URL.
 */
final class WhatsAppLink
{
    public static function to(?string $phone, string $message = ''): ?string
    {
        $number = NotificationService::normalizePhone($phone);
        if ($number === null) {
            return null;
        }

        return 'https://wa.me/'.$number.($message !== '' ? '?text='.rawurlencode($message) : '');
    }

    /**
     * Bersihkan isian untuk dimasukkan ke pesan: buang karakter kontrol,
     * satukan spasi (multiline=false → semua jadi satu baris), batasi panjang.
     */
    public static function clean(?string $value, int $limit = 300, bool $multiline = false): string
    {
        $value = (string) $value;
        $value = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $value) ?? '';

        if ($multiline) {
            $value = preg_replace('/[^\P{C}\n]/u', '', str_replace("\r", '', $value)) ?? '';
            $value = preg_replace("/\n{3,}/", "\n\n", $value) ?? '';
        } else {
            $value = preg_replace('/\p{C}+/u', ' ', $value) ?? '';
        }

        $value = trim(preg_replace('/[ \t]+/', ' ', $value) ?? '');

        return mb_substr($value, 0, $limit);
    }
}
