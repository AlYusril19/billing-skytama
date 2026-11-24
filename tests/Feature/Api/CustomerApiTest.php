<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

class CustomerApiTest extends TestCase
{
    use CreatesBillingData;
    use RefreshDatabase;

    private const KEY = 'test-api-key-0123456789';

    protected function setUp(): void
    {
        parent::setUp();

        // Integrasi yang menulis data harus diberi izin eksplisit (Phase 10).
        config(['services.billing_api.key' => self::KEY, 'services.billing_api.permissions' => 'customers.view,customers.create,customers.update,billing-periods.view,billing-periods.manage,billings.view,payments.create,notifications.view,notifications.remind,notifications.manage']);
    }

    private function api(): static
    {
        return $this->withHeaders(['X-API-Key' => self::KEY]);
    }

    public function test_request_without_or_with_wrong_key_is_rejected(): void
    {
        $this->getJson('/api/v1/customers')->assertUnauthorized();

        $this->withHeaders(['X-API-Key' => 'salah'])
            ->getJson('/api/v1/customers')
            ->assertUnauthorized();
    }

    public function test_api_is_closed_when_key_is_not_configured(): void
    {
        config(['services.billing_api.key' => null]);

        $this->withHeaders(['X-API-Key' => ''])
            ->getJson('/api/v1/customers')
            ->assertUnauthorized();
    }

    public function test_list_hides_nik_npwp_and_archived_customers_by_default(): void
    {
        $user = $this->makeUser();
        $customer = $this->makeCustomer(['latitude' => -7.25, 'longitude' => 112.75]);
        $this->makeService($customer, $user);
        $this->makeCustomer()->delete();

        $response = $this->api()->getJson('/api/v1/customers')->assertOk();

        $response->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.customer_code', $customer->customer_code)
            ->assertJsonPath('data.0.is_archived', false)
            ->assertJsonPath('data.0.services.0.package.name', 'Paket 20 Mbps')
            ->assertJsonStructure(['data', 'links', 'meta']);

        $this->assertArrayHasKey('latitude', $response->json('data.0'));
        $this->assertArrayNotHasKey('nik', $response->json('data.0'));
        $this->assertArrayNotHasKey('npwp', $response->json('data.0'));
    }

    public function test_include_archived_parameter_returns_archived_customers(): void
    {
        $this->makeCustomer();
        $archived = $this->makeCustomer();
        $archived->delete();

        $this->api()->getJson('/api/v1/customers?include_archived=1')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->api()->getJson("/api/v1/customers/{$archived->customer_code}")
            ->assertNotFound();

        $this->api()->getJson("/api/v1/customers/{$archived->customer_code}?include_archived=1")
            ->assertOk()
            ->assertJsonPath('data.is_archived', true);
    }

    public function test_show_accepts_id_or_customer_code_and_search_filters(): void
    {
        $customer = $this->makeCustomer(['name' => 'Budi Santoso']);
        $this->makeCustomer(['name' => 'Siti Aminah']);

        $this->api()->getJson("/api/v1/customers/{$customer->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Budi Santoso');

        $this->api()->getJson("/api/v1/customers/{$customer->customer_code}")
            ->assertOk()
            ->assertJsonPath('data.id', $customer->id);

        $this->api()->getJson('/api/v1/customers?search=Budi')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_store_creates_customer_with_generated_code(): void
    {
        $this->api()->postJson('/api/v1/customers', [
            'name' => 'Customer API',
            'phone' => '081234567890',
            'address' => 'Jl. Integrasi 1',
            'status' => 'prospect',
            'nik' => '3500000000000009',
        ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Customer API')
            ->assertJsonMissingPath('data.nik');

        $customer = Customer::where('name', 'Customer API')->firstOrFail();
        $this->assertStringStartsWith('CUS', $customer->customer_code);
        $this->assertSame('3500000000000009', $customer->nik);
    }

    public function test_store_validation_errors_are_returned_as_json(): void
    {
        $this->withHeaders(['X-API-Key' => self::KEY, 'Accept' => 'text/html'])
            ->post('/api/v1/customers', ['name' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'phone', 'address', 'status']);
    }

    public function test_update_changes_customer_but_not_archived_ones(): void
    {
        $customer = $this->makeCustomer();
        $payload = [
            'name' => 'Nama Baru',
            'phone' => '0899',
            'address' => 'Alamat Baru',
            'status' => 'inactive',
        ];

        $this->api()->putJson("/api/v1/customers/{$customer->customer_code}", $payload)
            ->assertOk()
            ->assertJsonPath('data.name', 'Nama Baru')
            ->assertJsonPath('data.status', 'inactive');

        $customer->delete();

        $this->api()->putJson("/api/v1/customers/{$customer->id}", $payload)
            ->assertNotFound();
    }
}
