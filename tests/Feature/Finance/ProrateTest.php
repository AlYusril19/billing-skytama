<?php

namespace Tests\Feature\Finance;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\CustomerDeposit;
use App\Models\CustomerService;
use App\Models\Payment;
use App\Services\Billing\BillingCycleService;
use App\Services\Billing\BillingService;
use App\Services\CustomerService\FirstBillingService;
use Carbon\Carbon;

/**
 * Prorata & kebijakan tagihan awal.
 * Siklus = tanggal tagihan s/d sehari sebelum tanggal tagihan berikutnya.
 */
class ProrateTest extends FinanceTestCase
{
    public function test_cycle_uses_billing_day_and_actual_days_including_leap_february(): void
    {
        $cycles = app(BillingCycleService::class);

        $october = $cycles->cycle(2026, 10);
        $this->assertSame('2026-10-05', $october['start']->toDateString());
        $this->assertSame('2026-11-04', $october['end']->toDateString());
        $this->assertSame(31, $october['days']);

        $this->assertSame(29, $cycles->cycle(2028, 2)['days'], 'Februari kabisat: 5 Feb – 4 Mar 2028');
        $this->assertSame(28, $cycles->cycle(2027, 2)['days']);

        // Tanggal sebelum tanggal tagihan masuk siklus bulan sebelumnya.
        $this->assertSame(10, $cycles->cycleContaining(Carbon::parse('2026-11-02'))['month']);
        $this->assertSame(11, $cycles->cycleContaining(Carbon::parse('2026-11-05'))['month']);

        // 7 hari dari 31: 150.000 × 7 / 31 = 33.870,97 → 33.871
        $this->assertSame(33871.0, $cycles->amount(150000, 7, 31));
        $this->assertSame(150000.0, $cycles->amount(150000, 31, 31));
    }

    public function test_prorate_only_bills_activation_until_next_billing_date(): void
    {
        $this->travelTo('2026-10-29 10:00');
        $this->enableProrate();
        $this->period(2026, 10);

        $this->post(route('customers.services.store', $customer = $this->makeCustomer()), [
            'service_package_id' => $this->makePackage()->id,
            'activation_date' => '2026-10-29',
            'billing_start_date' => '2026-10-29',
            'billing_day' => 5,
            'monthly_price' => 150000,
            'status' => 'active',
            'first_billing_policy' => 'prorate_only',
        ])->assertSessionHasNoErrors();

        $service = CustomerService::sole();
        $billing = Billing::sole();

        $this->assertSame(Billing::TYPE_PRORATE, $billing->billing_type);
        $this->assertSame('BP202610', $billing->billingPeriod->code);
        $this->assertSame(7, $billing->billed_days);
        $this->assertSame(31, $billing->period_days);
        $this->assertEquals(33871, $billing->total_amount);
        $this->assertEquals(150000, $billing->monthly_price);
        $this->assertSame('2026-10-29', $billing->due_date->toDateString(), 'jatuh tempo tidak sebelum layanan mulai');
        $this->assertSame([['2026-10-29', '2026-11-04']], $billing->prorate_snapshot['segments']);
        $this->assertSame('prorate_only', $service->first_billing_policy);
        $this->assertEquals(33871, $service->first_billing_snapshot['total']);

        // Generate ulang Oktober tidak membuat tagihan ganda; November penuh.
        app(BillingService::class)->generate($this->period(2026, 10));
        app(BillingService::class)->generate($this->period(2026, 11));
        $this->assertSame(2, Billing::count());
        $november = Billing::where('billing_period_id', $this->period(2026, 11)->id)->sole();
        $this->assertEquals(150000, $november->total_amount);
        $this->assertSame(Billing::TYPE_REGULAR, $november->billing_type);

        // Snapshot tidak berubah walau prorata dimatikan kemudian.
        $this->enableProrate(false);
        $this->assertEquals(33871, $billing->fresh()->total_amount);
        $this->assertTrue(AuditLog::where('event', 'service.first_billing')->exists());
    }

    public function test_generate_prorates_service_activated_mid_cycle_and_ignores_when_disabled(): void
    {
        $this->travelTo('2026-11-28');
        $service = $this->activeService('2026-11-20');
        $period = $this->period(2026, 11);

        // Prorata nonaktif → perilaku lama (penuh).
        app(BillingService::class)->generate($period);
        $this->assertEquals(150000, Billing::sole()->total_amount);

        Billing::query()->forceDelete();
        $this->enableProrate();
        app(BillingService::class)->generate($period);

        // Siklus November 5 Nov – 4 Des = 30 hari; 20 Nov – 4 Des = 15 hari → 75.000.
        $billing = Billing::sole();
        $this->assertSame(15, $billing->billed_days);
        $this->assertSame(30, $billing->period_days);
        $this->assertEquals(75000, $billing->total_amount);
        $this->assertSame($service->id, $billing->customer_service_id);
    }

