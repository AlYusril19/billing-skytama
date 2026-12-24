<?php

namespace Tests\Feature\Finance;

use App\Models\Billing;
use App\Models\CustomerDeposit;
use App\Models\CustomerService;
use App\Models\DepositRefund;
use App\Models\ServiceRefund;
use App\Services\Billing\BillingService;
use App\Services\CustomerService\PackageChangeService;
use App\Services\Deposit\DepositService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Bayar di awal (default) vs bayar di akhir, dan refund saat putus.
 * Tanggal tagih 5, harga 150.000; siklus November = 5 Nov – 4 Des (30 hari).
 */
class BillingTermRefundTest extends FinanceTestCase
{
    private function service(string $activation, string $term): CustomerService
    {
        $service = $this->activeService($activation);
        $service->updateQuietly(['billing_term' => $term]);

        return $service->fresh();
    }

    private function generate(int $month, int $year = 2026): void
    {
        app(BillingService::class)->generate($this->period($year, $month));
    }

    private function pay(Billing $billing, float $amount): void
    {
        $this->post(route('billings.payments.store', $billing), array_filter([
            'amount' => $amount, 'payment_date' => today()->toDateString(), 'payment_method' => 'cash',
            'excess_to_deposit' => $amount > $billing->outstandingAmount() ? 1 : null,
        ]))->assertSessionHasNoErrors();
    }

    public function test_new_service_defaults_to_prepaid_and_postpaid_bills_previous_cycle(): void
    {
        $this->enableProrate(false); // bayar di akhir tetap dihitung per hari pemakaian
        $this->travelTo('2026-10-29');

        $customer = $this->makeCustomer();
        $this->post(route('customers.services.store', $customer), [
            'service_package_id' => $this->makePackage()->id, 'activation_date' => '2026-10-29', 'billing_start_date' => '2026-10-29',
            'billing_day' => 5, 'monthly_price' => 150000, 'status' => 'active',
        ])->assertSessionHasNoErrors();
        $this->assertSame(CustomerService::TERM_PREPAID, $customer->service()->first()->billing_term);

        $postpaid = $this->service('2026-10-29', CustomerService::TERM_POSTPAID);

        // Oktober menagih pemakaian September: belum aktif → tidak ada tagihan.
        $this->generate(10);
        $this->assertSame(0, Billing::where('customer_service_id', $postpaid->id)->count());

        // November (tgl 5) menagih pemakaian 29 Okt – 4 Nov: 7 dari 31 hari.
        $this->travelTo('2026-11-01');
        $this->generate(11);
        $first = Billing::where('customer_service_id', $postpaid->id)->sole();
        $this->assertSame('2026-10-05', $first->period_start->toDateString());
        $this->assertSame(7, $first->billed_days);
        $this->assertEquals(33871, $first->total_amount);
        $this->assertSame(CustomerService::TERM_POSTPAID, $first->billing_term);
        $this->assertSame('2026-11-05', $first->due_date->toDateString());

        // Desember menagih penuh pemakaian 5 Nov – 4 Des.
        $this->generate(12);
        $december = Billing::where('customer_service_id', $postpaid->id)->latest('id')->first();
        $this->assertSame('2026-11-05', $december->period_start->toDateString());
        $this->assertEquals(150000, $december->total_amount);

        $this->get(route('billings.invoice', $december))->assertOk()->assertSee('Pemakaian (bayar di akhir)');
    }

