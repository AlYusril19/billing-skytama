<?php

namespace Tests\Feature\Network;

use App\Models\NetworkRouter;
use App\Services\Network\NetworkMonitoringService;
use App\Services\Network\NetworkSyncService;
use App\Services\Network\PppoeService;

/**
 * Status Online/Offline di Pemetaan PPPoE harus mengikuti /ppp/active
 * (= interface <pppoe-NAMA> running) di router ROS6 maupun ROS7.
 */
class PppoeOnlineStatusTest extends NetworkTestCase
{
    public function test_mapping_an_active_session_is_online_immediately(): void
    {
        $router = $this->makeRouter();
        $service = $this->mappedService($router, 'dlm14-sinta', online: true);
        $connection = $service->connection;

        $this->assertTrue($connection->ppp_online);
        $this->assertSame('online', $connection->networkState());
        $this->assertSame('10.0.0.2', $connection->ppp_address);
        $this->assertSame('1h2m', $connection->ppp_uptime);
        $this->assertSame([], $this->fake->writes($router), 'pemetaan hanya membaca router');

        $offline = $this->mappedService($router, 'bgn35-nurul', online: false);
        $this->assertFalse($offline->connection->ppp_online);
        $this->assertSame('offline', $offline->connection->networkState());
    }

    public function test_mapping_still_succeeds_when_active_lookup_fails(): void
    {
        $router = $this->makeRouter();
        $service = $this->makeService($this->makeCustomer(), $this->user);
        $this->fake->addSecret($router, 'ani');

        // Router menolak /ppp/active/print: pemetaan tetap tersimpan, status menunggu health check.
        $fake = new class extends \Tests\Fakes\FakeRouterOs
        {
            public function run(NetworkRouter $router, string $command, array $attributes = [], array $queries = []): array
            {
                if ($command === '/ppp/active/print') {
                    throw new \App\Services\Network\RouterOs\RouterOsException('not permitted');
                }

                return parent::run($router, $command, $attributes, $queries);
            }
        };
        $fake->state = $this->fake->state;
        $this->app->instance(\App\Services\Network\RouterOs\RouterOsClient::class, $fake);

        $connection = app(\App\Services\Network\PppoeMappingService::class)->map($service, $router, 'ani');

        $this->assertTrue($connection->secret_exists);
        $this->assertFalse($connection->ppp_online);
    }

    public function test_health_check_matches_names_with_different_format(): void
    {
        $router = $this->makeRouter();
        $exact = $this->mappedService($router, 'trl05-mun', online: false);
        $upper = $this->mappedService($router, 'klk06-sulis', online: false);
        $iface = $this->mappedService($router, 'pgk12-agus', online: false);
        $spaced = $this->mappedService($router, 'sby01-dewi', online: false);
        $gone = $this->mappedService($router, 'mlg02-rudi', online: false);

        // Sesi aktif dengan nama yang formatnya berbeda dari pemetaan.
        $this->fake->connect($router, 'trl05-mun', '10.0.0.11');
        $this->fake->connect($router, 'KLK06-Sulis', '10.0.0.12');
        $this->fake->connect($router, '<pppoe-pgk12-agus>', '10.0.0.13');
        $this->fake->connect($router, ' sby01-dewi ', '10.0.0.14');

        $result = app(NetworkMonitoringService::class)->poll($router->fresh(), alert: false);
        $this->assertTrue($result['ok']);

        $this->assertSame('10.0.0.11', $exact->connection->fresh()->ppp_address);
        foreach ([$exact, $upper, $iface, $spaced] as $service) {
            $this->assertSame('online', $service->connection->fresh()->networkState(), $service->connection->pppoe_username);
        }
        $this->assertSame('offline', $gone->connection->fresh()->networkState());

        // Sesi putus → kembali offline pada pengecekan berikutnya.
        $this->fake->state[$router->id]['active'] = [];
        app(NetworkMonitoringService::class)->poll($router->fresh(), alert: false);
        $this->assertSame('offline', $upper->connection->fresh()->networkState());
        $this->assertNull($upper->connection->fresh()->ppp_address);
    }

    public function test_exact_name_wins_over_loose_match(): void
    {
        $sessions = [
            ['name' => 'Budi', 'address' => '10.0.0.1'],
            ['name' => 'budi', 'address' => '10.0.0.2'],
        ];

        $this->assertSame('10.0.0.2', PppoeService::matchSession($sessions, 'budi')['address']);
        $this->assertSame('10.0.0.1', PppoeService::matchSession($sessions, 'BUDI')['address']);
        $this->assertNull(PppoeService::matchSession($sessions, 'budi2'));
        $this->assertSame('budi', PppoeService::nameKey('<pppoe-Budi>'));
    }

    public function test_sync_refreshes_online_status_and_check_time(): void
    {
        $router = $this->makeRouter();
        $service = $this->mappedService($router, 'ani', online: false);
        $this->fake->connect($router, 'ani', '10.0.0.9');

        app(NetworkSyncService::class)->sync($router->fresh());

        $this->assertSame('online', $service->connection->fresh()->networkState());
        $this->assertNotNull($router->fresh()->last_checked_at);
    }

    public function test_mapping_page_warns_when_online_status_is_stale(): void
    {
        $router = $this->makeRouter();
        $this->mappedService($router, 'ani', online: true);

        $router->forceFill(['last_checked_at' => now()->subHours(3)])->saveQuietly();
        $this->get(route('network.mappings.index'))->assertOk()
            ->assertSee('Online')
            ->assertSee('Dicek '.now()->subHours(3)->format('d/m H:i'));

        $router->forceFill(['last_checked_at' => now()])->saveQuietly();
        $this->get(route('network.mappings.index'))->assertOk()->assertDontSee('Dicek ');
    }
}
