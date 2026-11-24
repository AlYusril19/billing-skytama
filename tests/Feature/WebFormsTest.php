<?php

namespace Tests\Feature;

use App\Models\Configuration;
use App\Models\Customer;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/**
 * Alur form web yang dipakai operator sehari-hari.
 */
class WebFormsTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ConfigurationSeeder::class);
        $this->actingAs($this->makeUser());
    }

    private function customerPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
            'address' => 'Jl. Mawar 1',
            'status' => 'prospect',
            'village' => 'Kalikatir',
            'latitude' => '-7.55',
            'longitude' => '112.47',
            'installation_date' => '2026-11-01',
        ], $overrides);
    }

    public function test_customer_can_be_created_from_web_form_with_every_status(): void
    {
        foreach (array_keys(Customer::STATUSES) as $i => $status) {
            $this->post(route('customers.store'), $this->customerPayload([
                'name' => "Customer {$status}",
                'status' => $status,
            ]))->assertSessionHasNoErrors();
        }

        $this->assertSame(3, Customer::count());
    }

    public function test_customer_can_be_edited_from_web_form(): void
    {
        $customer = $this->makeCustomer(['address' => 'Jl. Lama & Co']);

        $this->get(route('customers.edit', $customer))
            ->assertOk()
            ->assertSee('Jl. Lama &amp; Co', false)       // tidak di-escape ganda
            ->assertDontSee('&amp;amp;', false);

        $this->put(route('customers.update', $customer), $this->customerPayload(['status' => 'inactive']))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame('inactive', $customer->fresh()->status);
        $this->assertSame('Jl. Mawar 1', $customer->fresh()->address);
    }

    public function test_invalid_customer_status_shows_error_on_field(): void
    {
        $this->from(route('customers.create'))
            ->post(route('customers.store'), $this->customerPayload(['status' => 'pending']))
            ->assertSessionHasErrors('status');

        $this->get(route('customers.create'))
            ->assertSee('aria-invalid="true"', false);
    }

    public function test_customer_list_search_and_status_filter_work(): void
    {
        $this->makeCustomer(['name' => 'Andi Wijaya', 'status' => 'active']);
        $this->makeCustomer(['name' => 'Siti Aminah', 'status' => 'prospect']);

        $this->get(route('customers.index', ['search' => 'Andi']))
            ->assertSee('Andi Wijaya')
            ->assertDontSee('Siti Aminah');

        $this->get(route('customers.index', ['status' => 'prospect']))
            ->assertSee('Siti Aminah')
            ->assertDontSee('Andi Wijaya');
    }

    public function test_customer_list_has_working_actions_and_no_dead_links(): void
    {
        $customer = $this->makeCustomer();

        $this->get(route('customers.index'))
            ->assertSee(route('customers.show', $customer), false)
            ->assertSee(route('customers.services.index', $customer), false)
            ->assertSee(route('customers.edit', $customer), false)
            ->assertDontSee('href="#"', false);
    }

    public function test_configuration_can_be_saved_and_rejects_invalid_values(): void
    {
        $this->put(route('configurations.update'), ['configurations' => [
            'billing_mode' => 'per_service',
            'billing_day' => '10',
            'auto_generate_enabled' => '1',
            'auto_generate_day' => '2',
        ]])->assertSessionHasNoErrors();

        $this->assertSame('per_service', Configuration::where('key', 'billing_mode')->value('value'));
        $this->assertSame('1', Configuration::where('key', 'auto_generate_enabled')->value('value'));

        $this->from(route('configurations.index'))
            ->put(route('configurations.update'), ['configurations' => [
                'billing_mode' => 'ngawur',
                'billing_day' => '31',
            ]])
            ->assertSessionHasErrors(['configurations.billing_mode', 'configurations.billing_day']);

        $this->get(route('configurations.index'))
            ->assertOk()
            ->assertSee('Per layanan');
    }
}
