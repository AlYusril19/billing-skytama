<?php

namespace Tests\Feature\Finance;

use App\Models\Billing;
use App\Models\CollectionAssignment;
use App\Models\CustomerDeposit;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\PaymentMatrixService;
use App\Services\Compensation\CompensationService;
use App\Services\Deposit\DepositService;
use App\Services\Finance\NetRevenueService;
use App\Services\Payment\PaymentService;
use App\Support\Permissions;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Rekap Bayar Tahunan (pelanggan × bulan).
 */
class PaymentMatrixTest extends FinanceTestCase
{
    private function bill($service, $period): Billing
    {
        return Billing::where('customer_service_id', $service->id)->where('billing_period_id', $period->id)->sole();
    }

    /** Skenario: lunas tunai, sebagian, dari deposit, belum bayar (lewat jatuh tempo). */
    private function scenario(): array
    {
        $this->travelTo('2026-10-01');
        $ica = $this->activeService('2026-06-01', customer: $this->makeCustomer(['name' => 'Ica', 'village' => 'Kalikatir']));
        $rukanah = $this->activeService('2026-06-01', customer: $this->makeCustomer(['name' => 'Rukanah', 'village' => 'Kalikatir']));
        $sania = $this->activeService('2026-06-01', customer: $this->makeCustomer(['name' => 'Sania', 'village' => 'Sumbersari']));

        $oct = $this->period(2026, 10);
        app(BillingService::class)->generate($oct);
        app(PaymentService::class)->record($this->bill($ica, $oct), ['amount' => 150000, 'payment_date' => '2026-10-05', 'payment_method' => 'cash']);
        app(PaymentService::class)->record($this->bill($rukanah, $oct), ['amount' => 50000, 'payment_date' => '2026-10-06', 'payment_method' => 'cash']);
        app(PaymentService::class)->record($this->bill($sania, $oct), ['amount' => 150000, 'payment_date' => '2026-10-06', 'payment_method' => 'cash']);
        // Sania bayar di muka untuk November.
        app(DepositService::class)->record($sania->customer, ['amount' => 150000, 'received_date' => '2026-10-20', 'payment_method' => 'cash']);

        $this->travelTo('2026-11-01');
        $nov = $this->period(2026, 11);
        app(BillingService::class)->generate($nov); // Sania lunas dari deposit

        $this->travelTo('2026-11-30 10:00');

        return compact('ica', 'rukanah', 'sania', 'oct', 'nov');
    }

    public function test_cells_show_paid_amount_partial_deposit_and_unpaid(): void
    {
        ['ica' => $ica, 'rukanah' => $rukanah, 'sania' => $sania] = $this->scenario();

        $matrix = app(PaymentMatrixService::class)->build(2026);
        $this->assertSame(range(1, 11), $matrix['months']);
        $rows = $matrix['rows']->keyBy(fn ($r) => $r['service']->id);

        $this->assertSame('none', $rows[$ica->id]['cells'][9]['state']);
        $this->assertSame('paid', $rows[$ica->id]['cells'][10]['state']);
        $this->assertEquals(150000, $rows[$ica->id]['cells'][10]['cash']);
        $this->assertSame('unpaid', $rows[$ica->id]['cells'][11]['state']);

        $this->assertSame('partial', $rows[$rukanah->id]['cells'][10]['state']);
        $this->assertEquals(100000, $rows[$rukanah->id]['cells'][10]['outstanding']);
        $this->assertEquals(250000, $rows[$rukanah->id]['outstanding']);
        $this->assertSame(2, $rows[$rukanah->id]['arrears_months']);

        $this->assertSame('deposit', $rows[$sania->id]['cells'][11]['state']);
        $this->assertSame(0, $rows[$sania->id]['arrears_months']);

        // Diurutkan per desa lalu nama.
        $this->assertSame(['Ica', 'Rukanah', 'Sania'], $matrix['rows']->map(fn ($r) => $r['customer']->name)->all());
        $this->assertEquals(350000, $matrix['totals'][10]['received']);
        $this->assertSame(2, $matrix['totals'][11]['unpaid_count']);
    }

