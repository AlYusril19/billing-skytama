<?php

namespace Tests\Fakes;

use App\Models\NetworkRouter;
use App\Services\Network\RouterOs\RouterOsClient;
use App\Services\Network\RouterOs\RouterOsConnectionException;
use App\Services\Network\RouterOs\RouterOsException;

/**
 * Router MikroTik palsu (in-memory) untuk test Phase 11.
 * State per router id: secrets, sesi aktif, profile.
 */
class FakeRouterOs implements RouterOsClient
{
    /** @var array<int, array{secrets: array<string, array<string, string>>, active: array<string, array<string, string>>, profiles: list<string>}> */
    public array $state = [];

    /** @var array<int, string> router id => pesan gagal koneksi */
    public array $down = [];

    /** @var list<array{router: int, command: string, attributes: array, queries: array}> */
    public array $calls = [];

    /** Perintah /set diterima tetapi tidak berefek (simulasi verifikasi gagal). */
    public bool $ignoreWrites = false;

    /** Klien PPPoE langsung tersambung lagi setelah sesinya diputus. */
    public bool $reconnectAfterKick = false;

    public int $disconnects = 0;

    /** Jumlah login API (koneksi baru) per router id, untuk menguji koneksi tetap. */
    public array $logins = [];

    /** Dipanggil di awal setiap perintah (mis. memajukan waktu untuk meniru router yang lambat). */
    public ?\Closure $beforeRun = null;

    /** @var array<int, true> router yang koneksinya sedang terbuka */
    private array $open = [];

    private bool $keepAlive = false;

    private int $sequence = 0;

    public function router(NetworkRouter $router, array $profiles = ['default', 'expired', '10M', '20M']): self
    {
        $this->state[$router->id] ??= ['secrets' => [], 'active' => [], 'profiles' => $profiles];

        return $this;
    }

    public function addSecret(NetworkRouter $router, string $name, string $profile = '10M', bool $disabled = false): string
    {
        $this->router($router);
        $id = '*'.dechex(++$this->sequence);
        $this->state[$router->id]['secrets'][$id] = [
            '.id' => $id, 'name' => $name, 'profile' => $profile,
            'disabled' => $disabled ? 'true' : 'false', 'service' => 'pppoe',
            'password' => 'rahasia-pelanggan',
        ];

        return $id;
    }

    public function connect(NetworkRouter $router, string $name, string $address = '10.0.0.2'): string
    {
        $this->router($router);
        $id = '*'.dechex(++$this->sequence + 1000);
        $this->state[$router->id]['active'][$id] = ['.id' => $id, 'name' => $name, 'address' => $address, 'uptime' => '1h2m'];

        return $id;
    }

    public function secret(NetworkRouter $router, string $name): ?array
    {
        foreach ($this->state[$router->id]['secrets'] ?? [] as $secret) {
            if ($secret['name'] === $name) {
                return $secret;
            }
        }

        return null;
    }

    public function sessions(NetworkRouter $router, string $name): array
    {
        return array_values(array_filter($this->state[$router->id]['active'] ?? [], fn ($s) => $s['name'] === $name));
    }

    /** @return list<string> perintah tulis yang dikirim ke router tertentu */
    public function writes(?NetworkRouter $router = null): array
    {
        return array_values(array_map(
            fn ($call) => $call['command'],
            array_filter($this->calls, fn ($call) => ($router === null || $call['router'] === $router->id)
                && ! str_ends_with($call['command'], '/print'))
        ));
    }

    public function run(NetworkRouter $router, string $command, array $attributes = [], array $queries = []): array
    {
        if ($this->beforeRun) {
            ($this->beforeRun)($router, $command);
        }

        if (isset($this->down[$router->id])) {
            unset($this->open[$router->id]);

            throw new RouterOsConnectionException($this->down[$router->id]);
        }

        if (! isset($this->open[$router->id])) {
            $this->open[$router->id] = true;
            $this->logins[$router->id] = ($this->logins[$router->id] ?? 0) + 1;
        }

        $this->calls[] = ['router' => $router->id, 'command' => $command, 'attributes' => $attributes, 'queries' => $queries];
        $this->router($router);
        $state = &$this->state[$router->id];

        $filter = fn (array $rows) => array_values(array_filter(
            $rows,
            fn ($row) => collect($queries)->every(fn ($value, $key) => ($row[$key] ?? null) === $value)
        ));

        switch ($command) {
            case '/system/identity/print':
                return [['name' => 'MT-'.$router->name]];
            case '/system/resource/print':
                return [['version' => '7.15.3 (stable)', 'cpu-load' => '7', 'uptime' => '3d4h', 'board-name' => 'CCR2004']];
            case '/ppp/profile/print':
                return array_map(fn ($name) => ['name' => $name], $state['profiles']);
            case '/ppp/secret/print':
                return $filter(array_values($state['secrets']));
            case '/ppp/active/print':
                return $filter(array_values($state['active']));
            case '/ppp/secret/set':
                $id = $attributes['.id'];
                if (! isset($state['secrets'][$id])) {
                    throw new RouterOsException('no such item');
                }
                if (! $this->ignoreWrites) {
                    foreach (['profile', 'disabled'] as $key) {
                        if (array_key_exists($key, $attributes)) {
                            $value = $attributes[$key];
                            $state['secrets'][$id][$key] = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
                        }
                    }
                }

                return [];
            case '/ppp/active/remove':
                $id = $attributes['.id'];
                if (! isset($state['active'][$id])) {
                    throw new RouterOsException('no such item');
                }
                $name = $state['active'][$id]['name'];
                if (! $this->ignoreWrites) {
                    unset($state['active'][$id]);
                    $secret = $this->secret($router, $name);
                    if ($this->reconnectAfterKick && $secret && $secret['disabled'] === 'false') {
                        $this->connect($router, $name, '10.99.0.2');
                    }
                }

                return [];
            default:
                throw new RouterOsException('unknown command '.$command);
        }
    }

    public function disconnect(): void
    {
        if ($this->keepAlive) {
            return;
        }

        $this->disconnects++;
        $this->open = [];
    }

    public function keepAlive(bool $keep = true): void
    {
        $this->keepAlive = $keep;
    }
}
