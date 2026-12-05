<?php

namespace App\Services\Network;

use App\Models\NetworkRouter;
use App\Services\Network\RouterOs\RouterOsClient;

/**
 * Operasi PPPoE di router. Sengaja dibatasi pada:
 * - /ppp/secret  : baca, set profile, set disabled
 * - /ppp/active  : baca, putuskan sesi
 * - /ppp/profile : baca (cek profile isolir ada)
 * Tidak ada perintah yang menyentuh firewall, queue, address-list, atau konfigurasi lain.
 */
class PppoeService
{
    public function __construct(private RouterOsClient $client) {}

    public function client(): RouterOsClient
    {
        return $this->client;
    }

    /** @return array<string, string>|null */
    public function findSecret(NetworkRouter $router, string $username): ?array
    {
        return $this->client->run($router, '/ppp/secret/print', [], ['name' => $username])[0] ?? null;
    }

    /** @return list<array<string, string>> */
    public function secrets(NetworkRouter $router): array
    {
        return $this->client->run($router, '/ppp/secret/print', ['.proplist' => '.id,name,profile,disabled,service']);
    }

    /**
     * Sesi aktif, opsional hanya untuk satu username.
     *
     * @return list<array<string, string>>
     */
    public function activeSessions(NetworkRouter $router, ?string $username = null): array
    {
        return $this->client->run(
            $router,
            '/ppp/active/print',
            ['.proplist' => '.id,name,address,uptime,caller-id'],
            $username !== null ? ['name' => $username] : []
        );
    }

    /** @return list<string> */
    public function profileNames(NetworkRouter $router): array
    {
        return array_values(array_filter(array_column(
            $this->client->run($router, '/ppp/profile/print', ['.proplist' => 'name']),
            'name'
        )));
    }

    public function setProfile(NetworkRouter $router, string $secretId, string $profile): void
    {
        $this->client->run($router, '/ppp/secret/set', ['.id' => $secretId, 'profile' => $profile]);
    }

    public function setDisabled(NetworkRouter $router, string $secretId, bool $disabled): void
    {
        $this->client->run($router, '/ppp/secret/set', ['.id' => $secretId, 'disabled' => $disabled]);
    }

    public function removeActive(NetworkRouter $router, string $activeId): void
    {
        $this->client->run($router, '/ppp/active/remove', ['.id' => $activeId]);
    }

    /**
     * Kunci pencocokan nama PPPoE: tanpa spasi tepi, huruf kecil, dan tanpa
     * pembungkus nama interface "<pppoe-NAMA>" (ROS6 & ROS7 sama).
     */
    public static function nameKey(?string $name): string
    {
        $name = trim((string) $name);

        if (preg_match('/^<pppoe-(.*)>$/i', $name, $m)) {
            $name = trim($m[1]);
        }

        return mb_strtolower($name);
    }

    /**
     * Cari sesi aktif untuk sebuah username: cocok persis dulu, lalu cocok
     * longgar (huruf besar-kecil / spasi / "<pppoe-…>").
     *
     * @param  list<array<string, string>>  $sessions
     * @return array<string, string>|null
     */
    public static function matchSession(array $sessions, string $username): ?array
    {
        $loose = null;
        $key = self::nameKey($username);

        foreach ($sessions as $session) {
            $name = $session['name'] ?? null;
            if ($name === $username) {
                return $session;
            }
            if ($loose === null && $name !== null && self::nameKey($name) === $key) {
                $loose = $session;
            }
        }

        return $loose;
    }

    public static function isDisabled(array $secret): bool
    {
        return in_array(strtolower((string) ($secret['disabled'] ?? 'false')), ['true', 'yes'], true);
    }
}