    /** Tunggakan Maret + Juni (120rb) dibayar Desember: uangnya di Desember, Maret & Juni tampil lunas. */
    public function test_payment_view_puts_arrears_in_the_month_received(): void
    {
        $this->travelTo('2026-12-20 10:00');
        $service = $this->activeService('2026-01-01', customer: $this->makeCustomer(['name' => 'Tunggak', 'village' => 'Kalikatir']));
        $service->updateQuietly(['monthly_price' => 120000]);
        foreach ([3, 6, 12] as $month) {
            app(BillingService::class)->generate($this->period(2026, $month));
        }
        foreach ([3, 6] as $month) {
            app(PaymentService::class)->record($this->bill($service, $this->period(2026, $month)), ['amount' => 120000, 'payment_date' => '2026-12-10', 'payment_method' => 'transfer']);
        }
        // Tunai yang masih dipegang kasir & deposit umum.
        $december = $this->bill($service, $this->period(2026, 12));
        Payment::create(['billing_id' => $december->id, 'amount' => 20000, 'payment_method' => 'cash', 'payment_date' => '2026-12-11', 'cash_holder_id' => $this->user->id]);
        CustomerDeposit::create(['deposit_number' => 'D1', 'customer_id' => $service->customer_id, 'amount' => 5000, 'source' => 'manual', 'is_cash' => true, 'received_date' => '2026-11-12', 'payment_method' => 'transfer']);

        $matrix = app(PaymentMatrixService::class)->build(2026, basis: PaymentMatrixService::BASIS_PAYMENT);
        $cells = $matrix['rows']->sole()['cells'];
        $this->assertEquals([0, 0, 5000, 240000], [$cells[3]['received'], $cells[6]['received'], $cells[11]['received'], $cells[12]['received']]);
        $this->assertEquals(20000, $cells[12]['held']);
        $this->assertSame(['paid', 'paid', 'partial'], [$cells[3]['state'], $cells[6]['state'], $cells[12]['state']]);
        $this->assertEquals(240000, $matrix['totals'][12]['received']);

        // Sama dengan ringkasan dashboard & Pendapatan Bersih.
        $month = app(NetRevenueService::class)->month('2026-12');
        $this->assertSame([240000, 0, 240000, 0, 20000, 240000], array_values($month));
        $this->assertSame($month['masuk'], app(NetRevenueService::class)->report('2026-12')['total']['masuk']);

        $invoice = app(PaymentMatrixService::class)->build(2026)['rows']->sole()['cells'];
        $this->assertEquals([120000, 120000, 20000], [$invoice[3]['received'], $invoice[6]['received'], $invoice[12]['received']]);

        $this->get(route('billings.payment-matrix'))->assertOk()->assertSee('Diterima bulan ini Rp240.000')->assertSee('lunas 10 Des 2026')->assertSee('+20 belum diterima');
        $this->get(route('billings.payment-matrix', ['basis' => 'invoice']))->assertOk()->assertDontSee('Diterima bulan ini')->assertSee('Terbayar');
        $this->get(route('billings.payment-matrix.export', ['basis' => 'payment']))->assertOk();
        $this->get(route('billings.dashboard', ['billing_period_id' => $this->period(2026, 12)->id]))->assertOk()
            ->assertSee('Menurut pembayaran')->assertSee('Menurut invoice')->assertSee('240.000')->assertViewHas('recentPayments', fn ($p) => $p->count() === 3);
        $this->get(route('billings.dashboard', ['billing_period_id' => '']))->assertOk()->assertDontSee('Menurut pembayaran');

        // Layanan yang putus tetap tampil di tahun uangnya diterima.
        $service->updateQuietly(['status' => 'terminated']);
        $this->travelTo('2027-01-15 10:00');
        Payment::create(['billing_id' => $december->id, 'amount' => 100000, 'payment_method' => 'transfer', 'payment_date' => '2027-01-10']);
        $next = app(PaymentMatrixService::class)->build(2027, basis: PaymentMatrixService::BASIS_PAYMENT);
        $this->assertEquals(100000, $next['rows']->sole()['cells'][1]['received']);
    }

    public function test_one_online_payment_for_several_bills_is_split_per_period(): void
    {
        $this->travelTo('2026-12-20 10:00');
        $service = $this->activeService('2026-01-01');
        $bills = [];
        foreach ([3, 12] as $month) {
            app(BillingService::class)->generate($this->period(2026, $month));
            $bills[] = $this->bill($service, $this->period(2026, $month));
        }
        $online = OnlinePayment::create(['gateway' => 'duitku', 'merchant_order_id' => 'O1', 'reference' => 'R1', 'status' => 'paid', 'purpose' => 'billing', 'payment_code' => 'BC',
            'customer_id' => $service->customer_id, 'billing_id' => $bills[0]->id, 'amount' => 310000, 'fee' => 4000, 'net_amount' => 306000, 'paid_at' => '2026-12-14 10:00:00']);
        foreach ($bills as $bill) {
            Payment::create(['billing_id' => $bill->id, 'amount' => 150000, 'payment_method' => 'duitku', 'payment_date' => '2026-12-14', 'online_payment_id' => $online->id]);
        }

        $this->assertSame([310000, 150000, 150000, 10000, 0, 306000], array_values(app(NetRevenueService::class)->month('2026-12')));
        $cells = app(PaymentMatrixService::class)->build(2026, basis: PaymentMatrixService::BASIS_PAYMENT)['rows']->sole()['cells'];
        $this->assertEquals([0, 310000], [$cells[3]['received'], $cells[12]['received']]);
    }

