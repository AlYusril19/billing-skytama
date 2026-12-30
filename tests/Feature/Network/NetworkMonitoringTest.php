<?php

namespace Tests\Feature\Network;

use App\Models\Configuration;
use App\Models\CustomerService;
use App\Models\NetworkMonitorEvent;
use App\Models\NetworkRouter;
use App\Models\NotificationLog;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Network\ClientMonitoringService;
use App\Services\Network\NetworkMonitoringService;
use App\Services\Network\PppoeMappingService;
use Spatie\Permission\Models\Role;

/** Monitoring client PPPoE, gangguan router / area, notifikasi web + Telegram, dan API-nya. */
class NetworkMonitoringTest extends NetworkTestCase
{
    private function poll(NetworkRouter $router, bool $alert = true): array
    {
        return app(NetworkMonitoringService::class)->poll($router->fresh(), alert: $alert);
    }

    /** API Billing memakai X-API-Key (kosong = hak bawaan *.view). */
    private function api(string $permissions = ''): static
    {
        config(['services.billing_api.key' => 'test-key', 'services.billing_api.permissions' => $permissions]);

        return $this->withHeaders(['X-API-Key' => 'test-key']);
    }

    private function enableTelegram(string $admin = '111', string $network = ''): void
    {
        foreach (['notification_telegram_enabled' => '1', 'telegram_admin_chat_ids' => $admin, 'telegram_network_chat_ids' => $network] as $key => $value) {
            Configuration::where('key', $key)->update(['value' => $value]);
        }
    }

    private function clientIn(NetworkRouter $router, string $username, ?string $village, bool $online = true): CustomerService
    {
        $service = $this->makeService($this->makeCustomer(['village' => $village]), $this->user);
        $this->fake->addSecret($router, $username);
        if ($online) {
            $this->fake->connect($router, $username);
        }
        app(PppoeMappingService::class)->map($service, $router, $username);

        return $service->fresh();
    }

    private function disconnect(NetworkRouter $router, string $username): void
    {
        $this->fake->state[$router->id]['active'] = array_filter(
            $this->fake->state[$router->id]['active'],
            fn ($s) => $s['name'] !== $username
        );
    }

    private function state(CustomerService $service): string
    {
        return ServiceConnection::with(['customerService.customer' => fn ($q) => $q->withTrashed(), 'router'])
            ->where('customer_service_id', $service->id)->sole()->monitorState();
    }

    public function test_client_goes_down_after_grace_and_recovers_without_telegram_spam(): void
    {
        $this->enableTelegram();
        $router = $this->makeRouter();
        $service = $this->clientIn($router, 'dlm14-sinta', 'Dlimas');

        $this->poll($router);
        $this->assertSame('online', $this->state($service));
        $this->assertNotNull($service->connection->fresh()->ppp_last_seen_at);

        $this->disconnect($router, 'dlm14-sinta');
        $this->poll($router);
        $this->assertSame('reconnecting', $this->state($service), 'masih dalam masa tenggang');
        $this->assertSame(0, NetworkMonitorEvent::count());

        $this->travel(6)->minutes();
        $this->poll($router);
        $this->assertSame('down', $this->state($service));
        $event = NetworkMonitorEvent::where('kind', 'client')->sole();
        $this->assertTrue($event->isOpen());
        $this->assertSame('dlm14-sinta', $event->pppoe_username);
        $this->assertSame(1, ServiceConnection::query()->monitoredDown()->count());

        $this->api()->getJson(route('api.v1.network.monitoring.clients'))->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.pppoe_username', 'dlm14-sinta')
            ->assertJsonPath('data.0.state', 'down')
            ->assertJsonPath('data.0.village', 'Dlimas')
            ->assertJsonMissingPath('data.0.customer.phone');

        $this->travel(4)->minutes();
        $this->fake->connect($router, 'dlm14-sinta');
        $this->poll($router);
        $this->assertSame('online', $this->state($service));
        $event->refresh();
        $this->assertSame('up', $event->end_reason);
        $this->assertGreaterThanOrEqual(600, $event->duration_seconds);

        // Client yang down sendiri tidak dikirim per orang ke Telegram.
        $this->assertSame(0, NotificationLog::where('type', 'admin_network')->count());
    }

