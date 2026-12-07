<?php

namespace App\Services\Auth;

use RuntimeException;

/** Kredensial benar, tetapi akun berstatus nonaktif (dari Gudang): login ditolak. */
class AccountInactiveException extends RuntimeException
{
    public const MESSAGE = 'Akun Anda nonaktif, jadi tidak bisa login ke Billing. Hubungi admin.';

    public function __construct()
    {
        parent::__construct(self::MESSAGE);
    }
}
