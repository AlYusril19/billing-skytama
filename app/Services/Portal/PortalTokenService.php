<?php

namespace App\Services\Portal;

use App\Models\CustomerAccount;
use App\Models\CustomerAccountToken;
use Illuminate\Support\Str;

/**
 * Token portal pelanggan. Token asli hanya dikembalikan sekali saat dibuat;
 * database menyimpan hash SHA-256 sehingga kebocoran tabel tidak membuka akun.
 */
class PortalTokenService
{
    public const ACTIVATION_MINUTES = 1440;  // 24 jam

    public const RESET_MINUTES = 60;

    public const API_DAYS = 30;

    /** Buat token baru. Token aktivasi/reset lama yang belum dipakai dibatalkan. */
    public function issue(CustomerAccount $account, string $type, ?string $name = null): string
    {
        if ($type !== CustomerAccountToken::TYPE_API) {
            $account->tokens()->where('type', $type)->whereNull('used_at')->delete();
        }

        $plain = Str::random(64);

        $account->tokens()->create([
            'type' => $type,
            'token_hash' => hash('sha256', $plain),
            'name' => $name ? mb_substr($name, 0, 100) : null,
            'expires_at' => match ($type) {
                CustomerAccountToken::TYPE_ACTIVATION => now()->addMinutes(self::ACTIVATION_MINUTES),
                CustomerAccountToken::TYPE_RESET => now()->addMinutes(self::RESET_MINUTES),
                default => now()->addDays(self::API_DAYS),
            },
        ]);

        return $plain;
    }

    /** Token yang masih berlaku untuk tipe tertentu, atau null. */
    public function find(?string $plain, string $type): ?CustomerAccountToken
    {
        if (! is_string($plain) || strlen($plain) !== 64) {
            return null;
        }

        $token = CustomerAccountToken::query()
            ->where('token_hash', hash('sha256', $plain))
            ->where('type', $type)
            ->with('account.customer')
            ->first();

        return $token && $token->isValid() ? $token : null;
    }

    /** Tandai token sekali pakai sebagai terpakai. False bila sudah dipakai proses lain. */
    public function consume(CustomerAccountToken $token): bool
    {
        return CustomerAccountToken::query()
            ->whereKey($token->getKey())
            ->whereNull('used_at')
            ->update(['used_at' => now(), 'updated_at' => now()]) === 1;
    }

    /** Cabut semua token API (dan token reset yang belum terpakai) milik akun. */
    public function revokeAll(CustomerAccount $account, ?int $exceptId = null): void
    {
        $account->tokens()
            ->whereIn('type', [CustomerAccountToken::TYPE_API, CustomerAccountToken::TYPE_RESET])
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->delete();
    }
}
