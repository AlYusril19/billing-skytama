<?php

namespace Tests\Feature\Network;

use App\Models\NetworkRouter;
use App\Models\User;
use App\Support\Permissions;

/** Dashboard jaringan live & tombol "Cek sekarang". */
class LiveNetworkDashboardTest extends NetworkTestCase
{
    public function test_dashboard_renders_router_cards_chart_and_live_regions(): void
    {
        $router = $this->makeRouter(['name' => 'POP-Kalikatir']);
        $this->mappedService($router, 'budi', true);
        $router->forceFill([
            'last_status' => NetworkRouter::STATUS_ONLINE,
            'last_checked_at' => now(),
            'health' => ['cpu_load' => 91, 'total_memory' => 1000, 'free_memory' => 250, 'uptime' => '3d4h'],
            'active_sessions' => 1,
        ])->saveQuietly();

        $this->get(route('network.dashboard'))->assertOk()
            ->assertSee('POP-Kalikatir')
            ->assertSee('91%')
            ->assertSee('75%')                       // memori terpakai
            ->assertSee('bg-danger', false)          // CPU ≥ 85%
            ->assertSee('3d4h')
            ->assertSee('Cek sekarang')
            ->assertSee('data-live-region="routers"', false)
            ->assertSee('data-live-region="pppoe-chart"', false);

        $this->withHeaders(['X-Live-Refresh' => '1'])->get(route('network.dashboard'))->assertOk()
            ->assertSee('POP-Kalikatir')->assertDontSee('layout-menu', false);
    }

    public function test_poll_now_reads_router_and_returns_json_without_writing(): void
    {
        $router = $this->makeRouter();
        $this->fake->addSecret($router, 'ani', '10M');
        $this->fake->calls = [];

        $this->postJson(route('network.routers.poll', $router))->assertOk()
            ->assertJsonPath('ok', true);
        $this->assertSame(NetworkRouter::STATUS_ONLINE, $router->fresh()->last_status);
        $this->assertSame([], $this->fake->writes(), 'cek sekarang hanya membaca');

        $this->fake->down[$router->id] = 'Router tidak merespons (timeout).';
        $this->postJson(route('network.routers.poll', $router))->assertStatus(502)->assertJsonPath('ok', false);
        $this->assertSame(NetworkRouter::STATUS_OFFLINE, $router->fresh()->last_status);
    }

    public function test_poll_requires_network_view(): void
    {
        $router = $this->makeRouter();
        $collector = User::factory()->withBillingRole(Permissions::COLLECTOR)->create();

        $this->actingAs($collector)->postJson(route('network.routers.poll', $router))->assertForbidden();
    }
}
