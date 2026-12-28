<?php

namespace Tests\Feature\Concerns;

use App\Models\BillingPeriod;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\ServiceCatalog;
use App\Models\ServicePackage;
use App\Models\User;

trait CreatesBillingData
{
    private int $sequence = 0;

    protected function makeUser(): User
    {
        return User::factory()->create();
    }

    protected function makeCustomer(array $attributes = []): Customer
    {
        $this->sequence++;

        return Customer::create(array_merge([
            'customer_code' => sprintf('CUS%06d', $this->sequence + 900000),
            'name' => 'Customer '.$this->sequence,
            'phone' => '0812000'.$this->sequence,
            'address' => 'Jl. Test '.$this->sequence,
            'nik' => sprintf('35%014d', $this->sequence),
            'google_maps_url' => 'https://maps.google.com/?q=-7.55,112.47',
            'npwp' => sprintf('01.234.567.8-%03d.000', $this->sequence),
            'status' => 'active',
        ], $attributes));
    }

    protected function makePackage(): ServicePackage
    {
        $this->sequence++;

        $catalog = ServiceCatalog::create([
            'code' => 'CAT'.$this->sequence,
            'name' => 'Internet',
        ]);

        return ServicePackage::create([
            'service_catalog_id' => $catalog->id,
            'package_code' => 'PKG'.$this->sequence,
            'name' => 'Paket 20 Mbps',
            'monthly_price' => 150000,
        ]);
    }

    protected function makeService(Customer $customer, User $user, string $status = 'active'): CustomerService
    {
        $this->sequence++;

        return CustomerService::create([
            'customer_id' => $customer->id,
            'service_package_id' => $this->makePackage()->id,
            'service_number' => sprintf('SVC%06d', $this->sequence + 900000),
            'monthly_price' => 150000,
            'status' => $status,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
    }

    /** Jadikan semua layanan pelanggan ini layanan mitra. */
    protected function makeMitra(Customer $customer): void
    {
        $customer->services->each(fn (CustomerService $s) => $s->package->catalog->update(['service_type' => ServiceCatalog::TYPE_MITRA]));
    }

    protected function makePeriod(User $user): BillingPeriod
    {
        return BillingPeriod::create([
            'code' => 'BP202611',
            'month' => 11,
            'year' => 2026,
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
            'billing_date' => '2026-11-10',
            'status' => 'draft',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
    }
}
