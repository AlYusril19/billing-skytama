<?php

namespace Tests\Feature\System;

use App\Models\ApiClient;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Integration\ApiClientService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ApiClientTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{client: ApiClient, key: string} */
    private function makeClient(array $attributes = []): array
    {
        return app(ApiClientService::class)->create($attributes + [
            'code' => 'web-teknisi',
            'name' => 'Web Teknisi',
        ]);
    }

    public function test_superadmin_creates_project_key_shown_once_and_stored_as_hash(): void
    {
        $admin = User::factory()->create();

        $response = $this->actingAs($admin)->post(route('system.api-clients.store'), [
            'code' => 'Web-Finance',
            'name' => 'Web Finance',
            'permissions' => ['payments.view', 'billings.view'],
            'allowed_ips' => "10.0.0.0/24\n103.10.20.30",
            'is_active' => '1',
        ]);

        $client = ApiClient::where('code', 'web-finance')->firstOrFail();
        $response->assertRedirect(route('system.api-clients.edit', $client))->assertSessionHas('api_client_key');
        $key = session('api_client_key');

        $this->assertStringStartsWith('skb_', $key);
        $this->assertSame(hash('sha256', $key), $client->key_hash);
        $this->assertDatabaseMissing('api_clients', ['key_hash' => $key]);
        $this->assertEqualsCanonicalizing(['payments.view', 'billings.view'], $client->permissionList());
        $this->assertSame(['10.0.0.0/24', '103.10.20.30'], $client->ipList());
        $this->assertStringNotContainsString($key, json_encode(AuditLog::where('module', 'api_clients')->get()->toArray()));

        // Ditampilkan sekali setelah redirect, halaman berikutnya tidak lagi.
        $this->actingAs($admin)->get(route('system.api-clients.edit', $client))->assertOk()->assertSee($key);
        $this->actingAs($admin)->get(route('system.api-clients.edit', $client))->assertOk()->assertDontSee($key);
        $this->actingAs($admin)->get(route('system.api-clients.index'))->assertOk()->assertSee('web-finance');
    }

    public function test_default_permissions_are_read_only(): void
    {
        $client = $this->makeClient()['client'];

        $this->assertNotEmpty($client->permissionList());
        foreach ($client->permissionList() as $permission) {
            $this->assertStringEndsWith('.view', $permission);
        }
        $this->assertNotContains('audit.view', $client->permissionList());
    }

    public function test_project_key_is_limited_to_its_permissions(): void
    {
        ['client' => $client, 'key' => $key] = $this->makeClient(['permissions' => ['customers.view']]);
        $headers = ['X-API-Key' => $key];

        $this->getJson('/api/v1/customers', $headers)->assertOk();
        $this->getJson('/api/v1/billings', $headers)->assertForbidden();
        $this->postJson('/api/v1/customers', ['name' => 'X'], $headers)->assertForbidden();
        $this->getJson('/api/v1/system/api-clients', $headers)->assertForbidden();

        $this->assertNotNull($client->fresh()->last_used_at);
        $this->assertSame('127.0.0.1', $client->fresh()->last_used_ip);
    }

    public function test_project_write_is_audited_under_project_name(): void
    {
        ['key' => $key] = $this->makeClient(['permissions' => ['customers.view', 'customers.create']]);

        $this->postJson('/api/v1/customers', [
            'name' => 'Customer Teknisi',
            'phone' => '081234567890',
            'address' => 'Jl. Integrasi 1',
            'status' => 'prospect',
            'nik' => '3500000000000009',
            'google_maps_url' => 'https://maps.google.com/?q=-7.55,112.47',
        ], ['X-API-Key' => $key])->assertCreated();

        $log = AuditLog::where('module', 'customers')->where('event', 'created')->latest('id')->firstOrFail();
        $this->assertSame(AuditLog::ACTOR_API_KEY, $log->actor_type);
        $this->assertSame('API Web Teknisi (web-teknisi)', $log->user_name);
        $this->assertSame('API Web Teknisi (web-teknisi)', $log->actorLabel());
    }

    public function test_inactive_or_unknown_or_rotated_keys_are_rejected(): void
    {
        ['client' => $client, 'key' => $key] = $this->makeClient();
        $service = app(ApiClientService::class);

        $service->setActive($client, false);
        $this->getJson('/api/v1/customers', ['X-API-Key' => $key])->assertUnauthorized();

        $service->setActive($client, true);
        $this->getJson('/api/v1/customers', ['X-API-Key' => $key])->assertOk();
        $this->getJson('/api/v1/customers', ['X-API-Key' => 'skb_tidak-ada'])->assertUnauthorized();

        $newKey = $service->regenerate($client);
        $this->getJson('/api/v1/customers', ['X-API-Key' => $key])->assertUnauthorized();
        $this->getJson('/api/v1/customers', ['X-API-Key' => $newKey])->assertOk();

        $service->delete($client);
        $this->getJson('/api/v1/customers', ['X-API-Key' => $newKey])->assertUnauthorized();
    }

    public function test_ip_whitelist_is_enforced(): void
    {
        ['key' => $key] = $this->makeClient(['allowed_ips' => ['10.1.2.0/24']]);

        $this->getJson('/api/v1/customers', ['X-API-Key' => $key])->assertForbidden();

        $this->withServerVariables(['REMOTE_ADDR' => '10.1.2.77'])
            ->getJson('/api/v1/customers', ['X-API-Key' => $key])->assertOk();
    }

    public function test_legacy_env_key_still_works_next_to_project_keys(): void
    {
        config(['services.billing_api.key' => 'env-lama', 'services.billing_api.permissions' => 'customers.view']);
        $this->makeClient(['permissions' => []]);

        $this->getJson('/api/v1/customers', ['X-API-Key' => 'env-lama'])->assertOk();
        $this->getJson('/api/v1/billings', ['X-API-Key' => 'env-lama'])->assertForbidden();
    }

    public function test_invalid_input_is_rejected(): void
    {
        $this->makeClient();

        $this->actingAs(User::factory()->create())->post(route('system.api-clients.store'), [
            'code' => 'web-teknisi', 'name' => 'Dobel', 'allowed_ips' => 'bukan-ip', 'permissions' => ['tidak.ada'],
        ])->assertSessionHasErrors(['code', 'allowed_ips.0', 'permissions.0']);
    }

    public function test_api_management_for_superadmin_bearer(): void
    {
        $admin = User::factory()->create();
        config(['services.gudang.url' => 'http://gudang.test']);
        Http::fake(['http://gudang.test/api/auth/me' => Http::response(['data' => ['id' => $admin->master_user_id, 'status' => 'aktif', 'role' => 'superadmin']])]);
        $bearer = ['Authorization' => 'Bearer t-1'];

        $created = $this->postJson('/api/v1/system/api-clients', ['code' => 'web-finance', 'name' => 'Web Finance', 'permissions' => ['payments.view']], $bearer)
            ->assertCreated()
            ->assertJsonPath('data.permissions', ['payments.view']);
        $id = $created->json('data.id');
        $this->assertStringStartsWith('skb_', $created->json('api_key'));
        $created->assertJsonMissingPath('data.key_hash');

        $this->putJson("/api/v1/system/api-clients/{$id}", ['is_active' => false], $bearer)->assertOk()->assertJsonPath('data.is_active', false);
        $this->postJson("/api/v1/system/api-clients/{$id}/regenerate", [], $bearer)->assertOk()->assertJsonStructure(['api_key']);
        $this->getJson('/api/v1/system/api-clients', $bearer)->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson("/api/v1/system/api-clients/{$id}", [], $bearer)->assertOk();
    }
}
