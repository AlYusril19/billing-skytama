<?php

namespace Tests\Feature\Network;

use App\Models\AuditLog;
use App\Models\NetworkAction;
use App\Models\NetworkActionLog;
use App\Models\NetworkRouter;
use App\Models\NetworkSyncLog;
use App\Services\Network\NetworkActionService;
use App\Services\Network\NetworkMonitoringService;
use App\Services\Network\NetworkSyncService;
use App\Services\Network\PppoeMappingService;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Phase 11 — router, keamanan kredensial, pemetaan, sinkronisasi, monitoring, halaman & API.
 */
class NetworkRouterTest extends NetworkTestCase
{
    public function test_router_password_is_encrypted_and_never_exposed(): void
    {
        $this->post(route('network.routers.store'), [
            'name' => 'POP Utama', 'host' => '10.20.0.1', 'port' => 8729, 'use_ssl' => 1,
            'username' => 'billing-api', 'password' => self::ROUTER_PASSWORD, 'timeout' => 5,
            'isolation_profile' => 'expired', 'is_active' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $router = NetworkRouter::sole();
        $raw = DB::table('network_routers')->value('password');
        $this->assertNotSame(self::ROUTER_PASSWORD, $raw);
        $this->assertStringNotContainsString(self::ROUTER_PASSWORD, $raw);
        $this->assertSame(self::ROUTER_PASSWORD, $router->password);

        // Edit tanpa password → password lama tetap.
        $this->put(route('network.routers.update', $router), [
            'name' => 'POP Utama 2', 'host' => '10.20.0.1', 'port' => 8729, 'use_ssl' => 1,
            'username' => 'billing-api', 'password' => '', 'timeout' => 5, 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame(self::ROUTER_PASSWORD, $router->fresh()->password);

        $service = $this->mappedService($router->fresh(), 'budi');
        app(NetworkActionService::class)->request($service, 'suspend', ['auto_approve' => true]);

        $this->withApiKey()->getJson(route('api.v1.network.routers.show', $router))->assertOk()
            ->assertJsonMissingPath('data.password')
            ->assertDontSee(self::ROUTER_PASSWORD);
        $this->get(route('network.routers.show', $router))->assertOk()->assertDontSee(self::ROUTER_PASSWORD);
        $this->get(route('network.routers.edit', $router))->assertOk()->assertDontSee(self::ROUTER_PASSWORD);

        foreach ([AuditLog::all(), NetworkActionLog::all(), NetworkAction::all()] as $rows) {
            $this->assertStringNotContainsString(self::ROUTER_PASSWORD, $rows->toJson());
            $this->assertStringNotContainsString('rahasia-pelanggan', $rows->toJson(), 'password PPPoE pelanggan juga tidak disimpan');
        }
    }

    public function test_mapping_is_validated_against_the_router(): void
    {
        $router = $this->makeRouter();
        $this->fake->addSecret($router, 'ada', '20M');
        $mapping = app(PppoeMappingService::class);
        $first = $this->makeService($this->makeCustomer(), $this->user);
        $second = $this->makeService($this->makeCustomer(), $this->user);

        try {
            $mapping->map($first, $router, 'tidak-ada');
            $this->fail('Secret yang tidak ada harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('pppoe_username', $e->errors());
        }

        $connection = $mapping->map($first, $router, 'ada');
        $this->assertTrue($connection->isMapped());
        $this->assertSame('20M', $connection->original_profile);
        $this->assertNotNull($connection->secret_ref);

        $this->expectException(ValidationException::class);
        $mapping->map($second, $router, 'ada'); // sudah dipakai layanan lain
    }

    public function test_filter_daftar_pemetaan_tetap_setelah_memetakan(): void
    {
        $router = $this->makeRouter();
        $this->fake->addSecret($router, 'filter-user');
        $service = $this->makeService($this->makeCustomer(), $this->user);
        $filters = ['state' => 'unmapped', 'router_id' => (string) $router->id, 'search' => 'Budi', 'page' => '2'];

        // Tombol Petakan di daftar membawa filter & halaman, halaman Petakan menyimpannya.
        $listed = ['search' => $service->service_number, 'state' => 'unmapped'];
        $this->get(route('network.mappings.index', $listed))->assertOk()
            ->assertSee(e(route('network.mappings.edit', ['service' => $service] + $listed)), false);
        $this->get(route('network.mappings.edit', ['service' => $service] + $filters + ['evil' => 'x']))->assertOk()
            ->assertSee('name="back[state]" value="unmapped"', false)
            ->assertSee('name="back[page]" value="2"', false)
            ->assertDontSee('back[evil]', false)
            ->assertSee(e(route('network.mappings.index', $filters)), false);

        // Setelah simpan kembali ke daftar yang sama.
        $this->put(route('network.mappings.update', $service), [
            'network_router_id' => $router->id,
            'pppoe_username' => 'filter-user',
            'back' => $filters + ['evil' => 'x', 'search_arr' => ['a']],
        ])->assertRedirect(route('network.mappings.index', $filters))->assertSessionHas('success');

        // Tanpa filter: tetap seperti dulu (cari layanan yang baru dipetakan).
        $other = $this->makeService($this->makeCustomer(), $this->user);
        $this->fake->addSecret($router, 'filter-user-2');
        $this->put(route('network.mappings.update', $other), [
            'network_router_id' => $router->id,
            'pppoe_username' => 'filter-user-2',
        ])->assertRedirect(route('network.mappings.index', ['search' => $other->service_number]));
    }

    public function test_mapping_page_flow_and_unmap(): void
    {
        $router = $this->makeRouter();
        $this->fake->addSecret($router, 'web-user');
        $service = $this->makeService($this->makeCustomer(), $this->user);

        $this->get(route('network.mappings.edit', $service))->assertOk();
        $this->put(route('network.mappings.update', $service), [
            'network_router_id' => $router->id,
            'pppoe_username' => 'web-user',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertTrue($service->fresh()->isNetworkMapped());
        $this->get(route('network.mappings.index', ['state' => 'mapped']))->assertOk()->assertSee('web-user');

        $this->delete(route('network.mappings.destroy', $service))->assertSessionHas('success');
        $this->assertFalse($service->fresh()->isNetworkMapped());
        $this->assertTrue(AuditLog::where('event', 'network.unmapped')->exists());
    }

    public function test_sync_is_read_only_and_reports_differences(): void
    {
        $router = $this->makeRouter();
        $mapped = $this->mappedService($router, 'pelanggan-1');
        $gone = $this->mappedService($router, 'pelanggan-2', online: false);
        $this->fake->addSecret($router, 'belum-dipetakan', '20M');
        $this->fake->state[$router->id]['secrets'] = array_filter(
            $this->fake->state[$router->id]['secrets'],
            fn ($s) => $s['name'] !== 'pelanggan-2'
        );
        $this->fake->calls = [];

        $log = app(NetworkSyncService::class)->sync($router);

        $this->assertSame('succeeded', $log->status);
        $this->assertSame(2, $log->secrets_count);
        $this->assertSame(1, $log->matched_count);
        $this->assertSame(1, $log->unmatched_secrets_count);
        $this->assertSame(1, $log->missing_secrets_count);
        $this->assertSame('belum-dipetakan', $log->details['unmatched_secrets'][0]['name']);
        $this->assertSame([], $this->fake->writes(), 'sync tidak boleh menulis ke router');

        $this->assertTrue($mapped->connection->fresh()->ppp_online);
        $this->assertFalse($gone->connection->fresh()->secret_exists);
        $this->assertSame(['belum-dipetakan'], array_column(app(NetworkSyncService::class)->unmatchedSecrets($router), 'name'));
    }

    public function test_health_check_marks_router_offline_and_alerts_once(): void
    {
        config(['services.telegram.enabled' => true, 'services.telegram.bot_token' => 'x', 'services.telegram.admin_chat_ids' => '123']);
        $router = $this->makeRouter();
        $router->forceFill(['last_seen_at' => now()->subMinutes(30)])->saveQuietly();
        $this->fake->down[$router->id] = 'Router tidak merespons (timeout).';

        $monitoring = app(NetworkMonitoringService::class);
        $this->assertFalse($monitoring->poll($router)['ok']);
        $monitoring->poll($router->fresh());

        $router->refresh();
        $this->assertSame(NetworkRouter::STATUS_OFFLINE, $router->last_status);
        $this->assertNotNull($router->offline_alerted_at);
        $this->assertSame(2, NetworkSyncLog::where('type', 'health')->where('status', 'failed')->count());

        unset($this->fake->down[$router->id]);
        $result = $monitoring->poll($router);
        $this->assertTrue($result['ok']);
        $this->assertSame(NetworkRouter::STATUS_ONLINE, $router->fresh()->last_status);
        $this->assertNull($router->fresh()->offline_alerted_at);
        $this->assertSame('7.15.3 (stable)', $router->fresh()->routeros_version);
    }

    private function withApiKey(string $permissions = ''): static
    {
        config(['services.billing_api.key' => 'test-key', 'services.billing_api.permissions' => $permissions]);

        return $this->withHeaders(['X-API-Key' => 'test-key']);
    }

    public function test_router_with_mappings_cannot_be_deleted(): void
    {
        $router = $this->makeRouter();
        $this->mappedService($router, 'x');

        $this->delete(route('network.routers.destroy', $router))->assertSessionHas('error');
        $this->assertNotSoftDeleted($router);
    }

    public function test_network_pages_and_api_render(): void
    {
        $router = $this->makeRouter();
        $service = $this->mappedService($router, 'halaman');
        $action = app(NetworkActionService::class)->request($service, 'suspend', ['auto_approve' => true]);

        foreach ([
            route('network.dashboard'),
            route('network.routers.index'),
            route('network.routers.create'),
            route('network.routers.show', $router),
            route('network.routers.edit', $router),
            route('network.mappings.index'),
            route('network.mappings.edit', $service),
            route('network.actions.index'),
            route('network.actions.show', $action),
            route('network.restore-review'),
            route('billings.suspension-review'),
            route('customers.show', $service->customer_id),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        $this->post(route('network.routers.test', $router))->assertSessionHas('success');
        $this->post(route('network.routers.sync', $router))->assertSessionHas('success');

        $api = $this->withApiKey('network.view,network.actions.request,network.actions.approve');
        $api->getJson(route('api.v1.network.dashboard'))->assertOk()->assertJsonPath('data.stats.routers', 1);
        $api->getJson(route('api.v1.network.mappings.index'))->assertOk()->assertJsonPath('data.0.network_state', 'isolated');
        $api->getJson(route('api.v1.network.actions.show', $action))->assertOk()
            ->assertJsonPath('data.status', 'succeeded')
            ->assertJsonPath('data.service.service_number', $service->service_number);
        $api->getJson(route('api.v1.network.restore-candidates'))->assertOk()->assertJsonPath('data.0.service_id', $service->id);

        // API key tidak membawa user → tidak bisa auto-approve; disetujui lewat endpoint approve.
        $restoreId = $api->postJson(route('api.v1.network.actions.store'), [
            'customer_service_id' => $service->id, 'type' => 'restore', 'reason' => 'Uji API', 'auto_approve' => true,
        ])->assertCreated()->assertJsonPath('data.status', 'pending_approval')->json('data.id');
        $api->postJson(route('api.v1.network.actions.store'), [
            'customer_service_id' => $service->id, 'type' => 'restore', 'reason' => 'Uji API ganda',
        ])->assertOk()->assertJsonPath('data.id', $restoreId);
        $api->postJson(route('api.v1.network.actions.approve', $restoreId))->assertOk()->assertJsonPath('data.status', 'succeeded');
        $api->postJson(route('api.v1.network.actions.approve', $restoreId))->assertStatus(409);

        // API key default (hanya baca) tidak boleh mengubah router.
        $this->withoutMiddleware(ThrottleRequests::class)
            ->withApiKey()->postJson(route('api.v1.network.routers.sync', $router))->assertForbidden();
    }
}
