<?php

namespace Tests\Feature;

use App\Models\Billing;
use App\Services\Billing\BillingService;
use App\Services\Payment\PaymentService;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ConfigurationSeeder::class);
        $user = $this->makeUser();
        $this->actingAs($user);

        foreach (['Andi', 'Budi', 'Citra'] as $name) {
            $this->makeService($this->makeCustomer(['name' => $name]), $user);
        }

        app(BillingService::class)->generate($this->makePeriod($user)); // 3 × 150.000, due 2026-11-10

        [$andi, $budi, $citra] = Billing::orderBy('id')->get();
        app(PaymentService::class)->record($andi, ['amount' => 150000, 'payment_date' => '2026-11-05', 'payment_method' => 'cash']);
        app(PaymentService::class)->record($budi, ['amount' => 50000, 'payment_date' => '2026-11-06', 'payment_method' => 'qris']);
        $citra->update(['status' => Billing::STATUS_CANCELLED]);
    }

    public function test_dashboard_excludes_cancelled_billing_from_totals(): void
    {
        $this->get(route('billings.dashboard'))
            ->assertOk()
            ->assertViewHas('totalAmount', 300000.0)
            ->assertViewHas('totalPaid', 200000.0)
            ->assertViewHas('totalRemaining', 100000.0)
            ->assertViewHas('collectionRate', 66.7);
    }

    public function test_payment_report_groups_by_method(): void
    {
        $this->get(route('payments.report'))
            ->assertOk()
            ->assertViewHas('totalAmount', 200000.0)
            ->assertSee('Tunai')
            ->assertSee('QRIS');

        $this->get(route('payments.report', ['payment_method' => 'qris']))
            ->assertViewHas('totalAmount', 50000.0);
    }

    public function test_receivables_only_list_unpaid_with_summary(): void
    {
        $this->get(route('billings.receivables'))
            ->assertOk()
            ->assertSee('Budi')
            ->assertDontSee('Citra')
            ->assertViewHas('summary', fn ($summary) => $summary['count'] === 1 && $summary['outstanding'] === 100000.0);
    }

    public function test_billing_list_status_overdue_filter(): void
    {
        $this->travelTo('2026-11-20');

        $this->get(route('billings.index', ['status' => 'overdue']))
            ->assertOk()
            ->assertSee('Budi')
            ->assertDontSee('Andi');
    }
}
