<?php

namespace Tests\Feature;

use App\Models\Billing;
use App\Services\Billing\BillingService;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/**
 * Setiap halaman web harus bisa dibuka tanpa error (smoke test).
 */
class PageSmokeTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    public static function pages(): array
    {
        return [
            'profile' => ['/profile'],
            'configurations' => ['/configurations'],
            'service catalogs' => ['/service-catalogs'],
            'service catalog create' => ['/service-catalogs/create'],
            'service catalog edit' => ['/service-catalogs/{catalog}/edit'],
            'service packages' => ['/service-packages'],
            'service package create' => ['/service-packages/create'],
            'service package edit' => ['/service-packages/{package}/edit'],
            'customers' => ['/customers'],
            'customers search' => ['/customers?search=Customer&status=active'],
            'customers archived' => ['/customers/archived'],
            'customer create' => ['/customers/create'],
            'customer show' => ['/customers/{customer}'],
            'customer edit' => ['/customers/{customer}/edit'],
            'customer services' => ['/customers/{customer}/services'],
            'customer service create' => ['/customers/{newcustomer}/services/create'],
            'customer change package' => ['/customers/{customer}/services/{service}/change-package'],
            'customer service edit' => ['/customers/{customer}/services/{service}/edit'],
            'customer billing history' => ['/customers/{customer}/billing-history'],
            'customer outstanding' => ['/customers/{customer}/outstanding'],
            'billing periods' => ['/billing-periods'],
            'billing period create' => ['/billing-periods/create'],
            'billings' => ['/billings'],
            'billing dashboard' => ['/billings/dashboard'],
            'billing receivables' => ['/billings/receivables'],
            'billing report' => ['/billings/report'],
            'billing receivable aging' => ['/billings/receivable-aging'],
            'billing suspension review' => ['/billings/suspension-review'],
            'billing show' => ['/billings/{billing}'],
            'billing invoice' => ['/billings/{billing}/invoice'],
            'payment create' => ['/billings/{billing}/payments/create'],
            'payment report' => ['/payments/report'],
            'payment report filtered' => ['/payments/report?start_date=2026-01-01&end_date=2026-12-31&payment_method=cash'],
            'services' => ['/services'],
            'services filtered' => ['/services?search=Customer&status=active'],
            'service create (pick customer)' => ['/services/create'],
            'billings overdue filter' => ['/billings?status=overdue'],
            'receivables overdue only' => ['/billings/receivables?overdue_only=1'],
            'aging bucket' => ['/billings/receivable-aging?bucket=over_60'],
            'report overdue filter' => ['/billings/report?status=overdue'],
            'customer history overdue' => ['/customers/{customer}/billing-history?status=overdue'],
            'archived customer history' => ['/customers/{archived}/billing-history'],
            'deposits' => ['/deposits'],
            'deposit create' => ['/deposits/create'],
            'deposit create for customer' => ['/deposits/create?customer_id={customer}'],
            'customer deposits' => ['/customers/{customer}/deposits'],
            'archived customer deposits' => ['/customers/{archived}/deposits'],
            'compensations' => ['/compensations'],
            'compensation create' => ['/compensations/create?customer_service_id={service}'],
            'collection targets' => ['/collection-targets'],
        ];
    }

    #[DataProvider('pages')]
    public function test_page_renders(string $uri): void
    {
        $this->seed(ConfigurationSeeder::class);

        $user = $this->makeUser();
        // Semua kolom opsional diisi supaya format tanggal dll. ikut teruji.
        $customer = $this->makeCustomer([
            'email' => 'smoke@example.test', 'company' => 'PT Uji', 'pic' => 'Andi', 'village' => 'Sukamaju',
            'latitude' => -7.25, 'longitude' => 112.75, 'installation_location' => 'Tiang 12',
            'installation_date' => '2026-11-01', 'notes' => 'Catatan uji',
        ]);
        $service = $this->makeService($customer, $user);
        $service->update([
            'activation_date' => '2026-10-01', 'billing_start_date' => '2026-10-01',
            'suspension_tolerance_until' => '2026-12-31',
        ]);
        $period = $this->makePeriod($user);

        $archived = $this->makeCustomer();
        $archived->delete();
        $newCustomer = $this->makeCustomer(); // belum punya layanan (1 customer = 1 layanan)

        $this->actingAs($user);
        app(BillingService::class)->generate($period);
        $billing = Billing::firstOrFail();

        $uri = strtr($uri, [
            '{newcustomer}' => $newCustomer->id,
            '{customer}' => $customer->id,
            '{archived}' => $archived->id,
            '{service}' => $service->id,
            '{billing}' => $billing->id,
            '{package}' => $service->service_package_id,
            '{catalog}' => $service->package->service_catalog_id,
        ]);

        $this->get($uri)->assertOk();
    }

    public function test_home_and_dashboard_redirect_to_billing_dashboard(): void
    {
        $this->actingAs($this->makeUser());

        $this->get('/')->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertRedirect(route('billings.dashboard'));
    }
}
