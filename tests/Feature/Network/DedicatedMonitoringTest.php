<?php

namespace Tests\Feature\Network;

use App\Models\CustomerService;
use App\Models\NetworkMonitorEvent;
use App\Models\ServiceCatalog;
use App\Models\ServicePackage;
use App\Services\Network\DedicatedMonitoringService;
use App\Services\Network\IpProbe;
use App\Services\Network\PppoeMappingService;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;

/**
 * Monitoring IP layanan dedicated / mitra (tanpa PPPoE): ping dari server, status + latensi,
 * riwayat down setelah masa tenggang, dan priority "high" di API monitoring untuk tiket teknisi.
 */
class DedicatedMonitoringTest extends NetworkTestCase
{
    /** @var array<string, array{ok: bool, latency_ms: float|null, loss_percent: int, error: string|null}> hasil per IP */
    private array $replies = [];

    protected function setUp(): void
    {
        parent::setUp();

        $test = $this;
        $this->app->instance(IpProbe::class, new class($test) extends IpProbe
        {
            public function __construct(private $test) {}

            public function probeMany(array $targets): array
            {
                return array_map(fn ($t) => $this->test->reply($t['ip']), $targets);
            }
        });
    }

    public function reply(string $ip): array
    {
        return $this->replies[$ip] ?? ['ok' => false, 'latency_ms' => null, 'loss_percent' => 100, 'error' => 'timeout'];
    }

    private function online(string $ip, float $ms = 4.5): void
    {
        $this->replies[$ip] = ['ok' => true, 'latency_ms' => $ms, 'loss_percent' => 0, 'error' => null];
    }

    private function offline(string $ip): void
    {
        unset($this->replies[$ip]);
    }

    private function api(): static
    {
        config(['services.billing_api.key' => 'test-key', 'services.billing_api.permissions' => '']);

        return $this->withHeaders(['X-API-Key' => 'test-key']);
    }

    private function dedicatedService(string $type = ServiceCatalog::TYPE_DEDICATED): CustomerService
    {
        $catalog = ServiceCatalog::create(['code' => 'D'.uniqid(), 'name' => 'Dedicated', 'service_type' => $type]);
        $package = ServicePackage::create(['service_catalog_id' => $catalog->id, 'package_code' => 'P'.uniqid(),
            'name' => 'Dedicated 200 Mbps', 'monthly_price' => 0, 'is_active' => true]);
        $service = $this->makeService($this->makeCustomer(['village' => 'Sukamaju']), $this->user);
        $service->updateQuietly(['service_package_id' => $package->id, 'base_price' => 5000000, 'price_components' => [], 'monthly_price' => 5000000]);

        return $service->fresh();
    }

