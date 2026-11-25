<?php

namespace Tests\Feature;

use App\Models\Billing;
use App\Models\CustomerService;
use App\Services\Billing\BillingService;
use App\Services\Billing\BillingStatsService;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/**
 * Ringkasan billing berbasis SQL harus sama persis dengan perhitungan lama
 * di PHP (Billing::outstandingAmount / isOverdue / daysPastDue).
 */
class BillingStatsTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    /** Hari lewat jatuh tempo per layanan (negatif = belum jatuh tempo). */
    private const DAYS = [-5, 0, 1, 7, 8, 30, 31, 60, 61, 90, 15, 16, 20, 25];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ConfigurationSeeder::class);
        DB::table('configurations')->where('key', 'suspend_after_days')->update(['value' => '15']);

        $user = $this->makeUser();
        $this->actingAs($user);

        $services = collect(self::DAYS)->map(fn () => $this->makeService($this->makeCustomer(), $user));
        app(BillingService::class)->generate($this->makePeriod($user), $user->id);

        foreach ($services as $i => $service) {
            $billing = Billing::where('customer_service_id', $service->id)->sole();
            $billing->forceFill(['due_date' => today()->subDays(self::DAYS[$i])])->save();

            match ($i) {
                2, 5 => $billing->payments()->create(['amount' => 50000, 'payment_date' => today(), 'created_by' => $user->id]),
                3 => $billing->forceFill(['status' => Billing::STATUS_PAID, 'paid_at' => now()])->save(),
                4 => $billing->forceFill(['status' => Billing::STATUS_CANCELLED])->save(),
                // lunas lewat pembayaran penuh tetapi status belum diperbarui → sisa 0, bukan kandidat
                9 => $billing->payments()->create(['amount' => 150000, 'payment_date' => today(), 'created_by' => $user->id]),
                default => null,
            };
        }

        // Toleransi masih berlaku & customer diarsipkan → bukan kandidat suspend.
        $services[10]->update(['suspension_tolerance_until' => today()->addDays(3)]);
        $services[11]->customer->delete();
        // Toleransi sudah lewat → kandidat lagi.
        $services[12]->update(['suspension_tolerance_until' => today()->subDay()]);
    }

    public function test_summary_matches_model_calculation(): void
    {
        $billings = Billing::query()->withSum('payments', 'amount')->get();
        $billable = $billings->where('status', '!=', Billing::STATUS_CANCELLED);
        $overdue = $billable->filter->isOverdue();

        $summary = app(BillingStatsService::class)->summary(Billing::query());

        $this->assertSame($billable->count(), $summary['count']);
        $this->assertEquals((float) $billable->sum('total_amount'), $summary['amount']);
        $this->assertEquals($billable->sum(fn ($b) => $b->paidAmount()), $summary['paid']);
        $this->assertEquals($billings->sum(fn ($b) => $b->outstandingAmount()), $summary['outstanding']);
        $this->assertSame($overdue->count(), $summary['overdue_count']);
        $this->assertEquals($overdue->sum(fn ($b) => $b->outstandingAmount()), $summary['overdue_amount']);
        $this->assertSame(1, $summary['paid_count']);
        $this->assertSame(1, $summary['cancelled_count']);
    }

    public function test_aging_buckets_match_days_past_due(): void
    {
        $expected = array_fill_keys(array_keys(BillingStatsService::AGING_BUCKETS), ['count' => 0, 'amount' => 0.0]);

        foreach (Billing::query()->unpaid()->withSum('payments', 'amount')->get() as $billing) {
            if ($billing->outstandingAmount() <= 0) {
                continue;
            }
            $bucket = BillingStatsService::bucketFor($billing->daysPastDue());
            $expected[$bucket]['count']++;
            $expected[$bucket]['amount'] += $billing->outstandingAmount();
        }

        $aging = app(BillingStatsService::class)->aging(Billing::query()->unpaid());

        foreach ($expected as $key => $values) {
            $this->assertSame($values['count'], $aging[$key]['count'], "jumlah {$key}");
            $this->assertEquals($values['amount'], $aging[$key]['amount'], "nominal {$key}");
        }

        // Batas kelompok: 0 hari = belum jatuh tempo, 7 → 1–7, 8 → 8–30, 60 → 31–60, 61 → >60.
        $this->assertSame(2, $aging['current']['count']);
        $this->assertSame(1, $aging['1_7']['count']); // hari 1 (hari 7 sudah lunas)
        $this->assertSame(2, $aging['31_60']['count']); // hari 31 & 60
        $this->assertSame(1, $aging['over_60']['count']); // hari 61 (hari 90 sudah dibayar penuh)

        // Daftar per kelompok sama dengan hitungan.
        foreach (array_keys($expected) as $key) {
            $stats = app(BillingStatsService::class);
            $listed = $stats->whereAgingBucket($stats->outstandingList(Billing::query()->unpaid()), $key)->count();
            $this->assertSame($expected[$key]['count'], $listed, "daftar {$key}");
        }
    }

    public function test_suspension_candidates_follow_previous_rules(): void
    {
        $candidates = app(BillingService::class)->getSuspensionCandidates();

        // Rumus lama: layanan aktif, customer tidak diarsipkan, tanpa toleransi aktif,
        // tagihan unpaid bersisa yang lewat >= 15 hari.
        $expected = CustomerService::query()
            ->where('status', 'active')
            ->whereHas('customer')
            ->get()
            ->filter(fn ($service) => ! ($service->suspension_tolerance_until && $service->suspension_tolerance_until->isFuture()))
            ->filter(fn ($service) => $service->billings()->unpaid()->withSum('payments', 'amount')->get()
                ->contains(fn ($b) => $b->outstandingAmount() > 0 && $b->isOverdue() && $b->daysPastDue() >= 15))
            ->pluck('id')
            ->sort()
            ->values()
            ->all();

        $this->assertSame($expected, $candidates->pluck('id')->sort()->values()->all());
        $this->assertNotEmpty($expected);
        $this->assertSame(count($expected), app(BillingStatsService::class)->countSuspensionCandidates(15));

        $first = $candidates->first();
        $this->assertSame($first->suspension_billing->daysPastDue(), $first->suspension_days_overdue);
        $this->assertGreaterThan(0, $first->suspension_outstanding);
    }

    public function test_report_pages_render_with_sql_summaries(): void
    {
        $this->get(route('billings.dashboard'))->assertOk();
        $this->get(route('billings.report'))->assertOk();
        $this->get(route('billings.receivables'))->assertOk();
        $this->get(route('billings.receivable-aging', ['bucket' => '8_30']))
            ->assertOk()
            ->assertViewHas('billings', fn ($page) => $page->total() === 5); // hari 15, 16, 20, 25, 30 (hari 8 dibatalkan)
        $this->get(route('billings.suspension-review'))->assertOk();
    }
}