    private function storeService($customer, string $policy, array $extra = [])
    {
        return $this->post(route('customers.services.store', $customer), array_merge([
            'service_package_id' => $this->makePackage()->id,
            'activation_date' => '2026-11-26',
            'billing_start_date' => '2026-11-26',
            'billing_day' => 5,
            'monthly_price' => 150000,
            'status' => 'active',
            'first_billing_policy' => $policy,
        ], $extra));
    }

    public function test_prorate_next_bills_prorata_and_next_month_now_without_double_billing(): void
    {
        $this->travelTo('2026-11-26 10:00');
        $this->enableProrate();

        // 26 Nov – 4 Des = 9 dari 30 hari = 45.000; bulan berikutnya 150.000.
        $preview = app(FirstBillingService::class)->preview(
            new CustomerService(['activation_date' => '2026-11-26', 'monthly_price' => 150000]),
            'prorate_next'
        );
        $this->assertEquals(45000, $preview['components']['prorata']['amount']);
        $this->assertEquals(150000, $preview['components']['next_month']['amount']);
        $this->assertEquals(195000, $preview['total']);

        $this->post(route('first-billing.preview'), ['activation_date' => '2026-11-26', 'monthly_price' => 150000, 'first_billing_policy' => 'prorate_next'])
            ->assertOk()->assertJsonPath('data.total', 195000);

        $this->storeService($this->makeCustomer(), 'prorate_next')->assertSessionHasNoErrors();

        $billings = Billing::with('billingPeriod')->orderBy('id')->get();
        $this->assertCount(2, $billings);
        [$prorata, $next] = $billings;
        $this->assertSame('BP202611', $prorata->billingPeriod->code);
        $this->assertSame(Billing::TYPE_PRORATE, $prorata->billing_type);
        $this->assertEquals(45000, $prorata->total_amount);
        $this->assertSame('BP202612', $next->billingPeriod->code);
        $this->assertSame(Billing::TYPE_REGULAR, $next->billing_type);
        $this->assertEquals(150000, $next->total_amount);
        $this->assertSame('2026-12-05', $next->due_date->toDateString(), 'jatuh tempo mengikuti aturan billing');
        $this->assertSame('2026-12-05', $next->period_start->toDateString());
        $this->assertEquals(195000, Billing::sum('total_amount'));
        $this->assertSame(0, CustomerDeposit::count());

        $snapshot = CustomerService::sole()->first_billing_snapshot;
        $this->assertSame($next->invoice_number, $snapshot['components']['next_month']['invoice_number']);

        // Generate Desember tidak menagih ulang.
        $this->travelTo('2026-12-01');
        app(BillingService::class)->generate($this->period(2026, 12));
        $this->assertSame(2, Billing::count());
    }