    public function test_suspended_isolated_archived_and_never_online_are_not_down(): void
    {
        $router = $this->makeRouter();
        $suspended = $this->clientIn($router, 'suspend-1', 'A');
        $isolated = $this->clientIn($router, 'isolir-1', 'A');
        $archived = $this->clientIn($router, 'arsip-1', 'A');
        $never = $this->clientIn($router, 'baru-1', 'A', online: false);
        $this->poll($router);

        $suspended->update(['status' => CustomerService::STATUS_SUSPENDED]);
        $this->fake->state[$router->id]['secrets'][$this->fake->secret($router, 'isolir-1')['.id']]['profile'] = 'expired';
        $archived->customer->delete();
        $this->fake->state[$router->id]['active'] = [];

        $this->poll($router);
        $this->travel(10)->minutes();
        app(\App\Services\Network\NetworkSyncService::class)->sync($router->fresh());
        $this->poll($router);

        $this->assertSame('not_monitored', $this->state($suspended));
        $this->assertSame('not_monitored', $this->state($isolated));
        $this->assertSame('not_monitored', $this->state($archived));
        $this->assertSame('never_online', $this->state($never));
        $this->assertSame(0, ServiceConnection::query()->monitoredDown()->count());
        $this->assertSame(0, NetworkMonitorEvent::where('kind', 'client')->count());
        $this->assertSame(0, app(ClientMonitoringService::class)->summary()['clients']['down']);
    }

    public function test_router_down_alerts_web_and_telegram_then_recovery(): void
    {
        $this->enableTelegram(admin: '111', network: '-100555');
        $router = $this->makeRouter(['name' => 'POP-Dlimas']);
        $service = $this->clientIn($router, 'ani', 'Dlimas');
        $this->poll($router);

        $router->forceFill(['last_seen_at' => now()->subMinutes(30)])->saveQuietly();
        $this->fake->down[$router->id] = 'timeout';
        $this->poll($router);
        $this->poll($router); // tidak dobel

        $this->assertSame('unknown', $this->state($service), 'client di router mati bukan down');
        $event = NetworkMonitorEvent::where('kind', 'router')->sole();
        $this->assertTrue($event->isOpen());

        $telegram = NotificationLog::where('type', 'admin_network')->get();
        $this->assertSame(['-100555'], $telegram->pluck('recipient')->all(), 'dikirim ke grup jaringan, bukan admin');
        $this->assertStringContainsString('POP-Dlimas', $telegram->first()->message);

        $web = UserNotification::where('user_id', $this->user->id)->where('type', 'network_router')->get();
        $this->assertCount(1, $web);
        $this->assertStringContainsString('POP-Dlimas tidak merespons', $web->first()->title);

        $this->api()->getJson(route('api.v1.network.monitoring.summary'))->assertOk()
            ->assertJsonPath('data.routers.offline', 1)
            ->assertJsonPath('data.outages.0.kind', 'router');

        unset($this->fake->down[$router->id]);
        $this->travel(5)->minutes();
        $this->poll($router);

        $this->assertSame('up', $event->fresh()->end_reason);
        $this->assertSame('online', $this->state($service));
        $this->assertSame(2, NotificationLog::where('type', 'admin_network')->count());
        $this->assertStringContainsString('kembali online', NotificationLog::where('type', 'admin_network')->latest('id')->first()->message);
        $this->assertSame(2, UserNotification::where('user_id', $this->user->id)->where('type', 'network_router')->count());
        $this->assertStringContainsString('kembali online', UserNotification::where('user_id', $this->user->id)->where('type', 'network_router')
            ->whereNull('archived_at')->sole()->title, 'Peringatan down pindah ke Riwayat setelah pulih.');
    }

