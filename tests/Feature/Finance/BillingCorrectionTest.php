<?php

namespace Tests\Feature\Finance;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\BillingTakedownRequest;
use App\Models\CustomerService;
use App\Models\ServicePackage;
use App\Models\ServicePackageChange;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Billing\BillingService;
use App\Services\BillingPeriod\BillingPeriodService;
use App\Services\Configuration\ConfigurationService;
use App\Services\CustomerService\CustomerServiceService;
use App\Services\CustomerService\PackageChangeService;
use App\Services\Deposit\DepositService;
use App\Services\Payment\PaymentService;
use App\Support\Permissions;
use Carbon\Carbon;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\Feature\Concerns\FakesGudang;
use Tests\TestCase;

/**
 * Take down & koreksi tagihan pelanggan biasa yang salah input layanan: cukup admin, tanpa persetujuan.
 * Tanggal tagih 5, prorata aktif, layanan aktif 26 Nov 2026 Rp150.000 → Nov 45.000 (9/30 hari), Des 150.000.
 */
class BillingCorrectionTest extends TestCase
{
    use CreatesBillingData, FakesGudang, RefreshDatabase;

    private User $admin;

    private CustomerService $service;

    private ServicePackage $cheap;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeGudang();
        $this->seed(ConfigurationSeeder::class);
        app(ConfigurationService::class)->set('billing_day', '5');
        app(ConfigurationService::class)->set('prorate_enabled', '1');

        $this->admin = User::factory()->withBillingRole(Permissions::ADMIN)->create(['name' => 'Admin Kantor']);
        $this->cheap = $this->makePackage();
        $this->cheap->update(['name' => 'Paket Hemat', 'monthly_price' => 100000]);

