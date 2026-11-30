<?php

namespace App\Services\Network\RouterOs;

/**
 * Router tidak dapat dihubungi, timeout, koneksi putus, atau login ditolak.
 * Tindakan jaringan hanya di-retry untuk error jenis ini (kecuali login ditolak).
 */
class RouterOsConnectionException extends RouterOsException
{
    public function __construct(string $message, public readonly bool $retryable = true)
    {
        parent::__construct($message);
    }
}
