<?php

namespace App\Services\Network\RouterOs;

use App\Models\NetworkRouter;

/**
 * Akses ke RouterOS. Implementasi produksi: RouterOsApiClient (protokol API
 * port 8728 / API-SSL 8729, berlaku untuk RouterOS v6 dan v7).
 * Test memakai Tests\Fakes\FakeRouterOs.
 */
interface RouterOsClient
{
    /**
     * Jalankan satu perintah API, mis. run($router, '/ppp/secret/print', [], ['name' => 'budi']).
     *
     * @param  array<string, string|int|bool>  $attributes  =key=value
     * @param  array<string, string>  $queries  ?key=value (filter print)
     * @return list<array<string, string>>
     *
     * @throws RouterOsConnectionException router tidak dapat dihubungi / timeout / login gagal
     * @throws RouterOsException perintah ditolak router (!trap)
     */
    public function run(NetworkRouter $router, string $command, array $attributes = [], array $queries = []): array;

    /** Tutup semua koneksi yang masih terbuka (diabaikan selama keepAlive aktif). */
    public function disconnect(): void;

    /**
     * true = koneksi (dan login) dipertahankan antar perintah: disconnect() tidak menutup apa pun.
     * Dipakai network:monitor agar router tidak mencatat login API setiap 2 menit.
     * Koneksi yang rusak tetap ditutup otomatis dan login ulang di perintah berikutnya.
     */
    public function keepAlive(bool $keep = true): void;
}