    public function test_mass_outage_in_one_village_alerts_once_and_recovers(): void
    {
        $this->enableTelegram();
        $router = $this->makeRouter();
        foreach (range(1, 4) as $i) {
            $this->clientIn($router, "dlm-{$i}", 'Dlimas');
        }
        foreach (range(1, 8) as $i) {
            $this->clientIn($router, "klk-{$i}", $i === 1 ? '  kalikatir ' : 'Kalikatir');
        }
        $this->poll($router);

        foreach (range(1, 3) as $i) {
            $this->disconnect($router, "dlm-{$i}");
        }
        $this->poll($router);
        $this->travel(6)->minutes();
        $this->poll($router);
        $this->poll($router);

        // 3/4 Dlimas down → gangguan desa; 3/12 di router (25%) → bukan gangguan router.
        $area = NetworkMonitorEvent::where('kind', 'area')->sole();
        $this->assertSame('village', $area->group_type);
        $this->assertSame('Dlimas', $area->label);
        $this->assertSame(['down' => 3, 'total' => 4], $area->details);
        $this->assertSame(1, NotificationLog::where('type', 'admin_network')->where('message', 'like', '%Kemungkinan gangguan Desa Dlimas%')->count());

        $groups = $this->api()->getJson(route('api.v1.network.monitoring.groups', ['by' => 'village']))->assertOk()->json('data');
        $this->assertSame(['Dlimas', 'Kalikatir'], array_column($groups, 'label'), 'nama desa disamakan tanpa beda spasi/huruf');
        $this->assertSame(3, $groups[0]['clients']['down']);
        $this->assertSame(8, $groups[1]['clients']['total']);
        $this->assertNotNull($groups[0]['outage_since']);

        $this->get(route('network.monitoring.index', ['group' => 'village']))->assertOk()
            ->assertSee('Kemungkinan gangguan Desa')
            ->assertSee('dlm-1')
            ->assertDontSee('klk-2');

        foreach (range(1, 3) as $i) {
            $this->fake->connect($router, "dlm-{$i}");
        }
        $this->poll($router);

        $this->assertSame('cleared', $area->fresh()->end_reason);
        $this->assertSame(1, NotificationLog::where('type', 'admin_network')->where('message', 'like', '%Gangguan Desa Dlimas sudah pulih%')->count());

        $events = $this->api()->getJson(route('api.v1.network.monitoring.events', ['kind' => 'area']))->assertOk()->json('data');
        $this->assertSame('resolved', $events[0]['status']);
    }

    public function test_page_and_api_permissions(): void
    {
        $router = $this->makeRouter();
        $this->clientIn($router, 'ani', null);
        $this->poll($router);

        $this->get(route('network.monitoring.index'))->assertOk()->assertSee('Monitoring Jaringan')->assertSee('Tidak ada client down.');
        $this->get(route('network.monitoring.index', ['state' => 'online', 'village' => '-']))->assertOk()->assertSee('ani');

        Role::findOrCreate('monitor-only', 'web')->givePermissionTo('network.monitoring.view');
        $monitor = User::factory()->withBillingRole('monitor-only')->create();
        $this->actingAs($monitor)->get(route('network.monitoring.index'))->assertOk();
        $this->actingAs($monitor)->get(route('network.routers.index'))->assertForbidden();

        $nobody = User::factory()->withoutAccess()->create();
        $this->actingAs($nobody)->get(route('network.monitoring.index'))->assertForbidden();

        // Web monitoring Telegram: API key yang hanya diberi network.monitoring.view.
        $this->api('network.monitoring.view')->getJson(route('api.v1.network.monitoring.routers'))->assertOk()
            ->assertJsonPath('data.0.clients.online', 1)
            ->assertJsonMissingPath('data.0.password');
        $this->api('network.monitoring.view')->getJson(route('api.v1.network.monitoring.clients', ['state' => 'online']))
            ->assertOk()->assertJsonPath('data.0.pppoe_username', 'ani');
        $this->api('network.monitoring.view')->getJson(route('api.v1.network.routers.index'))->assertForbidden();
        $this->api('customers.view')->getJson(route('api.v1.network.monitoring.clients'))->assertForbidden();

        // X-API-Key bawaan (*.view) otomatis mendapat network.monitoring.view.
        $this->api()->getJson(route('api.v1.network.monitoring.summary'))->assertOk()->assertJsonPath('data.clients.online', 1);
    }

    public function test_telegram_network_falls_back_to_admin_chat(): void
    {
        $this->enableTelegram(admin: '111, 222', network: '');
        $router = $this->makeRouter();
        $router->forceFill(['last_seen_at' => now()->subMinutes(30)])->saveQuietly();
        $this->fake->down[$router->id] = 'timeout';
        $this->poll($router);

        $this->assertEqualsCanonicalizing(['111', '222'], NotificationLog::where('type', 'admin_network')->pluck('recipient')->all());
    }

    public function test_remapping_closes_open_down_event(): void
    {
        $router = $this->makeRouter();
        $service = $this->clientIn($router, 'ani', 'A');
        $this->poll($router);
        $this->disconnect($router, 'ani');
        $this->poll($router);
        $this->travel(6)->minutes();
        $this->poll($router);
        $this->assertTrue(NetworkMonitorEvent::where('kind', 'client')->sole()->isOpen());

        app(PppoeMappingService::class)->unmap($service);

        $this->assertSame('unmapped', NetworkMonitorEvent::where('kind', 'client')->sole()->end_reason);
        $this->assertNull($service->connection->fresh()->ppp_down_since);
    }
}
