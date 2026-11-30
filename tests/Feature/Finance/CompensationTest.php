<?php

namespace Tests\Feature\Finance;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\CustomerCompensation;
use App\Services\Billing\BillingService;
use App\Services\Compensation\CompensationService;
use DomainException;
use Illuminate\Validation\ValidationException;

class CompensationTest extends FinanceTestCase
{
    private function downtime($service, string $start, string $end): array
    {
        return app(CompensationService::class)->create($service, [
            'method' => 'downtime', 'downtime_start' => $start, 'downtime_end' => $end, 'reason' => 'Gangguan FO',
        ]);
    }

    public function test_downtime_compensation_is_proportional_and_only_reduces_billing_after_approval(): void
    {
        $this->travelTo('2026-11-15');
        $service = $this->activeService('2026-06-01');
        app(BillingService::class)->generate($this->period(2026, 11));
        $billing = Billing::sole();

        // 2 hari dari siklus 30 hari (5 Nov – 4 Des): 150.000 × 2880 / 43200 = 10.000.
        [$compensation] = $this->downtime($service, '2026-11-10 08:00', '2026-11-12 08:00');
        $this->assertSame(2880, $compensation->downtime_minutes);
        $this->assertSame(43200, $compensation->cycle_minutes);
        $this->assertEquals(10000, $compensation->amount);
        $this->assertSame('2 hari', $compensation->downtimeLabel());
        $this->assertEquals(150000, $billing->fresh()->total_amount, 'belum disetujui → tidak memotong');

        app(CompensationService::class)->approve($compensation);

        $billing->refresh();
        $this->assertEquals(10000, $billing->discount);
        $this->assertEquals(140000, $billing->total_amount);
        $this->assertSame(CustomerCompensation::STATUS_APPLIED, $compensation->fresh()->status);
        $this->assertTrue(AuditLog::where('event', 'compensation.applied')->exists());
    }

    public function test_downtime_across_cycles_is_split_and_overlap_is_rejected(): void
    {
        $this->travelTo('2026-12-10');
        $service = $this->activeService('2026-06-01');

        // 3 Des 00:00 – 6 Des 00:00 → 2 hari di siklus Nov (30 hari) + 1 hari di siklus Des (31 hari).
        $rows = $this->downtime($service, '2026-12-03 00:00', '2026-12-06 00:00');
        $this->assertCount(2, $rows);
        $this->assertEquals(10000, $rows[0]->amount);
        $this->assertSame('BP202611', $rows[0]->period->code);
        $this->assertEquals(4839, $rows[1]->amount); // 150.000 × 1440 / 44640
        $this->assertSame('BP202612', $rows[1]->period->code);
        $this->assertSame($rows[0]->group_key, $rows[1]->group_key);

        $this->expectException(ValidationException::class);
        $this->downtime($service, '2026-12-05 12:00', '2026-12-07 00:00');
    }

    public function test_percentage_compensation_on_paid_billing_goes_to_next_billing_and_duplicates_are_rejected(): void
    {
        $this->travelTo('2026-11-06');
        $service = $this->activeService('2026-06-01');
        $november = $this->period(2026, 11);
        app(BillingService::class)->generate($november);
        $this->post(route('billings.payments.store', Billing::sole()), ['amount' => 150000, 'payment_date' => '2026-11-06', 'payment_method' => 'cash']);

        $this->post(route('compensations.store'), [
            'customer_service_id' => $service->id, 'method' => 'percentage', 'percentage' => 10,
            'billing_period_id' => $november->id, 'reason' => 'Diskon loyalitas',
        ])->assertSessionHasNoErrors();
        $compensation = CustomerCompensation::sole();
        $this->assertEquals(15000, $compensation->amount);

        $this->post(route('compensations.store'), [
            'customer_service_id' => $service->id, 'method' => 'percentage', 'percentage' => 5,
            'billing_period_id' => $november->id, 'reason' => 'Ganda',
        ])->assertSessionHasErrors('billing_period_id');

        $this->post(route('compensations.approve', $compensation))->assertSessionHas('success');
        $this->assertEquals(150000, Billing::sole()->total_amount, 'tagihan lunas tidak diubah');
        $this->assertSame(CustomerCompensation::STATUS_APPROVED, $compensation->fresh()->status);

        // Tagihan berikutnya terpotong saat digenerate.
        $this->travelTo('2026-12-01');
        app(BillingService::class)->generate($this->period(2026, 12));
        $december = Billing::latest('id')->first();
        $this->assertEquals(135000, $december->total_amount);
        $this->assertSame(CustomerCompensation::STATUS_APPLIED, $compensation->fresh()->status);
    }

    public function test_cancel_restores_unpaid_billing_but_is_blocked_after_billing_is_paid(): void
    {
        $this->travelTo('2026-11-15');
        $service = $this->activeService('2026-06-01');
        app(BillingService::class)->generate($this->period(2026, 11));
        [$compensation] = $this->downtime($service, '2026-11-10 08:00', '2026-11-12 08:00');
        app(CompensationService::class)->approve($compensation);

        app(CompensationService::class)->cancel($compensation->fresh(), 'Salah input');
        $this->assertEquals(150000, Billing::sole()->total_amount);
        $this->assertSame(CustomerCompensation::STATUS_CANCELLED, $compensation->fresh()->status);

        [$second] = $this->downtime($service, '2026-11-10 08:00', '2026-11-12 08:00');
        app(CompensationService::class)->approve($second);
        $this->post(route('billings.payments.store', Billing::sole()), ['amount' => 140000, 'payment_date' => '2026-11-15', 'payment_method' => 'cash']);

        $this->expectException(DomainException::class);
        app(CompensationService::class)->cancel($second->fresh(), 'Terlambat');
    }

    public function test_compensation_pages_render(): void
    {
        $this->travelTo('2026-11-15');
        $service = $this->activeService('2026-06-01');
        $this->downtime($service, '2026-11-10 08:00', '2026-11-12 08:00');

        $this->get(route('compensations.index'))->assertOk()->assertSee($service->service_number);
        $this->get(route('compensations.create', ['customer_service_id' => $service->id]))->assertOk();
        $this->get(route('compensations.show', CustomerCompensation::sole()))->assertOk()->assertSee('2 hari');
        $this->post(route('compensations.preview'), [
            'customer_service_id' => $service->id, 'method' => 'downtime',
            'downtime_start' => '2026-11-13 08:00', 'downtime_end' => '2026-11-13 20:00', 'reason' => 'x',
        ])->assertOk()->assertJsonPath('data.0.amount', 2500);
    }
}
