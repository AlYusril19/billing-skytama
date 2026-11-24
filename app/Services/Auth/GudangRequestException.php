<?php

namespace App\Services\Auth;

use RuntimeException;

/**
 * Gudang tidak dapat memproses permintaan (down / error 5xx).
 *
 * $newToken terisi bila token billing sudah dirotasi sebelum kegagalan
 * terjadi (mis. saat ganti password), agar sesi user tetap dapat dipakai.
 */
class GudangRequestException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $newToken = null
    ) {
        parent::__construct($message);
    }
}