    public function test_compensation_is_marked(): void
    {
        ['ica' => $ica, 'nov' => $nov] = $this->scenario();

        // Gangguan 2 hari → kompensasi Rp10.000 memotong tagihan November, sisanya dibayar.
        [$compensation] = app(CompensationService::class)->create($ica, [
            'method' => 'downtime', 'downtime_start' => '2026-11-10 08:00', 'downtime_end' => '2026-11-12 08:00', 'reason' => 'Gangguan FO',
        ]);
        app(CompensationService::class)->approve($compensation);
        $billing = $this->bill($ica, $nov);
        app(PaymentService::class)->record($billing, ['amount' => (float) $billing->total_amount, 'payment_date' => '2026-11-30', 'payment_method' => 'cash']);

        $cell = app(PaymentMatrixService::class)->build(2026)['rows']->first(fn ($r) => $r['service']->id === $ica->id)['cells'][11];
        $this->assertSame('paid', $cell['state']);
        $this->assertGreaterThan(0, $cell['comp']);

        $this->get(route('billings.payment-matrix', ['search' => 'Ica']))->assertOk()
            ->assertSee('pm-has-comp', false)
            ->assertSee('<small class="pm-comp">komp</small>', false);
    }

    public function test_page_filters_by_village_package_and_arrears(): void
    {
        ['sania' => $sania, 'rukanah' => $rukanah] = $this->scenario();

        $this->get(route('billings.payment-matrix'))->assertOk()
            ->assertSee('Rekap Bayar Tahunan')
            ->assertSee('Kalikatir')->assertSee('Sumbersari')
            ->assertSee('lunas')
            ->assertSee('sisa 100', false);

        $this->get(route('billings.payment-matrix', ['village' => 'Sumbersari']))->assertOk()
            ->assertSee('Sania')->assertDontSee('Rukanah');

        $this->get(route('billings.payment-matrix', ['package_id' => $rukanah->service_package_id]))->assertOk()
            ->assertSee('Rukanah')->assertDontSee('Sania');

        $this->get(route('billings.payment-matrix', ['status' => 'arrears']))->assertOk()
            ->assertSee('Rukanah')->assertSee('Ica')->assertDontSee('>Sania', false);

        $this->assertNotNull($sania);
    }

    public function test_collector_only_sees_assigned_customers(): void
    {
        ['ica' => $ica, 'nov' => $nov] = $this->scenario();
        $collector = User::factory()->withBillingRole(Permissions::COLLECTOR)->create();
        CollectionAssignment::create([
            'billing_period_id' => $nov->id, 'customer_id' => $ica->customer_id, 'customer_service_id' => $ica->id,
            'collector_user_id' => $collector->id, 'source' => 'manual', 'assigned_at' => now(), 'assigned_by' => $this->user->id,
        ]);

        $this->actingAs($collector)->get(route('billings.payment-matrix'))->assertOk()
            ->assertSee('Ica')->assertDontSee('Rukanah')->assertDontSee('Sania')
            ->assertDontSee(route('billings.show', $this->bill($ica, $nov)), false); // tanpa billings.view: tanpa tautan

        $outsider = User::factory()->withBillingRole(Permissions::OPERATOR)->create();
        $outsider->syncRoles([]);
        $this->actingAs($outsider)->get(route('billings.payment-matrix'))->assertForbidden();
    }

    public function test_excel_export_matches_manual_format(): void
    {
        $this->scenario();

        $response = $this->get(route('billings.payment-matrix.export', ['year' => 2026]))->assertOk();
        $this->assertStringContainsString('rekap-bayar-2026.xlsx', $response->headers->get('content-disposition'));

        $reader = new Reader;
        $reader->open($response->getFile()->getPathname());
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            break;
        }
        $reader->close();

        $this->assertSame(['NO', 'ALAMAT', 'NAMA', 'Jan'], array_slice($rows[2], 0, 4));
        $this->assertSame(['Nov', 'Paket', 'Nominal', 'Sisa'], array_slice($rows[2], 13, 4));
        $ica = $rows[3];
        $this->assertSame([1, 'Kalikatir', 'Ica'], array_slice($ica, 0, 3));
        $this->assertSame(150, $ica[12]);   // Okt: 150 ribu
        $this->assertSame('', $ica[13]);    // Nov: kosong = belum lunas
        $this->assertSame(150, $ica[15]);   // Nominal
        $this->assertSame('50 (sisa 100)', $rows[4][12]);
        $this->assertSame('lunas', $rows[5][13]);
    }
}
