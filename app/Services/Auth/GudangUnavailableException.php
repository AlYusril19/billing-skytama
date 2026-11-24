<?php

namespace App\Services\Auth;

/**
 * Gudang tidak dapat dihubungi (timeout / koneksi gagal / error 5xx).
 *
 * Turunan GudangRequestException agar alur ganti password yang sudah
 * menangkap GudangRequestException otomatis ikut menanganinya.
 */
class GudangUnavailableException extends GudangRequestException
{
    public function __construct(string $message = 'Server Gudang tidak dapat dihubungi.')
    {
        parent::__construct($message);
    }
}
