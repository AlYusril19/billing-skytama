<?php

namespace Tests\Feature\Finance;

use App\Models\Billing;
use App\Models\Customer;
use App\Models\CustomerDeposit;
use App\Models\DepositRefund;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Models\RevenueShare;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\ManualBillingService;
use App\Services\Billing\ManualBillingWindow;
use App\Services\Finance\FinanceFeed;
use App\Services\Finance\NetRevenueService;
use App\Support\Permissions;

/** Laporan pendapatan bersih per desa: uang diterima − biaya Duitku − refund − revenue share, cocok dengan API finance. */
class NetRevenueTest extends FinanceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->withBillingRole(Permissions::ADMIN)->create();
        $this->actingAs($this->user);
        $this->travelTo('2026-11-20 10:00:00');
    }

    private function bill(string $name, ?string $village): Billing
    {
        $customer = $this->makeCustomer(['name' => $name, 'village' => $village]);
        $this->activeService('2026-01-01', customer: $customer);
        app(BillingService::class)->generate($this->period(2026, 11));

        return Billing::where('customer_id', $customer->id)->sole();
    }

    private function pay(Billing $b, float $amount, string $method = 'cash', string $date = '2026-11-10', array $extra = []): Payment
    {
        return Payment::create($extra + ['billing_id' => $b->id, 'amount' => $amount, 'payment_method' => $method, 'payment_date' => $date]);
    }

    private function share(Billing $b, float $amount, array $extra): void
    {
        RevenueShare::create($extra + [
            'number' => 'RS-'.uniqid(), 'customer_id' => $b->customer_id, 'customer_service_id' => $b->customer_service_id, 'billing_id' => $b->id,
            'customer_name' => $b->customer_name, 'service_number' => $b->service_number, 'invoice_number' => $b->invoice_number,
            'billing_total' => 150000, 'amount' => $amount, 'status' => 'paid', 'paid_at' => '2026-11-18 10:00:00', 'payout_method' => 'transfer', 'payout_date' => '2026-11-18',
        ]);
    }

    private function deposit(Billing $b, float $amount, bool $cash = true): CustomerDeposit
    {
        return CustomerDeposit::create(['deposit_number' => 'D-'.uniqid(), 'customer_id' => $b->customer_id, 'amount' => $amount, 'source' => 'manual',
            'is_cash' => $cash, 'received_date' => '2026-11-12', 'payment_method' => 'cash']);
    }

    public function test_net_revenue_per_village_matches_finance_summary(): void
    {
        $budi = $this->bill('Budi', 'Sukamaju');
        $siti = $this->bill('Siti', ' sukamaju ');
        $joko = $this->bill('Joko', 'Mojosari');
        $tono = $this->bill('Tono', null);

        $this->pay($budi, 100000);
        $this->pay($budi, 50000, 'cash', '2026-10-31'); // bulan lain
        $this->pay($siti, 150000, 'transfer');
        $this->pay($siti, 70000, 'cash', '2026-11-11', ['cash_holder_id' => $this->user->id]); // belum diterima admin
        $deposit = $this->deposit($budi, 30000);
        $this->deposit($budi, 999000, false); // bukan uang masuk
        DepositRefund::create(['customer_deposit_id' => $deposit->id, 'amount' => 10000, 'refund_date' => '2026-11-15', 'payment_method' => 'cash', 'reason' => 'Berhenti']);

        OnlinePayment::create(['gateway' => 'duitku', 'merchant_order_id' => 'O1', 'reference' => 'R1', 'status' => 'paid', 'purpose' => 'billing', 'payment_code' => 'BC',
            'customer_id' => $joko->customer_id, 'billing_id' => $joko->id, 'amount' => 150000, 'fee' => 4000, 'net_amount' => 146000, 'paid_at' => '2026-11-14 10:00:00']);
        $this->share($joko, 40000, []);
        $this->share($siti, 5000, ['status' => 'cancelled']); // batal: tidak mengurangi
        $this->share($siti, 6000, ['status' => 'pending', 'paid_at' => null]); // belum dicairkan
        $this->share($budi, 7000, ['payout_method' => 'deposit']); // jadi saldo, uang tidak keluar
        $this->pay($tono, 20000);

        $report = app(NetRevenueService::class)->report('2026-11');
        $rows = $report['rows']->keyBy('key');
        $this->assertSame(['sukamaju', 'mojosari', '-'], $rows->keys()->all());
        $this->assertSame([130000, 150000, 280000, 10000, 270000, 70000], array_values(array_intersect_key($rows['sukamaju'], array_flip(['tunai', 'transfer', 'masuk', 'refund', 'bersih', 'belum_diterima']))));
        $this->assertSame([150000, 150000, 4000, 40000, 106000], array_values(array_intersect_key($rows['mojosari'], array_flip(['duitku', 'masuk', 'biaya', 'revenue_share', 'bersih']))));
        $this->assertSame(20000, $rows['-']['bersih']);

        // Sama dengan yang dikirim ke web finance.
        $feed = app(FinanceFeed::class)->summary('2026-11-01', '2026-11-30');
        $this->assertSame($feed['uang_masuk']['jumlah'], $report['total']['masuk']);
        $this->assertSame($feed['uang_masuk']['jumlah'] - $feed['duitku']['biaya_admin'] - $feed['uang_keluar']['jumlah'], $report['total']['bersih']);

        // Daftar transaksi tiap desa berjumlah sama dengan barisnya.
        foreach (['sukamaju' => 4, 'mojosari' => 2, '-' => 1] as $key => $count) {
            $one = app(NetRevenueService::class)->report('2026-11', $key);
            $this->assertCount($count, $one['transactions']);
            $this->assertSame($rows[$key]['bersih'], $one['total']['bersih']);
            $this->assertSame($rows[$key]['bersih'], $one['transactions']->sum(fn ($t) => $t['keluar'] ? -$t['jumlah'] : ($t['jumlah_bersih'] ?? $t['jumlah'])));
        }
    }

    public function test_paid_before_migration_counts_in_its_billing_month(): void
    {
        $this->user = User::factory()->withBillingRole(Permissions::SUPERADMIN)->create();
        $this->actingAs($this->user);
        $service = $this->activeService('2026-01-01', customer: $this->makeCustomer(['name' => 'Budi', 'village' => 'Sukamaju']));
        app(ManualBillingWindow::class)->save(['enabled' => true, 'submit_until' => '2026-12-31', 'max_month' => '2026-10']);
        $item = fn (string $month, int $paid) => ['service_id' => $service->id, 'month' => $month, 'action' => 'set', 'amount' => 120000, 'paid_before' => $paid, 'due_date' => $month.'-05'];
        app(ManualBillingService::class)->submit($service->customer, ['reason' => 'Sinkron data lama', 'items' => [$item('2026-08', 40000), $item('2026-09', 0)]], $this->user);

        $report = fn (string $month) => app(NetRevenueService::class)->report($month, 'sukamaju');
        $this->assertSame([40000, 40000, 40000], [$report('2026-08')['total']['migrasi'], $report('2026-08')['total']['masuk'], $report('2026-08')['total']['bersih']]);
        $this->assertSame(['sebelum_migrasi'], $report('2026-08')['transactions']->pluck('jenis')->all());
        $this->assertSame(0, $report('2026-09')['total']['bersih']);
        $this->assertSame(0, $report('2026-11')['total']['bersih']); // bukan bulan saat diisi

        // Sisanya dibayar lewat web: mengikuti tanggal bayar.
        $august = Billing::where('customer_service_id', $service->id)->whereDate('due_date', '2026-08-05')->sole();
        $this->pay($august, 80000, 'transfer', '2026-11-10');
        $this->assertSame(40000, $report('2026-08')['total']['bersih']);
        $this->assertSame(80000, $report('2026-11')['total']['bersih']);

        $this->get(route('reports.net-revenue', ['bulan' => '2026-08', 'desa' => 'sukamaju']))->assertOk()
            ->assertSee('Sebelum migrasi')->assertSee('Dibayar sebelum migrasi')->assertSee($august->invoice_number)->assertSee('Rp 40.000');

        $august->payments()->delete();
        $august->update(['status' => Billing::STATUS_CANCELLED]);
        $this->assertSame(0, $report('2026-08')['total']['bersih']);
    }

    public function test_page_filters_and_access(): void
    {
        $budi = $this->bill('Budi', 'Sukamaju');
        $joko = $this->bill('Joko', 'Mojosari');
        $this->pay($budi, 123000, 'transfer');
        $this->pay($joko, 45000);
        Customer::whereKey($joko->customer_id)->delete(); // arsip tetap terhitung

        $this->get(route('reports.net-revenue'))->assertOk()->assertSee('November 2026')->assertSee('Rp 168.000')->assertDontSee('Budi');
        $this->get(route('reports.net-revenue', ['bulan' => '2026-11', 'desa' => 'sukamaju']))->assertOk()
            ->assertSee('Budi')->assertSee($budi->invoice_number)->assertSee('Rp 123.000')->assertSee('Belum diverifikasi')->assertDontSee('Joko');
        $this->get(route('reports.net-revenue', ['bulan' => '2026-11', 'desa' => 'mojosari']))->assertOk()->assertSee('Joko')->assertSee('Rp 45.000');
        $this->get(route('reports.net-revenue', ['bulan' => '2026-09']))->assertOk()->assertSee('Tidak ada uang masuk');
        $this->get(route('reports.net-revenue', ['bulan' => 'x']))->assertSessionHasErrors('bulan');

        $this->actingAs(User::factory()->withBillingRole(Permissions::OPERATOR)->create());
        $this->get(route('reports.net-revenue'))->assertForbidden();
    }
}
