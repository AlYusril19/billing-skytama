<?php

namespace Tests\Feature\Finance;

use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\CompanyBankAccount;
use App\Models\CustomerDeposit;
use App\Models\Payment;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Cashier\CashierService;
use App\Services\Finance\FinanceFeed;
use App\Support\Permissions;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/** Kelebihan bayar / bayar 2 bulan: laporan pembayaran menampilkan uang yang diterima utuh, bukan hanya bagian tagihannya. */
class PaymentReportExcessTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    private User $admin;

    private CompanyBankAccount $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConfigurationSeeder::class);
        $this->admin = User::factory()->withBillingRole(Permissions::ADMIN)->create();
        $this->actingAs($this->admin);
        $this->bank = CompanyBankAccount::create(['bank_code' => 'BCA', 'account_number' => '123', 'account_name' => 'PT Skytama', 'is_active' => true]);
        $this->makeService($this->makeCustomer(), $this->admin);
        $this->makeService($this->makeCustomer(), $this->admin);
        app(BillingService::class)->generate($this->makePeriod($this->admin));
    }

    private function pay(Billing $billing, float $amount): void
    {
        $this->post(route('billings.payments.store', $billing), ['amount' => $amount, 'payment_date' => today()->toDateString(), 'payment_method' => 'transfer',
            'sender_bank' => 'BRI', 'destination_account_id' => $this->bank->id, 'excess_to_deposit' => 1])->assertSessionHasNoErrors();
    }

    public function test_two_months_payment_shows_full_money_received(): void
    {
        [$a, $b] = Billing::orderBy('id')->get()->all();
        $this->pay($a, 300000);
        $this->pay($b, 150000);
        $deposit = CustomerDeposit::sole();

        $this->get(route('payments.report'))->assertOk()
            ->assertSeeInOrder(['Uang diterima', '300.000', '150.000', $deposit->deposit_number, 'Kelebihan bayar masuk deposit', '= Uang diterima', '450.000'])
            ->assertViewHas('totalAmount', 300000.0)
            ->assertViewHas('excess', 150000.0)
            ->assertViewHas('received', 450000.0)
            ->assertViewHas('receipts', fn ($r) => count($r) === 1 && array_values($r)[0]['total'] === 300000.0)
            ->assertViewHas('transfer', fn ($t) => [$t['total'], $t['excess'], $t['received']] === [300000.0, 150000.0, 450000.0]
                && $t['per_destination'][0]['received'] === 450000.0 && $t['per_bank'][0]['received'] === 450000.0
                && $t['unverified']['received'] === 450000.0 && $t['verified']['received'] === 0.0);

        // Filter ke pelanggan lain: kelebihannya tidak ikut.
        $this->get(route('payments.report', ['search' => $b->invoice_number]))->assertViewHas('excess', 0.0)->assertViewHas('received', 150000.0);

        // Web finance: uang yang sama, dua baris satu kelompok, total 450.000.
        $feed = app(FinanceFeed::class);
        $rows = collect($feed->page(FinanceFeed::INCOMING, [])['data'])->whereNotNull('kelompok');
        $this->assertSame(['deposit', 'pembayaran'], $rows->pluck('jenis')->sort()->values()->all());
        $this->assertSame([1, 300000], [$rows->pluck('kelompok')->unique()->count(), $rows->sum('jumlah')]);
        $this->assertSame(450000, $feed->summary(today()->toDateString(), today()->toDateString())['uang_masuk']['jumlah']);
    }

    public function test_balance_used_next_month_is_not_counted_as_new_money(): void
    {
        $a = Billing::orderBy('id')->first();
        $this->pay($a, 300000);
        app(BillingService::class)->generate(BillingPeriod::create(['code' => 'BP202612', 'month' => 12, 'year' => 2026,
            'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'billing_date' => '2026-12-10', 'status' => 'draft',
            'created_by' => $this->admin->id, 'updated_by' => $this->admin->id]));

        $this->assertTrue(Payment::where('payment_method', Payment::METHOD_DEPOSIT)->exists());
        $this->get(route('payments.report'))->assertOk()->assertSee('Dibayar dari saldo deposit')
            ->assertViewHas('totalAmount', 300000.0)->assertViewHas('received', 300000.0);
    }

    public function test_cashier_receipt_and_old_overpayment_without_group(): void
    {
        [$a, $b] = Billing::orderBy('id')->get()->all();
        app(CashierService::class)->pay($a->customer, [$a->id], 300000, true, $this->admin);
        $this->pay($b, 200000);
        Payment::where('billing_id', $b->id)->update(['receipt_group' => null]); // data sebelum v1.8.0
        CustomerDeposit::where('source', 'overpayment')->update(['receipt_group' => null]);

        $this->get(route('payments.report'))->assertOk()->assertViewHas('excess', 200000.0)->assertViewHas('received', 500000.0)
            ->assertViewHas('receipts', fn ($r) => collect($r)->pluck('total')->sort()->values()->all() === [200000.0, 300000.0]);
    }
}