    public function test_prepaid_termination_mid_cycle_refunds_unused_paid_days(): void
    {
        $this->enableProrate();
        $this->travelTo('2026-11-20');
        $service = $this->service('2026-06-01', CustomerService::TERM_PREPAID);
        $this->generate(11);
        $billing = Billing::sole();
        $this->pay($billing, 150000);

        $service->update(['status' => CustomerService::STATUS_TERMINATED]);

        // 5–19 Nov terpakai (15/30) = 75.000; 75.000 sudah dibayar tapi tidak terpakai.
        $this->assertEquals(75000, $billing->fresh()->total_amount);
        $this->assertSame(Billing::STATUS_PAID, $billing->fresh()->status);
        $refund = ServiceRefund::sole();
        $this->assertSame(ServiceRefund::STATUS_PENDING, $refund->status);
        $this->assertEquals(75000, $refund->amount);
        $this->assertSame(0, Billing::where('billing_type', Billing::TYPE_FINAL)->count());

        $this->get(route('refunds.index'))->assertOk()->assertSee($refund->refund_number)->assertSee('Bayar Refund');
        $this->get(route('customers.deposits', $service->customer_id))->assertOk()->assertSee('Refund menunggu dibayar');

        Storage::fake('local');
        $this->post(route('refunds.pay', $refund), ['paid_date' => '2026-11-20', 'payment_method' => 'transfer', 'reference_number' => 'TRF-RF', 'proof' => UploadedFile::fake()->create('bukti.pdf', 10, 'application/pdf')])
            ->assertSessionHasNoErrors();

        $this->assertSame(ServiceRefund::STATUS_PAID, $refund->fresh()->status);
        $this->assertEquals(75000, DepositRefund::sum('amount'), 'tercatat sebagai kas keluar');
        $this->assertEquals(0, app(DepositService::class)->balance($service->customer)['total']);

        $this->post(route('refunds.pay', $refund), ['paid_date' => '2026-11-20', 'payment_method' => 'cash', 'source' => 'kas-1'])
            ->assertSessionHasErrors('refund');
    }

    public function test_prepaid_termination_of_unpaid_billing_only_cuts_it(): void
    {
        $this->enableProrate();
        $this->travelTo('2026-11-20');
        $service = $this->service('2026-06-01', CustomerService::TERM_PREPAID);
        $this->generate(11);

        $service->update(['status' => CustomerService::STATUS_TERMINATED]);

        $this->assertEquals(75000, Billing::sole()->total_amount);
        $this->assertSame(Billing::STATUS_UNPAID, Billing::sole()->status);
        $this->assertSame(0, ServiceRefund::count());
    }

    public function test_postpaid_termination_mid_cycle_issues_final_invoice_paid_from_balance(): void
    {
        $this->enableProrate();
        $this->travelTo('2026-11-20');
        $service = $this->service('2026-06-01', CustomerService::TERM_POSTPAID);
        $this->generate(11); // pemakaian Oktober
        $this->pay(Billing::sole(), 250000); // lebih bayar 100.000 → saldo

        $service->update(['status' => CustomerService::STATUS_TERMINATED]);

        // Tagihan akhir: pemakaian 5–19 Nov (15/30) = 75.000, jatuh tempo hari ini, periode Desember.
        $final = Billing::where('billing_type', Billing::TYPE_FINAL)->sole();
        $this->assertSame('2026-11-05', $final->period_start->toDateString());
        $this->assertEquals(75000, $final->total_amount);
        $this->assertSame('2026-11-20', $final->due_date->toDateString());
        $this->assertSame('BP202612', $final->billingPeriod->code);

        // Saldo 100.000 melunasi tagihan akhir, sisa 25.000 menjadi refund.
        $this->assertSame(Billing::STATUS_PAID, $final->fresh()->status);
        $this->assertEquals(25000, ServiceRefund::sole()->amount);

        // Generate Desember tidak menagih lagi.
        $this->generate(12);
        $this->assertSame(1, Billing::where('billing_period_id', $final->billing_period_id)->count());
    }

    public function test_postpaid_suspend_bills_usage_now_and_restore_adds_remaining_days(): void
    {
        $this->enableProrate();
        $this->travelTo('2026-11-20');
        $service = $this->service('2026-06-01', CustomerService::TERM_POSTPAID);
        $this->generate(11);

        $service->update(['status' => CustomerService::STATUS_SUSPENDED]);
        $final = Billing::where('billing_type', Billing::TYPE_FINAL)->sole();
        $this->assertEquals(75000, $final->total_amount);

        // Restore 25 Nov: 25 Nov – 4 Des (10 hari) ditambahkan → 25 hari = 125.000.
        $this->travelTo('2026-11-25');
        $service->update(['status' => CustomerService::STATUS_ACTIVE]);
        $this->assertEquals(125000, $final->fresh()->total_amount);
        $this->assertSame(0, ServiceRefund::count());
    }

