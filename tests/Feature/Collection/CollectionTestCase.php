<?php

namespace Tests\Feature\Collection;

use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\Customer;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Collection\AssignmentService;
use App\Services\Collection\CollectorService;
use App\Support\Permissions;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/** Dasar test penagihan kolektif. */
abstract class CollectionTestCase extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    protected User $admin;

    protected BillingPeriod $nov;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ConfigurationSeeder::class);
        $this->admin = User::factory()->withBillingRole(Permissions::ADMIN)->create();
        $this->nov = $this->makePeriod($this->admin);
    }

    /** Customer + layanan aktif (150.000/bulan) di desa tertentu. */
    protected function customerIn(?string $village, array $attrs = []): Customer
    {
        $customer = $this->makeCustomer(['village' => $village] + $attrs);
        $this->makeService($customer, $this->admin);

        return $customer;
    }

    protected function generateBillings(BillingPeriod $period): void
    {
        $this->actingAs($this->admin);
        app(BillingService::class)->generate($period, $this->admin->id);
    }

    protected function decPeriod(): BillingPeriod
    {
        return BillingPeriod::create([
            'code' => 'BP202612', 'month' => 12, 'year' => 2026,
            'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'billing_date' => '2026-12-10',
            'status' => 'draft', 'created_by' => $this->admin->id, 'updated_by' => $this->admin->id,
        ]);
    }

    /** User Gudang (role Gudang "staff") yang ditunjuk sebagai petugas → otomatis role kolektif. */
    protected function collector(string $name = 'Petugas', ?int $teamId = null): User
    {
        $user = User::factory()->withoutAccess()->create(['name' => $name, 'role' => 'staff']);
        app(CollectorService::class)->appoint($user, $teamId, null, $this->admin);

        return $user->fresh();
    }

    protected function assignments(): AssignmentService
    {
        return app(AssignmentService::class);
    }

    protected function billingOf(Customer $customer, BillingPeriod $period): Billing
    {
        return Billing::where('customer_id', $customer->id)->where('billing_period_id', $period->id)->sole();
    }
}
