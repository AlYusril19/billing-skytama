<?php

namespace Tests\Feature\Finance;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\CollectionTarget;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\CollectionTargetService;
use App\Services\Deposit\DepositService;

class CollectionTargetTest extends FinanceTestCase
{
    /**
     * 5 layanan @150.000. Target = tagihan periode; pencapaian = tagihan yang lunas
     * di bulan itu (termasuk tunggakan) + deposit diterima − refund.
     */
    public function test_target_is_period_billing_and_achievement_counts_settled_bills_arrears_and_deposits(): void
    {
        $this->travelTo('2026-10-01');
        $services = collect(range(1, 5))->map(fn () => $this->activeService('2026-06-01'));
        $october = $this->period(2026, 10);
        app(BillingService::class)->generate($october);

        $bill = fn (int $i, $period) => Billing::where('customer_service_id', $services[$i]->id)->where('billing_period_id', $period->id)->sole();
        $pay = fn (Billing $billing, float $amount, string $date, bool $excess = false) => $this->post(route('billings.payments.store', $billing), [
            'amount' => $amount, 'payment_date' => $date, 'payment_method' => 'cash', 'excess_to_deposit' => $excess ? 1 : 0,
        ])->assertSessionHasNoErrors();

        // Oktober: pelanggan 2–5 lunas di Oktober; pelanggan 1 menunggak.
        $this->travelTo('2026-10-25');
        foreach ([1, 2, 3, 4] as $i) {
            $pay($bill($i, $october), 150000, '2026-10-06');
        }
        // Pelanggan 5 bayar di muka untuk November (deposit Oktober).
        app(DepositService::class)->record($services[4]->customer, ['amount' => 150000, 'received_date' => '2026-10-25', 'payment_method' => 'cash']);

        $this->travelTo('2026-11-01');
        $november = $this->period(2026, 11);
        app(BillingService::class)->generate($november); // tagihan pelanggan 5 langsung lunas dari deposit

        $this->travelTo('2026-12-03');
        $pay($bill(0, $october), 150000, '2026-11-10');          // tunggakan Oktober lunas di November
        $pay($bill(0, $november), 200000, '2026-11-10', true);   // lunas + kelebihan 50.000 → deposit
        $pay($bill(1, $november), 100000, '2026-11-20');         // baru sebagian → belum dihitung
        $pay($bill(2, $november), 150000, '2026-12-02');         // lunas Desember → masuk pencapaian Desember
        // pelanggan 4 belum bayar November

        $report = app(CollectionTargetService::class)->report($november);

        $this->assertSame('2026-11-01', $report['month_start']);
        $this->assertSame('2026-11-30', $report['month_end']);
        $this->assertSame(5, $report['service_count']);
        $this->assertEquals(750000, $report['total_amount']);
        $this->assertEquals(150000, $report['deposit_paid']);
        $this->assertEquals(600000, $report['target_base'], 'tagihan yang sudah dibayar deposit mengurangi target');
        $this->assertEquals(150000, $report['settled_current']);
        $this->assertSame(1, $report['settled_current_count']);
        $this->assertEquals(150000, $report['settled_arrears'], 'pelunasan tunggakan Oktober dihitung di November');
        $this->assertEquals(50000, $report['deposits_received']);
        $this->assertEquals(350000, $report['collected']);
        $this->assertEquals(58.33, $report['percentage']);
        $this->assertEquals(570000, $report['target_1']['required_amount']);
        $this->assertEquals(220000, $report['target_1']['shortfall']);
        $this->assertFalse($report['target_1']['achieved']);

        // Oktober: 4 tagihan lunas (600.000) + deposit bayar di muka (150.000) = 750.000 dari 750.000.
        $octoberReport = app(CollectionTargetService::class)->report($october);
        $this->assertEquals(750000, $octoberReport['target_base']);
        $this->assertEquals(750000, $octoberReport['collected']);
        $this->assertEquals(100, $octoberReport['percentage']);
        $this->assertTrue($octoberReport['target_2']['achieved']);

        // Desember: belum ada tagihan Desember, tapi pelunasan tagihan November tercatat.
        $december = app(CollectionTargetService::class)->report($this->period(2026, 12));
        $this->assertEquals(150000, $december['settled_arrears']);
    }

    public function test_achievement_can_exceed_hundred_percent_when_arrears_are_paid(): void
    {
        $this->travelTo('2026-10-01');
        $services = collect(range(1, 2))->map(fn () => $this->activeService('2026-06-01'));
        app(BillingService::class)->generate($this->period(2026, 10)); // keduanya menunggak Oktober

        $this->travelTo('2026-11-01');
        $november = $this->period(2026, 11);
        app(BillingService::class)->generate($november);

        $this->travelTo('2026-11-15');
        foreach (Billing::all() as $billing) {
            $this->post(route('billings.payments.store', $billing), [
                'amount' => 150000, 'payment_date' => '2026-11-15', 'payment_method' => 'cash',
            ])->assertSessionHasNoErrors();
        }

        $report = app(CollectionTargetService::class)->report($november);
        $this->assertEquals(300000, $report['target_base']);
        $this->assertEquals(600000, $report['collected']);
        $this->assertEquals(200, $report['percentage']);
        $this->assertTrue($report['target_2']['achieved']);
        $this->get(route('collection-targets.index', ['billing_period_id' => $november->id]))->assertOk()->assertSee('200,00%');
    }

    public function test_targets_are_snapshotted_per_period_and_only_admin_manages_them(): void
    {
        $this->travelTo('2026-11-01');
        $this->activeService('2026-06-01');
        $november = $this->period(2026, 11);
        app(BillingService::class)->generate($november);
        $this->assertEquals(95, CollectionTarget::sole()->target_1);

        // Ubah global → periode yang sudah digenerate tidak berubah.
        $this->put(route('collection-targets.defaults'), ['target_1' => 90, 'target_2' => 98])->assertSessionHasNoErrors();
        $this->assertEquals(95, app(CollectionTargetService::class)->targetsFor($november)['target_1']);
        $this->assertEquals(90, app(CollectionTargetService::class)->targetsFor($this->period(2026, 12))['target_1']);

        $this->put(route('collection-targets.period', $november), ['target_1' => 97, 'target_2' => 95])->assertSessionHasErrors('target_2');
        $this->put(route('collection-targets.period', $november), ['target_1' => 92, 'target_2' => 100])->assertSessionHasNoErrors();
        $this->assertEquals(92, CollectionTarget::sole()->target_1);
        $this->assertSame(2, AuditLog::where('event', 'collection_target.updated')->count());

        $this->get(route('collection-targets.index', ['billing_period_id' => $november->id]))->assertOk()->assertSee('Target 1');

        $admin = User::factory()->withBillingRole('admin')->create();
        $this->actingAs($admin)->get(route('collection-targets.index'))->assertOk();

        $operator = User::factory()->withBillingRole('operator')->create();
        $this->actingAs($operator)->get(route('collection-targets.index'))->assertForbidden();
        $this->actingAs($operator)->put(route('collection-targets.defaults'), ['target_1' => 1, 'target_2' => 2])->assertForbidden();
    }
}
