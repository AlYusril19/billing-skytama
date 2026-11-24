<?php

namespace Tests\Feature;

use App\Models\Billing;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Services\Billing\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

class CustomerArchiveTest extends TestCase
{
    use CreatesBillingData;
    use RefreshDatabase;

    public function test_archiving_customer_terminates_services_and_keeps_billings(): void
    {
        $user = $this->makeUser();
        $customer = $this->makeCustomer();
        $active = $this->makeService($customer, $user, 'active');
        $suspended = $this->makeService($customer, $user, 'suspended');

        $period = $this->makePeriod($user);
        $this->actingAs($user);
        app(BillingService::class)->generate($period);

        $this->delete(route('customers.destroy', $customer))
            ->assertRedirect(route('customers.index'));

        $this->assertSoftDeleted($customer);
        $this->assertSame(CustomerService::STATUS_TERMINATED, $active->fresh()->status);
        $this->assertSame(CustomerService::STATUS_TERMINATED, $suspended->fresh()->status);

        // Billing tetap ada (tidak ikut dihapus) dan tetap terbaca dari laporan.
        $this->assertSame(1, Billing::count());
        $this->assertNotNull(Billing::first()->customer);
    }

    public function test_archived_customer_is_hidden_from_index_and_listed_in_archive(): void
    {
        $user = $this->makeUser();
        $kept = $this->makeCustomer(['name' => 'Customer Aktif']);
        $archived = $this->makeCustomer(['name' => 'Customer Arsip']);
        $archived->delete();

        $this->actingAs($user)
            ->get(route('customers.index'))
            ->assertOk()
            ->assertSee($kept->name)
            ->assertDontSee($archived->name);

        $this->actingAs($user)
            ->get(route('customers.archived'))
            ->assertOk()
            ->assertSee($archived->name)
            ->assertDontSee($kept->name);
    }

    public function test_archived_customer_history_and_outstanding_remain_accessible(): void
    {
        $user = $this->makeUser();
        $customer = $this->makeCustomer();
        $customer->delete();

        $this->actingAs($user)
            ->get(route('customers.billing-history', $customer))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('customers.outstanding', $customer))
            ->assertOk();
    }

    public function test_restore_brings_customer_back_but_services_stay_terminated(): void
    {
        $user = $this->makeUser();
        $customer = $this->makeCustomer();
        $service = $this->makeService($customer, $user);

        $this->actingAs($user)->delete(route('customers.destroy', $customer));

        $this->actingAs($user)
            ->patch(route('customers.restore', $customer))
            ->assertRedirect(route('customers.archived'));

        $this->assertNotSoftDeleted($customer);
        $this->assertSame(CustomerService::STATUS_TERMINATED, $service->fresh()->status);
    }

    public function test_billing_generation_skips_services_of_archived_customers(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user);

        $active = $this->makeCustomer();
        $this->makeService($active, $user);

        // Data lama: customer diarsipkan sebelum fitur arsip ada,
        // layanannya masih berstatus active.
        $legacy = $this->makeCustomer();
        $this->makeService($legacy, $user);
        $legacy->delete();

        $count = app(BillingService::class)->generate($this->makePeriod($user));

        $this->assertSame(1, $count);
        $this->assertSame([$active->id], Billing::pluck('customer_id')->all());
    }
}
