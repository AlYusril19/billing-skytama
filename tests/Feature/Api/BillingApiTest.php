<?php

namespace Tests\Feature\Api;

use App\Models\Billing;
use App\Models\BillingPeriod;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

class BillingApiTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    private array $headers = ['X-API-Key' => 'test-key'];

    protected function setUp(): void
    {
        parent::setUp();

        // Integrasi yang menulis data harus diberi izin eksplisit (Phase 10).
        config(['services.billing_api.key' => 'test-key', 'services.billing_api.permissions' => 'customers.view,customers.create,customers.update,billing-periods.view,billing-periods.manage,billings.view,payments.create,notifications.view,notifications.remind,notifications.manage']);
        $this->seed(ConfigurationSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function generatedPeriod(): BillingPeriod
    {
        $user = $this->makeUser();
        $this->makeService($this->makeCustomer(['name' => 'Andi']), $user);
        $this->makeService($this->makeCustomer(['name' => 'Budi']), $user);

        $period = $this->makePeriod($user);

        $this->postJson("/api/v1/billing-periods/{$period->id}/generate", [], $this->headers)
            ->assertOk()
            ->assertJsonPath('data.created', 2)
            ->assertJsonPath('data.billing_period.status', 'generated')
            ->assertJsonPath('data.billing_period.billings_count', 2);

        return $period;
    }

    public function test_billing_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/billings')->assertUnauthorized();
        $this->getJson('/api/v1/billing-periods')->assertUnauthorized();
    }

    public function test_period_can_be_created_listed_and_regenerated(): void
    {
        $this->postJson('/api/v1/billing-periods', [
            'month' => 12, 'year' => 2026, 'billing_date' => '2026-12-05',
        ], $this->headers)
            ->assertCreated()
            ->assertJsonPath('data.code', 'BP202612')
            ->assertJsonPath('data.status', 'draft');

        $this->postJson('/api/v1/billing-periods', [
            'month' => 12, 'year' => 2026, 'billing_date' => '2026-12-05',
        ], $this->headers)->assertUnprocessable()->assertJsonValidationErrors('month');

        $period = $this->generatedPeriod();

        $this->postJson("/api/v1/billing-periods/{$period->id}/generate", [], $this->headers)
            ->assertOk()
            ->assertJsonPath('data.created', 0);

        $this->getJson('/api/v1/billing-periods', $this->headers)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure(['data', 'links', 'meta']);
    }

    public function test_closed_period_generate_returns_409(): void
    {
        $period = $this->makePeriod($this->makeUser());
        $period->update(['status' => 'closed']);

        $this->postJson("/api/v1/billing-periods/{$period->id}/generate", [], $this->headers)
            ->assertStatus(409);
    }

    public function test_billings_list_filters_and_overdue_flag(): void
    {
        $this->generatedPeriod(); // due 2026-11-10

        Carbon::setTestNow('2026-11-15');

        $this->getJson('/api/v1/billings?status=overdue', $this->headers)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.is_overdue', true)
            ->assertJsonPath('data.0.days_past_due', 5)
            ->assertJsonPath('data.0.outstanding_amount', '150000.00');

        $this->getJson('/api/v1/billings?search=Andi', $this->headers)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.customer.name', 'Andi');

        $this->getJson('/api/v1/billings?status=paid', $this->headers)
            ->assertJsonCount(0, 'data');

        $this->getJson('/api/v1/billings?status=ngawur', $this->headers)
            ->assertUnprocessable();
    }

    public function test_billing_can_be_shown_by_id_or_invoice_number(): void
    {
        $this->generatedPeriod();
        $billing = Billing::orderBy('id')->first();

        $this->getJson("/api/v1/billings/{$billing->invoice_number}", $this->headers)
            ->assertOk()
            ->assertJsonPath('data.id', $billing->id)
            ->assertJsonPath('data.billing_period.code', 'BP202611')
            ->assertJsonPath('data.payments', []);

        $this->getJson('/api/v1/billings/999999', $this->headers)->assertNotFound();
    }

    public function test_payment_flow_via_api(): void
    {
        $this->generatedPeriod();
        $billing = Billing::orderBy('id')->first();
        $url = "/api/v1/billings/{$billing->id}/payments";

        $this->postJson($url, [
            'amount' => 200000, 'payment_date' => today()->toDateString(),
        ], $this->headers)->assertUnprocessable()->assertJsonValidationErrors('amount');

        $this->postJson($url, [
            'amount' => 100000, 'payment_date' => today()->toDateString(), 'payment_method' => 'transfer', 'sender_bank' => 'BCA',
        ], $this->headers)
            ->assertCreated()
            ->assertJsonPath('data.payment.amount', '100000.00')
            ->assertJsonPath('data.billing.status', 'unpaid')
            ->assertJsonPath('data.billing.outstanding_amount', '50000.00');

        $this->postJson($url, [
            'amount' => 50000, 'payment_date' => today()->toDateString(),
        ], $this->headers)
            ->assertCreated()
            ->assertJsonPath('data.billing.status', 'paid')
            ->assertJsonPath('data.billing.outstanding_amount', '0.00');

        $this->getJson($url, $this->headers)
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->postJson($url, [
            'amount' => 1, 'payment_date' => today()->toDateString(),
        ], $this->headers)->assertUnprocessable();
    }
}