        $this->travelTo(Carbon::parse('2026-11-26 09:00'));
        $this->actingAs($this->admin);
        $this->service = app(CustomerServiceService::class)->create([
            'customer_id' => $this->makeCustomer()->id, 'service_package_id' => $this->makePackage()->id,
            'activation_date' => '2026-11-26', 'billing_start_date' => '2026-11-26', 'billing_day' => 5,
            'billing_term' => 'prepaid', 'monthly_price' => 150000, 'status' => 'active',
        ]);
        $this->generate(2026, 12);
        $this->travelTo(Carbon::parse('2026-12-06 09:00'));
    }

    private function generate(int $year, int $month): void
    {
        app(BillingService::class)->generate(app(BillingPeriodService::class)->findOrCreateFor(Carbon::create($year, $month, 1)), $this->admin->id);
    }

    private function bill(int $month, int $year = 2026): ?Billing
    {
        return Billing::whereHas('billingPeriod', fn ($q) => $q->where('month', $month)->where('year', $year))->first();
    }

    private function input(array $override = []): array
    {
        $service = $this->service->fresh();

        return array_merge([
            'action' => 'correct', 'reason' => 'Salah input layanan', 'service_package_id' => $service->service_package_id,
            'monthly_price' => (float) $service->monthly_price, 'activation_date' => $service->activation_date->toDateString(),
            'billing_term' => $service->billing_term,
        ], $override);
    }

    private function correct(Billing $billing, array $override = [])
    {
        return $this->post(route('billings.correction.store', $billing), $this->input($override));
    }

    /** Pelanggan digratiskan: tagihan Rp 0 langsung lunas, tetapi salah input harga 0 tetap bisa dibetulkan. */
    public function test_free_bill_is_paid_immediately_and_can_still_be_corrected(): void
    {
        $this->service->update(['monthly_price' => 0]);
        $this->travelTo(Carbon::parse('2027-01-06 09:00'));
        $this->generate(2027, 1);
        $free = $this->bill(1, 2027);

        $this->assertEquals(0, $free->total_amount);
        $this->assertSame('paid', $free->status);
        $this->assertNotNull($free->paid_at);
        $this->assertTrue($free->isFree());
        $this->assertFalse(Billing::query()->unpaid()->whereKey($free->id)->exists());
        $this->assertSame('unpaid', $this->bill(12)->status); // tagihan berbayar tidak ikut lunas

        $this->get(route('billings.show', $free))->assertOk()->assertSee(route('billings.correction', $free), false)
            ->assertDontSee(route('billings.payments.create', $free), false);

        // Ternyata salah input: harga dibetulkan → tagihan terbuka lagi dengan nominal yang benar.
        $this->correct($free, ['monthly_price' => 150000])->assertSessionHas('success');
        $free->refresh();
        $this->assertEquals(150000, $free->total_amount);
        $this->assertSame('unpaid', $free->status);
        $this->assertNull($free->paid_at);
    }

    public function test_free_bill_can_be_taken_down_and_old_free_bills_are_fixed_by_migration(): void
    {
        [$nov, $dec] = [$this->bill(11), $this->bill(12)];
        DB::table('billings')->where('id', $dec->id)->update(['total_amount' => 0, 'subscription_amount' => 0]);

        (require database_path('migrations/2026_12_30_110000_mark_zero_billings_paid.php'))->up();

        $this->assertSame('unpaid', $nov->fresh()->status);
        $dec->refresh();
        $this->assertSame('paid', $dec->status);
        $this->assertEquals($dec->created_at, $dec->paid_at);

        $this->post(route('billings.correction.store', $dec), ['action' => 'cancel', 'reason' => 'Tidak perlu ditagih'])->assertSessionHas('success');
        $this->assertSame('cancelled', $dec->fresh()->status);
        $this->assertNull($dec->fresh()->paid_at);
    }

    public function test_admin_corrects_cheaper_package_and_reissues_bills_with_same_numbers(): void
    {
        [$nov, $dec] = [$this->bill(11), $this->bill(12)];
        $this->assertEquals([45000, 150000], [$nov->total_amount, $dec->total_amount]);
        $input = ['service_package_id' => $this->cheap->id, 'monthly_price' => ''];

        $this->get(route('billings.show', $nov))->assertSee(route('billings.correction', $nov), false);
        $this->get(route('billings.correction', $nov))->assertOk()->assertSee('Betulkan layanan')->assertSee('Paket Hemat');

        // Pratinjau memakai perhitungan yang sama tetapi tidak menyimpan apa pun.
        $this->postJson(route('billings.correction.preview', $nov), $this->input($input + ['reason' => '']))->assertOk()
            ->assertJsonPath('data.total_before', 195000)->assertJsonPath('data.total_after', 130000)->assertJsonCount(2, 'data.items');
        $this->assertEquals(150000, $this->service->fresh()->monthly_price);
        $this->assertEquals(45000, $nov->fresh()->total_amount);

        $this->correct($nov, $input)->assertRedirect(route('billings.show', $nov))->assertSessionHas('success');

        $this->assertSame($this->cheap->id, $this->service->fresh()->service_package_id);
        foreach ([[$nov, 30000], [$dec, 100000]] as [$old, $amount]) {
            $new = $old->fresh();
            $this->assertEquals($amount, $new->total_amount);
            $this->assertSame([$old->invoice_number, 'unpaid', 'Paket Hemat', $old->due_date->toDateString()],
                [$new->invoice_number, $new->status, $new->package_name, $new->due_date->toDateString()]);
        }
        $this->assertSame(2, Billing::count());
        $this->assertTrue(AuditLog::where('event', 'billing.corrected')->exists());

        $this->generate(2027, 1);
        $this->assertEquals(100000, $this->bill(1, 2027)->total_amount);
    }

    public function test_activation_date_correction_reprorates_and_bills_missed_cycle(): void
    {
        $this->correct($this->bill(11), ['activation_date' => '2026-11-16'])->assertSessionHas('success');
        $this->assertEquals(95000, $this->bill(11)->total_amount); // 16 Nov–4 Des = 19/30 hari

        // Maju ke siklus sebelumnya: tagihan Oktober yang terlewat ikut terbit, November menjadi penuh.
        $this->correct($this->bill(11), ['activation_date' => '2026-10-20'])->assertSessionHas('success');
        $this->assertEquals(77419, $this->bill(10)->total_amount); // 20 Okt–4 Nov = 16/31 hari
        $this->assertEquals([150000, 150000], [$this->bill(11)->total_amount, $this->bill(12)->total_amount]);
        $this->assertSame('2026-10-20', $this->service->fresh()->billing_start_date->toDateString());

        // Sudah ada tagihan yang lebih lama: siklus tidak boleh digeser dari tagihan ini; salah ketik tahun ditolak.
        $this->correct($this->bill(12), ['activation_date' => '2026-12-05'])->assertSessionHas('error');
        $this->correct($this->bill(10), ['activation_date' => '2025-10-20'])->assertSessionHas('error');
        $this->assertSame(3, Billing::count());
    }

    public function test_billing_term_correction_moves_usage_and_can_be_reverted(): void
    {
        // Bayar di akhir: tagihan November (pemakaian Oktober) tidak punya hari layanan, Desember menagih 26 Nov–4 Des.
        $this->correct($this->bill(11), ['billing_term' => 'postpaid'])->assertSessionHas('success');
        $this->assertSame('cancelled', $this->bill(11)->status);
        $this->assertEquals(45000, $this->bill(12)->total_amount);
        $this->assertSame('postpaid', $this->bill(12)->billing_term);

        $this->correct($this->bill(12), ['billing_term' => 'prepaid'])->assertSessionHas('success');
        $this->assertSame(['unpaid', 'unpaid'], [$this->bill(11)->status, $this->bill(12)->status]);
        $this->assertEquals([45000, 150000], [$this->bill(11)->total_amount, $this->bill(12)->total_amount]);
    }

    public function test_wrong_package_change_is_replaced_for_current_and_next_bills(): void
    {
        app(PackageChangeService::class)->change($this->service->fresh(), [
            'service_package_id' => $this->service->service_package_id, 'monthly_price' => 300000, 'effective_date' => '2026-12-06',
        ], $this->admin->id);
        $this->assertGreaterThan(150000, $this->bill(12)->total_amount);

        $this->correct($this->bill(12), ['monthly_price' => 120000])->assertSessionHas('success');
        $this->assertEquals([45000, 120000], [$this->bill(11)->total_amount, $this->bill(12)->total_amount]); // tagihan lama tetap
        $this->assertEmpty($this->bill(12)->priceChangePieces());
        $this->assertSame(['cancelled', 'applied'], ServicePackageChange::orderBy('id')->pluck('status')->all());

        $this->generate(2027, 1);
        $this->assertEquals(120000, $this->bill(1, 2027)->total_amount);
    }

    public function test_bill_can_be_cancelled_only_and_reissued_later(): void
    {
        $dec = $this->bill(12);
        $this->correct($dec, ['action' => 'cancel', 'reason' => ''])->assertSessionHasErrors('reason');
        $this->correct($dec, ['action' => 'cancel'])->assertSessionHas('success');
        $this->assertSame('cancelled', $dec->fresh()->status);
        $this->assertSame('unpaid', $this->bill(11)->status);
        $this->assertEquals(150000, $this->service->fresh()->monthly_price);
        $this->get(route('billings.show', $dec))->assertSee('Salah input layanan')->assertSee('Terbitkan Ulang');
        $this->generate(2026, 12);
        $this->assertSame('cancelled', $dec->fresh()->status); // generate ulang tidak menagihnya lagi
        $this->correct($dec, ['action' => 'cancel'])->assertSessionHas('error');

        // Diterbitkan ulang: saldo deposit langsung dipakai seperti tagihan baru.
        $this->correct($this->bill(11), ['action' => 'cancel'])->assertSessionHas('success'); // tanpa tunggakan, saldo boleh diisi
        app(DepositService::class)->record($this->service->customer, ['amount' => 50000, 'deposit_date' => '2026-12-06', 'payment_method' => 'cash'], $this->admin->id);
        $this->correct($dec)->assertSessionHas('success');
        $this->assertSame('unpaid', $dec->fresh()->status);
        $this->assertEquals(100000, $dec->fresh()->outstandingAmount());
        $this->assertArrayNotHasKey('takedown', $dec->fresh()->prorate_snapshot);
    }

    public function test_paid_closed_and_unauthorized_corrections_are_refused(): void
    {
        [$nov, $dec] = [$this->bill(11), $this->bill(12)];
        $cashier = User::factory()->withBillingRole(Permissions::CASHIER)->create();
        $this->actingAs($cashier)->get(route('billings.correction', $nov))->assertForbidden();
        $this->actingAs($cashier)->post(route('billings.correction.store', $nov), $this->input(['action' => 'cancel']))->assertForbidden();
        $this->actingAs($this->admin);

        $this->correct($nov)->assertSessionHas('error'); // data sama, tidak ada koreksi

        // Tagihan sesudahnya sudah dibayar sebagian: koreksi ditolak utuh, layanan tidak berubah.
        app(PaymentService::class)->record($dec, ['amount' => 50000, 'payment_date' => '2026-12-06', 'payment_method' => 'cash'], $this->admin->id);
        $this->correct($nov, ['service_package_id' => $this->cheap->id, 'monthly_price' => 100000])->assertSessionHas('error');
        $this->correct($dec, ['action' => 'cancel'])->assertSessionHas('error');
        $this->get(route('billings.correction', $dec))->assertOk()->assertSee('sudah ada pembayaran');
        $this->assertEquals([150000, 45000], [$this->service->fresh()->monthly_price, $nov->fresh()->total_amount]);

        BillingPeriod::whereKey($nov->billing_period_id)->update(['status' => 'closed']);
        $this->correct($nov, ['action' => 'cancel'])->assertSessionHas('error');
        $this->assertSame('unpaid', $nov->fresh()->status);
    }

    public function test_operator_requests_takedown_and_admin_approves(): void
    {
        $dec = $this->bill(12);
        $operator = User::factory()->withBillingRole(Permissions::OPERATOR)->create(['name' => 'Opi']);
        $other = User::factory()->withBillingRole(Permissions::OPERATOR)->create();

        $this->actingAs($operator)->get(route('billings.show', $dec))->assertOk()->assertSee('Ajukan Take Down');
        $this->get(route('billings.correction', $dec))->assertOk()->assertSee('belum berubah');
        $this->correct($dec, ['action' => 'cancel', 'reason' => ''])->assertSessionHasErrors('reason');
        $this->correct($dec, ['action' => 'cancel'])->assertRedirect(route('billings.show', $dec))->assertSessionHas('success');

        // Diajukan saja: tagihan belum berubah, tidak bisa dobel, operator tidak bisa menyetujui.
        $request = BillingTakedownRequest::sole();
        $this->assertSame(['pending', 'unpaid'], [$request->status, $dec->fresh()->status]);
        $this->assertEquals([150000, 0], [$request->total_before, $request->total_after]);
        $this->correct($dec, ['action' => 'cancel'])->assertSessionHas('error');
        $this->get(route('billings.show', $dec))->assertDontSee('Ajukan Take Down')->assertSee('menunggu persetujuan admin');
        $this->post(route('billing-takedowns.approve', $request), ['expected_after' => 0])->assertForbidden();
        $this->post(route('billing-takedowns.reject', $request), ['decision_note' => 'coba'])->assertForbidden();
        $this->get(route('billing-takedowns.index'))->assertOk()->assertSee($dec->invoice_number);
        $this->actingAs($other)->get(route('billing-takedowns.index'))->assertOk()->assertDontSee($dec->invoice_number);

        $this->assertTrue(UserNotification::where('user_id', $this->admin->id)->where('subject_type', BillingTakedownRequest::class)->exists());
        $this->actingAs($this->admin)->getJson(route('live.summary'))->assertJsonPath('items.billing_takedowns.count', 1);
        $this->get(route('billing-takedowns.index'))->assertOk()->assertSee('Opi')->assertSee('Salah input layanan')->assertSee('dibatalkan');
        $this->post(route('billing-takedowns.approve', $request), ['expected_after' => 0])->assertSessionHas('success');

        $this->assertSame(['approved', $this->admin->id], [$request->fresh()->status, $request->fresh()->decided_by]);
        $this->assertSame('cancelled', $dec->fresh()->status);
        $this->assertStringContainsString('diajukan Opi', $dec->fresh()->prorate_snapshot['takedown']['reason']);
        $this->assertTrue(UserNotification::where('user_id', $operator->id)->where('title', 'like', '%disetujui%')->exists());
        $this->post(route('billing-takedowns.approve', $request), ['expected_after' => 0])->assertSessionHas('error');
        $this->actingAs($operator)->get(route('billings.correction', $dec))->assertOk()->assertSee('Hubungi admin');
    }

    public function test_requested_correction_runs_with_latest_data_and_can_be_rejected(): void
    {
        [$nov, $dec] = [$this->bill(11), $this->bill(12)];
        $operator = User::factory()->withBillingRole(Permissions::OPERATOR)->create();
        $this->actingAs($operator);
        $this->correct($nov, ['service_package_id' => $this->cheap->id, 'monthly_price' => ''])->assertSessionHas('success');
        $request = BillingTakedownRequest::sole();
        $this->assertEquals([195000, 130000], [$request->total_before, $request->total_after]);
        $this->assertEquals(150000, $this->service->fresh()->monthly_price);

        // Angka yang dilihat admin sudah basi: tidak dijalankan.
        $this->actingAs($this->admin)->post(route('billing-takedowns.approve', $request), ['expected_after' => 120000])->assertSessionHas('error');
        $this->assertSame('pending', $request->fresh()->status);
        $this->get(route('billing-takedowns.index'))->assertOk()->assertSee('Paket Hemat')->assertSee('value="130000"', false);
        $this->post(route('billing-takedowns.approve', $request), ['expected_after' => 130000])->assertSessionHas('success');
        $this->assertEquals([30000, 100000], [$nov->fresh()->total_amount, $dec->fresh()->total_amount]);

        // Dibayar setelah diajukan: tidak bisa disetujui, hanya ditolak dengan alasan.
        $this->actingAs($operator);
        $this->correct($dec, ['action' => 'cancel'])->assertSessionHas('success');
        $second = BillingTakedownRequest::latest('id')->first();
        app(PaymentService::class)->record($dec->fresh(), ['amount' => 50000, 'payment_date' => '2026-12-06', 'payment_method' => 'cash'], $this->admin->id);
        $this->actingAs($this->admin)->get(route('billing-takedowns.index'))->assertOk()->assertSee('sudah ada pembayaran');
        $this->post(route('billing-takedowns.approve', $second), ['expected_after' => 0])->assertSessionHas('error');
        $this->post(route('billing-takedowns.reject', $second), [])->assertSessionHasErrors('decision_note');
        $this->post(route('billing-takedowns.reject', $second), ['decision_note' => 'Sudah dibayar'])->assertSessionHas('success');
        $this->assertSame(['rejected', 'unpaid'], [$second->fresh()->status, $dec->fresh()->status]);
        $this->actingAs($operator)->get(route('billing-takedowns.index', ['status' => 'rejected']))->assertSee('Sudah dibayar');
    }

    public function test_deleted_service_bill_can_only_be_cancelled(): void
    {
        $nov = $this->bill(11);
        $input = $this->input();
        app(CustomerServiceService::class)->delete($this->service->fresh());

        $this->get(route('billings.correction', $nov))->assertOk()->assertSee('hanya bisa dibatalkan');
        $this->post(route('billings.correction.store', $nov), $input)->assertSessionHas('error');
        $this->post(route('billings.correction.store', $nov), ['action' => 'cancel'] + $input)->assertSessionHas('success');
        $this->assertSame('cancelled', $nov->fresh()->status);
    }
}
