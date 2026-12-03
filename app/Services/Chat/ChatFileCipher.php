<?php

namespace App\Services\Chat;

use DomainException;
use Illuminate\Support\Str;

/**
 * Enkripsi file gambar chat di disk: AES-256-GCM biner (bukan Crypt::encryptString yang
 * mem-base64 dan membuat file ±1,8x lebih besar). Overhead hanya OVERHEAD byte, jadi file di
 * disk tetap ≤ 250 KB. Kunci diturunkan (HKDF) dari APP_KEY; kunci di APP_PREVIOUS_KEYS ikut
 * dicoba saat membuka, agar gambar lama tetap terbaca setelah rotasi APP_KEY.
 *
 * Format: "SKC1" | iv (12) | tag (16) | ciphertext.
 */
class ChatFileCipher
{
    private const MAGIC = 'SKC1';

    private const CIPHER = 'aes-256-gcm';

    public const OVERHEAD = 4 + 12 + 16;

    public function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, self::CIPHER, $this->keys()[0], OPENSSL_RAW_DATA, $iv, $tag, self::MAGIC);
        if ($cipher === false) {
            throw new DomainException('Gambar gagal dienkripsi.');
        }

        return self::MAGIC.$iv.$tag.$cipher;
    }

    public function decrypt(string $payload): string
    {
        if (! str_starts_with($payload, self::MAGIC) || strlen($payload) < self::OVERHEAD) {
            throw new DomainException('File gambar chat rusak atau tidak terenkripsi.');
        }
        $iv = substr($payload, 4, 12);
        $tag = substr($payload, 16, 16);
        $cipher = substr($payload, self::OVERHEAD);

        foreach ($this->keys() as $key) {
            $plain = openssl_decrypt($cipher, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, self::MAGIC);
            if ($plain !== false) {
                return $plain;
            }
        }

        throw new DomainException('Gambar chat tidak bisa dibuka (APP_KEY berubah?).');
    }

    /** @return list<string> kunci 32 byte: APP_KEY lalu APP_PREVIOUS_KEYS. */
    private function keys(): array
    {
        $raw = array_merge([(string) config('app.key')], (array) config('app.previous_keys', []));

        return array_values(array_map(function (string $key) {
            $bytes = Str::startsWith($key, 'base64:') ? base64_decode(substr($key, 7)) : $key;

            return hash_hkdf('sha256', (string) $bytes, 32, 'skytama-chat-images');
        }, array_filter($raw)));
    }
}