    public function test_initial_payment_settles_both_first_billings(): void
    {
        $this->travelTo('2026-11-26 10:00');
        $this->enableProrate();

        $this->storeService($this->makeCustomer(), 'prorate_next', [
            'initial_payment' => 1, 'initial_payment_date' => '2026-11-26', 'initial_payment_method' => 'cash',
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, Billing::where('status', Billing::STATUS_PAID)->count());
        $this->assertEquals(195000, Payment::sum('amount'));
        $this->assertEquals(195000, CustomerService::sole()->first_billing_snapshot['initial_payment']['total']);
    }

    public function test_full_next_skips_activation_cycle_and_bills_next_cycle_now(): void
    {
        $this->travelTo('2026-10-29 10:00');
        $this->enableProrate();

        // Opsi full_next disembunyikan dari form (HIDDEN_FIRST_BILLING_POLICIES), tetapi
        // logikanya tetap dipertahankan → diuji langsung lewat service.
        $service = CustomerService::create([
            'customer_id' => $this->makeCustomer()->id,
            'service_package_id' => $this->makePackage()->id,
            'service_number' => 'SVC-FULLNEXT',
            'activation_date' => '2026-10-29',
            'billing_start_date' => '2026-10-29',
            'billing_day' => 5,
            'monthly_price' => 150000,
            'status' => 'active',
        ]);
        app(FirstBillingService::class)->apply($service, 'full_next');

        $service = CustomerService::sole();
        $this->assertSame('2026-11-05', $service->billing_start_date->toDateString());
        $billing = Billing::sole();
        $this->assertSame('BP202611', $billing->billingPeriod->code);
        $this->assertEquals(150000, $billing->total_amount);

        app(BillingService::class)->generate($this->period(2026, 10));
        app(BillingService::class)->generate($this->period(2026, 11));
        $this->assertSame(1, Billing::count(), 'hari 29 Okt – 4 Nov tidak ditagih & November tidak ganda');
    }

    public function test_full_next_option_is_hidden_from_form_and_rejected(): void
    {
        $this->travelTo('2026-10-29 10:00');
        $this->enableProrate();
        $customer = $this->makeCustomer();

        $this->get(route('customers.services.create', $customer))->assertOk()
            ->assertSee('Prorata saja')->assertDontSee('Mulai bulan berikutnya (tanpa prorata)')->assertDontSee('value="full_next"', false);

        $this->post(route('customers.services.store', $customer), [
            'service_package_id' => $this->makePackage()->id,
            'activation_date' => '2026-10-29',
            'billing_start_date' => '2026-10-29',
            'billing_day' => 5,
            'monthly_price' => 150000,
            'status' => 'active',
            'first_billing_policy' => 'full_next',
        ])->assertSessionHasErrors('first_billing_policy');
        $this->assertSame(0, CustomerService::count());
    }

    public function test_billing_detail_invoice_and_service_form_show_prorate_breakdown(): void
    {
        $this->travelTo('2026-11-28');
        $this->enableProrate();
        $service = $this->activeService('2026-11-20');
        app(BillingService::class)->generate($this->period(2026, 11));
        $billing = Billing::sole();

        $this->get(route('billings.show', $billing))->assertOk()
            ->assertSee('Prorata 15 dari 30 hari')
            ->assertSee('20/11–04/12/2026');
        $this->get(route('billings.invoice', $billing))->assertOk()
            ->assertSee('Prorata 15 dari 30 hari')
            ->assertSee('Rp 75.000');

        $this->get(route('customers.services.create', $this->makeCustomer()))->assertOk()
            ->assertSee('Tagihan Awal')
            ->assertSee('Prorata + bulan berikutnya');
        $this->get(route('configurations.index'))->assertOk()->assertSee('cfg-prorate_enabled', false);
    }

    public function test_suspend_cuts_current_billing_and_restore_bills_from_restore_date(): void
    {
        $this->enableProrate();
        $this->travelTo('2026-11-01');
        $service = $this->activeService('2026-06-01');
        app(BillingService::class)->generate($this->period(2026, 11));
        $november = Billing::sole();
        $this->assertEquals(150000, $november->total_amount);

        // Suspend 20 Nov → aktif 5–19 Nov = 15 dari 30 hari.
        $this->travelTo('2026-11-20');
        $service->update(['status' => CustomerService::STATUS_SUSPENDED]);
        $november->refresh();
        $this->assertSame(15, $november->billed_days);
        $this->assertEquals(75000, $november->total_amount);
        $this->assertSame(Billing::STATUS_UNPAID, $november->status);

        // Desember digenerate saat masih suspend → tidak ada tagihan Desember.
        $this->travelTo('2026-12-01');
        app(BillingService::class)->generate($this->period(2026, 12));
        $this->assertSame(1, Billing::count());

        // Restore 10 Des → 10 Des – 4 Jan = 26 dari 31 hari → 125.806.
        $this->travelTo('2026-12-10');
        $service->fresh()->update(['status' => CustomerService::STATUS_ACTIVE]);
        $restore = Billing::where('id', '!=', $november->id)->sole();
        $this->assertSame(Billing::TYPE_RESTORE, $restore->billing_type);
        $this->assertSame(26, $restore->billed_days);
        $this->assertEquals(125806, $restore->total_amount);
        $this->assertSame('BP202612', $restore->billingPeriod->code);
    }

    public function test_suspend_of_paid_billing_moves_excess_to_deposit_and_restore_in_same_cycle_reuses_it(): void
    {
        $this->enableProrate();
        $this->travelTo('2026-11-01');
        $service = $this->activeService('2026-06-01');
        app(BillingService::class)->generate($this->period(2026, 11));
        $billing = Billing::sole();
        $this->post(route('billings.payments.store', $billing), [
            'amount' => 150000, 'payment_date' => '2026-11-01', 'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();

        $this->travelTo('2026-11-20');
        $service->update(['status' => CustomerService::STATUS_SUSPENDED]);
        $billing->refresh();

        $this->assertEquals(75000, $billing->total_amount);
        $this->assertSame(Billing::STATUS_PAID, $billing->status);
        $this->assertEquals(75000, $billing->paidAmount(), 'pembayaran tunai tetap, kelebihan dipindah lewat baris deposit negatif');
        $deposit = CustomerDeposit::sole();
        $this->assertSame('adjustment', $deposit->source);
        $this->assertFalse($deposit->is_cash);
        $this->assertEquals(75000, $deposit->amount);

        // Restore 25 Nov (siklus sama): 5–19 + 25 Nov–4 Des = 25 hari → 125.000, dibayar dari saldo.
        $this->travelTo('2026-11-25');
        $service->fresh()->update(['status' => CustomerService::STATUS_ACTIVE]);
        $billing->refresh();

        $this->assertSame(25, $billing->billed_days);
        $this->assertEquals(125000, $billing->total_amount);
        $this->assertSame(Billing::STATUS_PAID, $billing->status);
        $this->assertEquals(25000, $deposit->fresh()->remainingAmount());
        $this->assertSame(1, Billing::count());
    }
}
