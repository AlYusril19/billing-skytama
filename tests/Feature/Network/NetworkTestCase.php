<?php

namespace Tests\Feature\Network;

use App\Models\CustomerService;
use App\Models\NetworkRouter;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Network\PppoeMappingService;
use App\Services\Network\RouterOs\RouterOsClient;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fakes\FakeRouterOs;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/** Dasar test Phase 11: router palsu + helper layanan terpetakan. */
abstract class NetworkTestCase extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    protected const ROUTER_PASSWORD = 'R0uter-Api-Pass!';

    protected User $user;

    protected FakeRouterOs $fake;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ConfigurationSeeder::class);
        $this->user = $this->makeUser();
        $this->actingAs($this->user);

        $this->fake = new FakeRouterOs;
        $this->app->instance(RouterOsClient::class, $this->fake);
    }

    protected function makeRouter(array $attributes = []): NetworkRouter
    {
        static $n = 0;
        $n++;

        return NetworkRouter::create($attributes + [
            'name' => 'POP-'.$n,
            'host' => '10.10.0.'.$n,
            'port' => 8729,
            'use_ssl' => true,
            'username' => 'billing-api',
            'password' => self::ROUTER_PASSWORD,
            'timeout' => 5,
            'isolation_profile' => 'expired',
            'is_active' => true,
        ]);
    }

    /** Layanan aktif + secret di router + (opsional) sesi aktif, sudah dipetakan. */
    protected function mappedService(NetworkRouter $router, string $username, bool $online = true, string $profile = '10M'): CustomerService
    {
        $service = $this->makeService($this->makeCustomer(), $this->user);
        $this->fake->addSecret($router, $username, $profile);

        if ($online) {
            $this->fake->connect($router, $username);
        }

        app(PppoeMappingService::class)->map($service, $router, $username);

        return $service->fresh();
    }

    /** Tagihan November (jatuh tempo 10/11, hari ini 25/11 → lewat 15 hari = kandidat suspend). */
    protected function generateOverdueBillings(): void
    {
        $this->travelTo('2026-11-25 10:00:00');
        app(BillingService::class)->generate($this->makePeriod($this->user), $this->user->id);
    }
}
