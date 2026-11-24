<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

class CustomerServiceScopeTest extends TestCase
{
    use CreatesBillingData;
    use RefreshDatabase;

    public function test_service_index_only_lists_services_of_that_customer(): void
    {
        $user = $this->makeUser();
        $customerA = $this->makeCustomer();
        $customerB = $this->makeCustomer();
        $serviceA = $this->makeService($customerA, $user);
        $serviceB = $this->makeService($customerB, $user);

        $this->actingAs($user)
            ->get(route('customers.services.index', $customerA))
            ->assertOk()
            ->assertSee($serviceA->service_number)
            ->assertDontSee($serviceB->service_number);
    }

    public function test_service_of_another_customer_cannot_be_opened_through_wrong_customer(): void
    {
        $user = $this->makeUser();
        $customerA = $this->makeCustomer();
        $customerB = $this->makeCustomer();
        $serviceB = $this->makeService($customerB, $user);

        $this->actingAs($user)
            ->get(route('customers.services.edit', [$customerA, $serviceB]))
            ->assertNotFound();
    }
}
