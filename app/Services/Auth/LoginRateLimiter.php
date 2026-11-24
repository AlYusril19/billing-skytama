<?php

namespace App\Services\Auth;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Pembatas percobaan login per kombinasi email + IP (web & API).
 *
 * Melengkapi throttle per IP di route: mencegah tebak password untuk satu
 * akun walaupun penyerang berganti-ganti IP dalam jaringan yang sama.
 */
class LoginRateLimiter
{
    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 60;

    public function tooManyAttempts(string $email, ?string $ip): bool
    {
        return RateLimiter::tooManyAttempts($this->key($email, $ip), self::MAX_ATTEMPTS);
    }

    public function availableIn(string $email, ?string $ip): int
    {
        return RateLimiter::availableIn($this->key($email, $ip));
    }

    public function hit(string $email, ?string $ip): void
    {
        RateLimiter::hit($this->key($email, $ip), self::DECAY_SECONDS);
    }

    public function clear(string $email, ?string $ip): void
    {
        RateLimiter::clear($this->key($email, $ip));
    }

    public function message(string $email, ?string $ip): string
    {
        return 'Terlalu banyak percobaan login. Coba lagi dalam '.$this->availableIn($email, $ip).' detik.';
    }

    private function key(string $email, ?string $ip): string
    {
        return 'login:'.sha1(Str::lower(trim($email)).'|'.$ip);
    }
}
