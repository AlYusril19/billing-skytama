<?php

namespace Tests\Feature;

use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\Customer;
use App\Models\CustomerRating;
use App\Models\CustomerService;
use App\Models\NetworkAction;
use App\Models\Payment;
use App\Models\User;
use App\Services\Customer\CustomerRatingService;
use App\Support\Permissions;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/**
 * Rating pelanggan semu 1–10: rumus, batas, command idempoten, arsip, API v1 & aksesnya.
 * "Hari ini" = 1 Des 2026 (WIB).
 */
class CustomerRatingTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    private const KEY = 'test-api-key-rating-0123456789';

    private User $user;

    private int $invoiceSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-01 03:00:00'); // 10:00 WIB
        $this->user = $this->makeUser();
        config(['services.billing_api.key' => self::KEY, 'services.billing_api.permissions' => '']);
    }

    // ── Helper data ─────────────────────────────────────────────────────────

    private function service(string $status, string $activation, float $price, ?Customer $customer = null): CustomerService
    {
        $service = $this->makeService($customer ?? $this->makeCustomer(), $this->user, $status);
        $service->updateQuietly(['activation_date' => $activation, 'monthly_price' => $price]);

        return $service->fresh();
    }

    private function billing(CustomerService $service, string $dueDate, string $status = 'unpaid', ?string $paidAt = null): Billing
    {
        $due = Carbon::parse($dueDate);
        $code = 'BP'.$due->format('Ym');
        $period = BillingPeriod::firstOrCreate(['code' => $code], [
            'month' => $due->month, 'year' => $due->year,
            'start_date' => $due->copy()->startOfMonth()->toDateString(),
            'end_date' => $due->copy()->endOfMonth()->toDateString(),
            'billing_date' => $due->copy()->startOfMonth()->toDateString(),
            'status' => 'generated', 'created_by' => $this->user->id, 'updated_by' => $this->user->id,
        ]);

        return Billing::create([
            'billing_period_id' => $period->id,
            'customer_id' => $service->customer_id,
            'customer_service_id' => $service->id,
            'invoice_number' => 'INV-RT-'.(++$this->invoiceSeq),
            'customer_name' => 'X', 'service_number' => $service->service_number, 'package_name' => 'Paket',
            'monthly_price' => $service->monthly_price, 'total_amount' => $service->monthly_price,
            'due_date' => $dueDate, 'status' => $status, 'paid_at' => $paidAt,
            'created_by' => $this->user->id, 'updated_by' => $this->user->id,
        ]);
    }

    private function pay(Billing $billing, string $date, string $method = 'transfer'): Payment
    {
        return Payment::create([
            'billing_id' => $billing->id, 'amount' => $billing->total_amount, 'payment_date' => $date,
            'payment_method' => $method, 'created_by' => $this->user->id,
        ]);
    }

    /** Pelanggan teladan: 25 bulan, paket termahal, selalu bayar sebelum jatuh tempo. */
    private function goodCustomer(): CustomerService
    {
        $service = $this->service('active', '2024-11-01', 300000);
        foreach (['2026-09-05', '2026-10-05', '2026-11-05'] as $due) {
            $paidDate = Carbon::parse($due)->subDays(2)->toDateString();
            $this->pay($this->billing($service, $due, 'paid', $paidDate.' 02:00:00'), $paidDate);
        }

        return $service;
    }

    /** Pelanggan bermasalah: baru 2 bulan, suspend, 2 tunggakan, terlambat 45 hari, ingkar janji, ditagih kolektif. */
    private function badCustomer(): CustomerService
    {
        $service = $this->service('suspended', '2026-10-01', 150000);
        $late = $this->billing($service, '2026-09-05', 'paid', '2026-10-20 03:00:00');
        $payment = $this->pay($late, '2026-10-20', 'cash');
        $this->billing($service, '2026-10-05');
        $this->billing($service, '2026-11-05');

        NetworkAction::create([
            'uuid' => (string) Str::uuid(), 'customer_service_id' => $service->id,
            'type' => NetworkAction::TYPE_SUSPEND, 'status' => NetworkAction::STATUS_SUCCEEDED, 'source' => 'suspension_review',
        ]);

        $assignment = DB::table('collection_assignments')->insertGetId([
            'billing_period_id' => $late->billing_period_id, 'customer_id' => $service->customer_id,
            'customer_service_id' => $service->id, 'collector_user_id' => $this->user->id, 'source' => 'individual',
            'assigned_at' => '2026-10-01 01:00:00', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('collection_visits')->insert([
            'assignment_id' => $assignment, 'collector_user_id' => $this->user->id, 'status' => 'unable',
            'visited_at' => '2026-10-25 03:00:00', 'promised_date' => '2026-11-01', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('collection_receipts')->insert([
            'assignment_id' => $assignment, 'billing_id' => $late->id, 'collector_user_id' => $this->user->id,
            'amount' => 150000, 'received_at' => '2026-10-20', 'status' => 'approved', 'payment_id' => $payment->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $service;
    }

    private function rate(): void
    {
        $this->artisan('customers:rate')->assertSuccessful();
    }

    private function api(): static
    {
        return $this->withHeaders(['X-API-Key' => self::KEY]);
    }

    private function bearerFor(User $user): array
    {
        config(['services.gudang.url' => 'http://gudang.test']);
        Http::fake(['http://gudang.test/api/auth/me' => function (Request $request) {
            preg_match('/token-(\d+)/', $request->header('Authorization')[0] ?? '', $m);
            $owner = User::find($m[1] ?? 0);

            return Http::response(['data' => ['id' => $owner?->master_user_id, 'status' => 'aktif', 'role' => $owner?->role]]);
        }]);

        return ['Authorization' => 'Bearer token-'.$user->id];
    }

    // ── Rumus ───────────────────────────────────────────────────────────────

    public function test_formula_is_bounded_between_one_and_ten(): void
    {
        $service = app(CustomerRatingService::class);
        $worst = ['avg_days_late' => 400.0, 'paid_count' => 5, 'overdue_count' => 9, 'tenure_months' => 0, 'monthly_price' => 0.0,
            'suspensions' => 7, 'currently_suspended' => true, 'promises' => 3, 'promises_kept' => 0, 'payments' => 4, 'collected_payments' => 4];
        $best = ['avg_days_late' => 0.0, 'paid_count' => 12, 'overdue_count' => 0, 'tenure_months' => 120, 'monthly_price' => 999999.0,
            'suspensions' => 0, 'currently_suspended' => false, 'promises' => 0, 'promises_kept' => 0, 'payments' => 12, 'collected_payments' => 0];

        $low = $service->score($worst, 300000);
        $high = $service->score($best, 300000);

        $this->assertSame(1, $low['score']);
        $this->assertSame(0.0, $low['score_raw']);
        $this->assertSame(10, $high['score']);
        $this->assertSame(100.0, $high['score_raw']);
        $this->assertEqualsCanonicalizing(array_keys(config('rating.weights')), array_keys($high['components']));
        foreach ($high['components'] as $component) {
            $this->assertGreaterThanOrEqual(0, $component['value']);
            $this->assertLessThanOrEqual(1, $component['value']);
        }
    }

    public function test_weights_come_from_config(): void
    {
        config(['rating.weights' => ['tenure' => 1, 'arrears' => 0, 'punctuality' => 0, 'package' => 0, 'suspension' => 0, 'promises' => 0, 'self_pay' => 0]]);
        $signals = ['avg_days_late' => 60.0, 'paid_count' => 1, 'overdue_count' => 5, 'tenure_months' => 12, 'monthly_price' => 0.0,
            'suspensions' => 3, 'currently_suspended' => true, 'promises' => 1, 'promises_kept' => 0, 'payments' => 1, 'collected_payments' => 1];

        $result = app(CustomerRatingService::class)->score($signals, 300000);

        // Hanya lama langganan yang dinilai: 12/24 = 0,5 → mentah 50 → 1 + round(4,5) = 6.
        $this->assertSame(50.0, $result['score_raw']);
        $this->assertSame(6, $result['score']);
    }

    public function test_command_scores_good_and_bad_customers_from_history(): void
    {
        $good = $this->goodCustomer();
        $bad = $this->badCustomer();
        $neutral = $this->service('active', '2026-11-20', 150000);

        $this->rate();

        $g = CustomerRating::where('customer_id', $good->customer_id)->firstOrFail();
        $this->assertSame(10, $g->score);
        $this->assertSame('high', $g->tier);
        $this->assertTrue($g->raffle_eligible);
        $this->assertSame(25, $g->tenure_months);
        $this->assertSame(0.0, (float) $g->components['punctuality']['detail']['avg_days_late']);
        $this->assertSame(config('rating.version'), $g->formula_version);

        $b = CustomerRating::where('customer_id', $bad->customer_id)->firstOrFail();
        $this->assertSame(2, $b->score);
        $this->assertSame('low', $b->tier);
        $this->assertFalse($b->raffle_eligible);
        $this->assertSame('suspended', $b->service_status);
        $this->assertSame(2, $b->overdue_count);
        $this->assertSame(300000.0, (float) $b->overdue_amount);
        $this->assertSame(45.0, (float) $b->components['punctuality']['detail']['avg_days_late']);
        $this->assertSame(['due' => 1, 'kept' => 0], $b->components['promises']['detail']);
        $this->assertSame(1, $b->components['self_pay']['detail']['collected_by_collector']);
        $this->assertSame(1, $b->components['suspension']['detail']['suspends']);

        // Tanpa riwayat: ketepatan bayar netral, belum layak undian (langganan < 3 bulan).
        $n = CustomerRating::where('customer_id', $neutral->customer_id)->firstOrFail();
        $this->assertSame((float) config('rating.punctuality_neutral'), (float) $n->components['punctuality']['value']);
        $this->assertFalse($n->raffle_eligible);

        // Rating tidak mengubah tagihan.
        $this->assertSame(2, Billing::where('customer_id', $bad->customer_id)->unpaid()->count());
        $this->assertSame(300000.0, (float) Billing::where('customer_id', $bad->customer_id)->unpaid()->sum('total_amount'));
    }

    public function test_promise_is_kept_when_paid_before_promised_date(): void
    {
        $bad = $this->badCustomer();
        $this->pay(Billing::where('customer_id', $bad->customer_id)->unpaid()->orderBy('due_date')->first(), '2026-10-30');

        $this->rate();

        $this->assertSame(['due' => 1, 'kept' => 1], CustomerRating::where('customer_id', $bad->customer_id)->value('components')['promises']['detail'] ?? null);
    }

    public function test_command_is_idempotent(): void
    {
        $this->goodCustomer();
        $this->badCustomer();

        $this->rate();
        $first = CustomerRating::orderBy('customer_id')->get(['customer_id', 'score', 'score_raw', 'components'])->toArray();
        $this->rate();
        $this->rate();

        $this->assertSame(2, CustomerRating::count());
        $this->assertSame($first, CustomerRating::orderBy('customer_id')->get(['customer_id', 'score', 'score_raw', 'components'])->toArray());
    }

    public function test_archived_prospect_and_terminated_customers_are_excluded(): void
    {
        $good = $this->goodCustomer();
        $this->service('pending', '2026-11-01', 150000);
        $this->service('terminated', '2025-01-01', 150000);
        $this->makeCustomer(['status' => 'prospect']);

        $this->rate();
        $this->assertSame([$good->customer_id], CustomerRating::pluck('customer_id')->all());

        // Diarsipkan setelah dinilai → baris dihapus pada perhitungan berikutnya.
        Customer::find($good->customer_id)->delete();
        $this->rate();
        $this->assertSame(0, CustomerRating::count());
    }

    public function test_single_customer_option_only_touches_that_customer(): void
    {
        $good = $this->goodCustomer();
        $bad = $this->badCustomer();

        $this->artisan('customers:rate', ['--customer' => [$good->customer_id]])->assertSuccessful();

        $this->assertSame([$good->customer_id], CustomerRating::pluck('customer_id')->all());
        $this->assertNull(CustomerRating::where('customer_id', $bad->customer_id)->first());
    }

    public function test_command_is_scheduled_daily(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('customers:rate')->assertSuccessful();
    }

    // ── API ─────────────────────────────────────────────────────────────────

    public function test_api_lists_by_priority_with_filters(): void
    {
        $good = $this->goodCustomer();
        $bad = $this->badCustomer();
        $this->rate();

        $this->api()->getJson('/api/v1/customer-ratings')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.customer_id', $good->customer_id)
            ->assertJsonPath('data.0.score', 10)
            ->assertJsonPath('data.0.tier', 'high')
            ->assertJsonPath('data.0.customer.customer_code', $good->customer->customer_code)
            ->assertJsonPath('data.0.service.service_number', $good->service_number)
            ->assertJsonPath('data.1.customer_id', $bad->customer_id)
            ->assertJsonMissingPath('data.0.components')
            ->assertJsonStructure(['data', 'links', 'meta']);

        $this->api()->getJson('/api/v1/customer-ratings?sort=score_asc')->assertJsonPath('data.0.customer_id', $bad->customer_id);
        $this->api()->getJson('/api/v1/customer-ratings?min_score=8')->assertJsonCount(1, 'data');
        $this->api()->getJson('/api/v1/customer-ratings?has_arrears=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.customer_id', $bad->customer_id);
        $this->api()->getJson('/api/v1/customer-ratings?service_status=suspended')->assertJsonCount(1, 'data');
        $this->api()->getJson('/api/v1/customer-ratings?customer_codes='.$bad->customer->customer_code)->assertJsonCount(1, 'data');
        $this->api()->getJson('/api/v1/customer-ratings?customer_ids='.$good->customer_id.','.$bad->customer_id.'&with_components=1')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.components.arrears.value', 1);
        $this->api()->getJson('/api/v1/customer-ratings?min_score=11')->assertUnprocessable();
    }

    public function test_api_raffle_candidates_and_single_rating(): void
    {
        $good = $this->goodCustomer();
        $bad = $this->badCustomer();
        $this->rate();

        $this->api()->getJson('/api/v1/customer-ratings/raffle-candidates')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.customer_id', $good->customer_id);
        // Pelanggan bertunggakan / suspend tidak pernah jadi kandidat walau skor minimum diturunkan.
        $this->api()->getJson('/api/v1/customer-ratings/raffle-candidates?min_score=1&min_tenure_months=0')
            ->assertJsonCount(1, 'data');

        $this->api()->getJson("/api/v1/customers/{$bad->customer->customer_code}/rating")
            ->assertOk()
            ->assertJsonPath('data.score', 2)
            ->assertJsonPath('data.components.arrears.detail.overdue_billings', 2);
        $this->api()->getJson("/api/v1/customers/{$good->customer_id}/rating")->assertOk()->assertJsonPath('data.score', 10);

        // Terarsip: tidak tampil walau barisnya belum dibersihkan command.
        Customer::find($good->customer_id)->delete();
        $this->api()->getJson("/api/v1/customers/{$good->customer_id}/rating")->assertNotFound();
        $this->api()->getJson('/api/v1/customer-ratings')->assertJsonCount(1, 'data');
        $this->api()->getJson('/api/v1/customer-ratings/raffle-candidates')->assertJsonCount(0, 'data');
    }

    public function test_api_access_requires_permission(): void
    {
        $this->goodCustomer();
        $this->rate();

        $this->getJson('/api/v1/customer-ratings')->assertUnauthorized();

        // X-API-Key: default *.view sudah mencakup; daftar eksplisit tanpa izin ini → 403.
        config(['services.billing_api.permissions' => 'customers.view']);
        $this->api()->getJson('/api/v1/customer-ratings')->assertForbidden();

        $this->assertTrue(Role::findByName(Permissions::ADMIN)->hasPermissionTo('customer-ratings.view'));
        $this->assertTrue(Role::findByName(Permissions::OPERATOR)->hasPermissionTo('customer-ratings.view'));
        $this->assertFalse(Role::findByName(Permissions::COLLECTOR)->hasPermissionTo('customer-ratings.view'));

        $this->flushHeaders();
        $operator = User::factory()->withBillingRole('operator')->create();
        $this->withHeaders($this->bearerFor($operator))->getJson('/api/v1/customer-ratings')->assertOk();

        $collector = User::factory()->withBillingRole('kolektif')->create();
        $this->withHeaders($this->bearerFor($collector))->getJson('/api/v1/customer-ratings')->assertForbidden();
    }
}
