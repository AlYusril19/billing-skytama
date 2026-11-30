<?php

namespace Tests\Feature;

use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\CustomerService;
use App\Services\Billing\BillingService;
use App\Services\Configuration\ConfigurationService;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/**
 * Phase 7 — Billing Automation.
 */
class BillingAutomationTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ConfigurationSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function config(string $key, string $value): void
    {
        app(ConfigurationService::class)->set($key, $value);
    }

    private function generate(BillingPeriod $period): int
    {
        return app(BillingService::class)->generate($period);
    }

    public function test_global_mode_uses_period_billing_date_and_invoice_prefix(): void
    {
        $user = $this->makeUser();
        $this->makeService($this->makeCustomer(), $user);
        $this->config('invoice_prefix', 'SKY');

        $this->actingAs($user);
        $this->assertSame(1, $this->generate($period = $this->makePeriod($user)));

        $billing = Billing::sole();
        $this->assertSame('2026-11-10', $billing->due_date->toDateString());
        $this->assertSame('SKY261100001', $billing->invoice_number);
        $this->assertSame($user->id, $billing->created_by);
        $this->assertSame('generated', $period->fresh()->status);
    }

    public function test_per_service_mode_uses_service_billing_day_clamped_to_month_end(): void
    {
        $user = $this->makeUser();
        $this->config('billing_mode', 'per_service');

        $this->makeService($this->makeCustomer(), $user)->update(['billing_day' => 20]);
        $this->makeService($this->makeCustomer(), $user)->update(['billing_day' => 31]);
        $this->makeService($this->makeCustomer(), $user); // tanpa billing_day

        $this->generate($this->makePeriod($user));

        $this->assertEqualsCanonicalizing(
            ['2026-11-20', '2026-11-30', '2026-11-10'],
            Billing::pluck('due_date')->map->toDateString()->all()
        );
    }

    public function test_generate_is_idempotent_and_bills_newly_activated_services(): void
    {
        $user = $this->makeUser();
        $customer = $this->makeCustomer();
        $this->makeService($customer, $user);
        $period = $this->makePeriod($user);

        $this->assertSame(1, $this->generate($period));
        $this->assertSame(0, $this->generate($period));

        $this->makeService($this->makeCustomer(), $user);
        $this->assertSame(1, $this->generate($period));

        $this->assertSame(
            ['INV261100001', 'INV261100002'],
            Billing::orderBy('id')->pluck('invoice_number')->all()
        );
    }

    public function test_deleted_billing_is_not_recreated(): void
    {
        $user = $this->makeUser();
        $this->makeService($this->makeCustomer(), $user);
        $period = $this->makePeriod($user);

        $this->generate($period);
        Billing::sole()->delete();

        $this->assertSame(0, $this->generate($period));
    }

    public function test_services_not_yet_billable_are_skipped(): void
    {
        $user = $this->makeUser();
        $this->makeService($this->makeCustomer(), $user)->update(['billing_start_date' => '2026-12-01']);
        $this->makeService($this->makeCustomer(), $user, CustomerService::STATUS_SUSPENDED);
        $this->makeService($this->makeCustomer(), $user, CustomerService::STATUS_PENDING);

        $this->assertSame(0, $this->generate($this->makePeriod($user)));
    }

    public function test_closed_period_cannot_be_generated(): void
    {
        $user = $this->makeUser();
        $period = $this->makePeriod($user);
        $period->update(['status' => 'closed']);

        $this->expectException(\DomainException::class);

        $this->generate($period);
    }

    public function test_web_generate_reports_when_nothing_new(): void
    {
        $user = $this->makeUser();
        $period = $this->makePeriod($user);

        $this->actingAs($user)
            ->post(route('billing-periods.generate', $period))
            ->assertRedirect(route('billing-periods.index'))
            ->assertSessionHas('info');
    }

    // ------------------------------------------------------------ scheduler

    public function test_command_does_nothing_when_disabled(): void
    {
        $this->makeService($this->makeCustomer(), $this->makeUser());

        $this->artisan('billing:generate-monthly', ['--date' => '2026-11-15'])->assertSuccessful();

        $this->assertDatabaseCount('billing_periods', 0);
    }

    public function test_command_waits_for_generate_day(): void
    {
        $this->config('auto_generate_enabled', '1');
        $this->config('auto_generate_day', '10');
        $this->makeService($this->makeCustomer(), $this->makeUser());

        $this->artisan('billing:generate-monthly', ['--date' => '2026-11-09'])->assertSuccessful();
        $this->assertDatabaseCount('billings', 0);

        $this->artisan('billing:generate-monthly', ['--date' => '2026-11-10'])->assertSuccessful();
        $this->assertDatabaseCount('billings', 1);
    }

    public function test_command_creates_period_with_configured_billing_day(): void
    {
        $this->config('auto_generate_enabled', '1');
        $this->config('billing_day', '5');
        $this->makeService($this->makeCustomer(), $this->makeUser());

        $this->artisan('billing:generate-monthly', ['--date' => '2027-02-03'])->assertSuccessful();

        $period = BillingPeriod::sole();
        $this->assertSame('BP202702', $period->code);
        $this->assertSame('2027-02-05', $period->billing_date->toDateString());
        $this->assertSame('2027-02-28', $period->end_date->toDateString());
        $this->assertNull(Billing::sole()->created_by);

        // Run hari berikutnya tidak membuat duplikat.
        $this->artisan('billing:generate-monthly', ['--date' => '2027-02-04'])->assertSuccessful();
        $this->assertDatabaseCount('billings', 1);
        $this->assertDatabaseCount('billing_periods', 1);
    }

    public function test_command_is_scheduled_daily(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('billing:generate-monthly')
            ->assertSuccessful();
    }

    // ------------------------------------------------------------ overdue rule

    public function test_overdue_starts_the_day_after_due_date(): void
    {
        $user = $this->makeUser();
        $this->makeService($this->makeCustomer(), $user);
        $this->generate($this->makePeriod($user)); // due 2026-11-10
        $billing = Billing::sole();

        Carbon::setTestNow('2026-11-10 23:00');
        $this->assertFalse($billing->isOverdue());
        $this->assertSame(0, Billing::overdue()->count());

        Carbon::setTestNow('2026-11-11 00:05');
        $this->assertTrue($billing->isOverdue());
        $this->assertSame(1, $billing->daysPastDue());
        $this->assertSame(1, Billing::overdue()->count());

        $billing->update(['status' => Billing::STATUS_CANCELLED]);
        $this->assertFalse($billing->isOverdue());
        $this->assertSame(0.0, $billing->outstandingAmount());
    }

    public function test_billing_period_create_form_rejects_duplicate_month(): void
    {
        $user = $this->makeUser();
        $this->makePeriod($user); // 11/2026

        $this->actingAs($user)
            ->post(route('billing-periods.store'), [
                'month' => 11,
                'year' => 2026,
                'billing_date' => '2026-11-05',
            ])
            ->assertSessionHasErrors('month');
    }
}