    public function test_reactivating_terminated_service_cancels_pending_refund(): void
    {
        $this->enableProrate();
        $this->travelTo('2026-11-20');
        $service = $this->service('2026-06-01', CustomerService::TERM_PREPAID);
        $this->generate(11);
        $this->pay(Billing::sole(), 150000);
        $service->update(['status' => CustomerService::STATUS_TERMINATED]);
        $this->assertSame(ServiceRefund::STATUS_PENDING, ServiceRefund::sole()->status);

        $service->update(['status' => CustomerService::STATUS_ACTIVE]);

        $this->assertSame(ServiceRefund::STATUS_CANCELLED, ServiceRefund::sole()->status);
        // Saldo dipakai lagi untuk hari yang diaktifkan kembali (20 Nov – 4 Des).
        $this->assertEquals(150000, Billing::sole()->total_amount);
        $this->assertSame(Billing::STATUS_PAID, Billing::sole()->status);
        $this->assertEquals(0, CustomerDeposit::sole()->remainingAmount());
    }

    public function test_postpaid_upgrade_mid_cycle_is_billed_per_day_at_next_billing_date(): void
    {
        $this->enableProrate();
        $this->travelTo('2026-11-20');
        $service = $this->service('2026-06-01', CustomerService::TERM_POSTPAID);
        $package = $this->makePackage();
        $package->update(['name' => 'Smart', 'monthly_price' => 210000]);

        app(PackageChangeService::class)->change($service, ['service_package_id' => $package->id, 'effective_date' => '2026-11-20']);
        $this->generate(12);

        // Pemakaian November: 15 hari × 150.000 + 15 hari × 210.000 ÷ 30.
        $this->assertEquals(180000, Billing::sole()->total_amount);
    }

    public function test_billing_term_is_locked_once_service_has_billings(): void
    {
        $this->travelTo('2026-11-06');
        $service = $this->service('2026-06-01', CustomerService::TERM_PREPAID);
        $this->get(route('customers.services.edit', [$service->customer, $service]))->assertOk()->assertSee('Aturan Bayar');

        $this->generate(11);
        $this->put(route('customers.services.update', [$service->customer, $service]), [
            'service_package_id' => $service->service_package_id, 'activation_date' => '2026-06-01', 'billing_start_date' => '2026-06-01',
            'billing_day' => 5, 'monthly_price' => 150000, 'status' => 'active', 'billing_term' => 'postpaid',
        ])->assertSessionHasErrors('billing_term');

        $this->get(route('customers.services.edit', [$service->customer, $service]))->assertOk()
            ->assertSee('Tidak bisa diubah karena layanan sudah punya tagihan.');
    }

    public function test_refund_api(): void
    {
        $this->enableProrate();
        $this->travelTo('2026-11-20');
        $service = $this->service('2026-06-01', CustomerService::TERM_PREPAID);
        $this->generate(11);
        $this->pay(Billing::sole(), 150000);
        $service->update(['status' => CustomerService::STATUS_TERMINATED]);
        $refund = ServiceRefund::sole();

        config(['services.billing_api.key' => 'k', 'services.billing_api.permissions' => 'deposits.view,deposits.refund']);
        $headers = ['X-API-Key' => 'k'];

        $this->getJson('/api/v1/refunds?status=pending', $headers)->assertOk()
            ->assertJsonPath('data.0.refund_number', $refund->refund_number)
            ->assertJsonPath('meta.summary.pending_amount', 75000);
        $this->postJson("/api/v1/refunds/{$refund->id}/pay", ['paid_date' => '2026-11-20', 'payment_method' => 'cash'], $headers)
            ->assertOk()->assertJsonPath('data.status', 'paid');
    }
}