    public function test_configure_and_check_ip_shows_high_priority_in_monitoring(): void
    {
        $this->travelTo('2026-11-25 10:00:00');
        $service = $this->dedicatedService();
        $this->online('103.10.20.30');

        $this->put(route('network.dedicated.update', $service), ['ip_address' => '103.10.20.30', 'monitor_method' => 'icmp'])
            ->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, 'merespons'));
        $connection = $service->fresh()->connection;
        $this->assertTrue($connection->ip_online);
        $this->assertSame(4.5, $connection->ip_latency_ms);
        $this->assertSame('online', $connection->ipMonitorState());

        // Layanan PPPoE biasa = prioritas normal.
        $router = $this->makeRouter();
        $this->mappedService($router, 'budi');

        $this->api()->getJson(route('api.v1.network.monitoring.clients', ['state' => 'monitored', 'priority' => 'high']))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'dedicated')
            ->assertJsonPath('data.0.priority', 'high')
            ->assertJsonPath('data.0.ip_address', '103.10.20.30')
            ->assertJsonPath('data.0.latency_ms', 4.5)
            ->assertJsonPath('data.0.state', 'online');
        $this->api()->getJson(route('api.v1.network.monitoring.clients', ['state' => 'monitored', 'type' => 'pppoe']))->assertOk()
            ->assertJsonPath('data.0.priority', 'normal');
        $this->api()->getJson(route('api.v1.network.monitoring.summary'))->assertOk()
            ->assertJsonPath('data.dedicated.monitored', 1)->assertJsonPath('data.dedicated.online', 1);

        $this->get(route('network.monitoring.index', ['state' => 'monitored', 'type' => 'dedicated']))->assertOk()
            ->assertSee('103.10.20.30')->assertSee('Prioritas tinggi');
        $this->get(route('network.dedicated.edit', $service))->assertOk()->assertSee('Monitoring IP');
        $this->get(route('network.mappings.index'))->assertOk()->assertSee('Atur IP');

        // Filter daftar Pemetaan PPPoE ikut dibawa: simpan tetap di halaman ini, Kembali ke daftar yang sama.
        $filters = ['state' => 'monitored', 'page' => '3'];
        $this->put(route('network.dedicated.update', $service), ['ip_address' => '103.10.20.30', 'monitor_method' => 'icmp', 'back' => $filters])
            ->assertRedirect(route('network.dedicated.edit', ['service' => $service] + $filters));
        $this->get(route('network.dedicated.edit', ['service' => $service] + $filters))->assertOk()
            ->assertSee(e(route('network.mappings.index', $filters)), false)
            ->assertSee('name="back[page]" value="3"', false);
    }

    public function test_down_after_grace_opens_high_priority_event_and_recovery_closes_it(): void
    {
        config(['services.dedicated_monitor.down_grace_minutes' => 3]);
        $this->travelTo('2026-11-25 10:00:00');
        $service = $this->dedicatedService(ServiceCatalog::TYPE_MITRA);
        $monitor = app(DedicatedMonitoringService::class);
        $monitor->configure($service, ['ip_address' => '10.9.8.7', 'monitor_method' => 'tcp', 'monitor_port' => 8291]);

        $this->online('10.9.8.7');
        $monitor->checkAll();

        $this->offline('10.9.8.7');
        $this->travelTo('2026-11-25 10:01:00');
        $monitor->checkAll();
        $this->assertSame('reconnecting', $service->fresh()->connection->ipMonitorState());
        $this->assertSame(0, NetworkMonitorEvent::count());

        $this->travelTo('2026-11-25 10:04:00');
        $result = $monitor->checkAll();
        $this->assertSame(['checked' => 1, 'online' => 0, 'offline' => 1, 'excluded' => 0], $result);
        $event = NetworkMonitorEvent::sole();
        $this->assertSame('client', $event->kind);
        $this->assertSame('high', $event->details['priority']);
        $this->assertSame('10.9.8.7', $event->details['ip_address']);
        $this->assertSame('2026-11-25 10:01:00', $event->started_at->toDateTimeString());
        $this->assertSame('down', $service->fresh()->connection->ipMonitorState());

        $this->api()->getJson(route('api.v1.network.monitoring.events', ['open' => 1, 'priority' => 'high']))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.priority', 'high')
            ->assertJsonPath('data.0.type', 'dedicated')
            ->assertJsonPath('data.0.service_id', $service->id);
        $this->api()->getJson(route('api.v1.network.monitoring.clients'))->assertOk()
            ->assertJsonPath('data.0.state', 'down')->assertJsonPath('data.0.down_minutes', 3);

        // Tidak masuk deteksi gangguan area (hanya client PPPoE).
        $this->assertSame(0, NetworkMonitorEvent::where('kind', 'area')->count());

        $this->online('10.9.8.7');
        $this->travelTo('2026-11-25 10:06:00');
        $monitor->checkAll();
        $event->refresh();
        $this->assertFalse($event->isOpen());
        $this->assertSame('up', $event->end_reason);
        $this->assertSame(300, $event->duration_seconds);
    }

    public function test_suspended_dedicated_is_not_monitored_and_command_runs(): void
    {
        $this->travelTo('2026-11-25 10:00:00');
        $service = $this->dedicatedService();
        app(DedicatedMonitoringService::class)->configure($service, ['ip_address' => '10.1.1.1']);
        $service->update(['status' => CustomerService::STATUS_SUSPENDED]);

        $this->artisan('network:ping-dedicated')->expectsOutputToContain('Dicek 0 IP')->assertSuccessful();
        $this->assertSame('not_monitored', $service->fresh()->connection->ipMonitorState());
        $this->assertSame(0, NetworkMonitorEvent::count());
    }

    public function test_rules_dedicated_has_no_pppoe_and_regular_has_no_ip_monitor(): void
    {
        $dedicated = $this->dedicatedService();
        $router = $this->makeRouter();
        $this->fake->addSecret($router, 'ded1', '10M');

        try {
            app(PppoeMappingService::class)->map($dedicated, $router, 'ded1');
            $this->fail('Dedicated tidak boleh dipetakan ke PPPoE');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('tidak memakai PPPoE', $e->errors()['pppoe_username'][0]);
        }

        $regular = $this->makeService($this->makeCustomer(), $this->user);
        $this->expectException(ValidationException::class);
        app(DedicatedMonitoringService::class)->configure($regular, ['ip_address' => '10.1.1.2']);
    }

    public function test_api_configures_ip_monitoring(): void
    {
        $service = $this->dedicatedService();
        $this->online('192.0.2.10');
        config(['services.billing_api.key' => 'k', 'services.billing_api.permissions' => 'network.mapping']);

        $this->withHeaders(['X-API-Key' => 'k'])->putJson("/api/v1/services/{$service->id}/ip-monitoring", [
            'ip_address' => '192.0.2.10', 'monitor_method' => 'tcp',
        ])->assertUnprocessable()->assertJsonValidationErrors('monitor_port');

        $this->withHeaders(['X-API-Key' => 'k'])->putJson("/api/v1/services/{$service->id}/ip-monitoring", [
            'ip_address' => '192.0.2.10', 'monitor_method' => 'tcp', 'monitor_port' => 443,
        ])->assertOk()
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.state', 'online')
            ->assertJsonPath('data.check.ok', true);
    }

    public function test_ping_output_parsing_and_real_probe_via_process(): void
    {
        $probe = new IpProbe;
        $linux = "64 bytes from 1.1.1.1: icmp_seq=1 ttl=57 time=12.4 ms\n64 bytes from 1.1.1.1: icmp_seq=2 ttl=57 time=13.6 ms\n\n--- 1.1.1.1 ping statistics ---\n3 packets transmitted, 2 received, 33% packet loss";
        $this->assertSame(['ok' => true, 'latency_ms' => 13.0, 'loss_percent' => 33, 'error' => null], $probe->parsePing($linux, 3));

        $windows = "Reply from 8.8.8.8: bytes=32 time=20ms TTL=117\nReply from 8.8.8.8: bytes=32 time<1ms TTL=117\nReply from 10.0.0.1: Destination host unreachable.";
        $this->assertSame(['ok' => true, 'latency_ms' => 10.5, 'loss_percent' => 33, 'error' => null], $probe->parsePing($windows, 3));

        $indo = "Balasan dari 8.8.8.8: byte=32 waktu=7ms TTL=117";
        $this->assertTrue($probe->parsePing($indo, 1)['ok']);

        $dead = $probe->parsePing("Request timed out.\nRequest timed out.", 2);
        $this->assertFalse($dead['ok']);
        $this->assertSame(100, $dead['loss_percent']);

        // Pool proses ping (tanpa shell) — dipalsukan di test.
        Process::fake(['*' => Process::result("64 bytes from 192.0.2.1: icmp_seq=1 ttl=60 time=3.0 ms\n")]);
        $result = (new IpProbe)->probeMany([7 => ['ip' => '192.0.2.1', 'method' => 'icmp'], 8 => ['ip' => 'bukan-ip;rm -rf', 'method' => 'icmp']]);
        $this->assertTrue($result[7]['ok']);
        $this->assertFalse($result[8]['ok']);
        Process::assertRan(fn ($process) => in_array('192.0.2.1', (array) $process->command, true));
    }
}
