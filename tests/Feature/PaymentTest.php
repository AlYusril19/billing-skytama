<?php

namespace Tests\Feature;

use App\Models\Billing;
use App\Services\Billing\BillingService;
use App\Services\Payment\PaymentService;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    private Billing $billing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ConfigurationSeeder::class);

        $user = $this->makeUser();
        $this->makeService($this->makeCustomer(), $user);
        $this->actingAs($user);
        app(BillingService::class)->generate($this->makePeriod($user));

        $this->billing = Billing::sole(); // 150.000
    }

    private function pay(float $amount, array $extra = [])
    {
        return $this->post(route('billings.payments.store', $this->billing), array_merge([
            'amount' => $amount,
            'payment_date' => today()->toDateString(),
            'payment_method' => 'cash',
        ], $extra));
    }

    public function test_partial_then_full_payment_marks_billing_paid(): void
    {
        $this->pay(50000)->assertSessionHasNoErrors();
        $this->assertSame(Billing::STATUS_UNPAID, $this->billing->fresh()->status);
        $this->assertSame(100000.0, $this->billing->fresh()->outstandingAmount());

        $this->pay(100000)->assertSessionHasNoErrors();

        $billing = $this->billing->fresh();
        $this->assertSame(Billing::STATUS_PAID, $billing->status);
        $this->assertNotNull($billing->paid_at);
        $this->assertSame(auth()->id(), $billing->payments()->first()->created_by);
    }

    public function test_overpayment_is_rejected(): void
    {
        $this->pay(150001)->assertSessionHasErrors('amount');

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_future_payment_date_is_rejected(): void
    {
        $this->pay(1000, ['payment_date' => today()->addDay()->toDateString()])
            ->assertSessionHasErrors('payment_date');
    }

    public function test_cancelled_billing_cannot_be_paid(): void
    {
        $this->billing->update(['status' => Billing::STATUS_CANCELLED]);

        $this->pay(1000)->assertSessionHas('error');
        $this->get(route('billings.payments.create', $this->billing))
            ->assertRedirect(route('billings.show', $this->billing));

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_service_rechecks_remaining_amount_inside_lock(): void
    {
        $service = app(PaymentService::class);
        $service->record($this->billing, ['amount' => 150000, 'payment_date' => today()->toDateString()]);

        // Pemanggil lain masih memegang objek billing lama (belum lunas).
        $stale = Billing::findOrFail($this->billing->id);
        $stale->status = Billing::STATUS_UNPAID; // belum disimpan, seolah data lama

        $this->expectException(ValidationException::class);

        $service->record($stale, ['amount' => 1000, 'payment_date' => today()->toDateString()]);
    }

    public function test_customer_service_status_must_be_known_value(): void
    {
        $customer = $this->makeCustomer();

        $this->post(route('customers.services.store', $customer), [
            'service_package_id' => $this->makePackage()->id,
            'monthly_price' => 100000,
            'status' => 'ngawur',
        ])->assertSessionHasErrors('status');
    }
}
