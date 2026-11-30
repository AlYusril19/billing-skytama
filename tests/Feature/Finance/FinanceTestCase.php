<?php

namespace Tests\Feature\Finance;

use App\Models\BillingPeriod;
use App\Models\Configuration;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\User;
use App\Services\BillingPeriod\BillingPeriodService;
use Carbon\Carbon;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/**
 * Dasar test fitur keuangan: target penagihan, deposit, kompensasi, prorata.
 * Tanggal tagihan global = 5, harga paket 150.000.
 */
abstract class FinanceTestCase extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ConfigurationSeeder::class);
        $this->user = $this->makeUser();
        $this->actingAs($this->user);
    }

    protected function enableProrate(bool $enabled = true): void
    {
        Configuration::where('key', 'prorate_enabled')->update(['value' => $enabled ? '1' : '0']);
    }

    protected function period(int $year, int $month): BillingPeriod
    {
        return app(BillingPeriodService::class)->findOrCreateFor(Carbon::create($year, $month, 1), $this->user->id);
    }

    /** Layanan aktif dengan tanggal aktivasi & mulai tagih tertentu. */
    protected function activeService(string $activation, ?string $billingStart = null, ?Customer $customer = null): CustomerService
    {
        $service = $this->makeService($customer ?? $this->makeCustomer(), $this->user);
        $service->updateQuietly([
            'activation_date' => $activation,
            'billing_start_date' => $billingStart ?? $activation,
        ]);

        return $service->fresh();
    }
}
