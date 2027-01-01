<?php

namespace Tests\Feature\Finance;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\CustomerDeposit;
use App\Models\CustomerService;
use App\Models\ManualBillingRequest;
use App\Models\NotificationLog;
use App\Models\Payment;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Billing\BillingService;
use App\Services\Billing\ManualBillingWindow;
use App\Services\Billing\PaymentMatrixService;
use App\Services\Deposit\DepositService;
use App\Services\Payment\PaymentService;
use App\Support\Permissions;
use Carbon\Carbon;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\Feature\Concerns\FakesGudang;
use Tests\TestCase;

/** Tagihan manual masa migrasi: hari ini 10 Des 2026, dibuka s/d 31 Des 2026 untuk tagihan s/d November 2026. */
class ManualBillingTest extends TestCase
{
    use CreatesBillingData, FakesGudang, RefreshDatabase;

    private User $admin;

    private User $owner;

    private CustomerService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeGudang();
        $this->seed(ConfigurationSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-10 09:00'));

        $this->admin = User::factory()->withBillingRole(Permissions::ADMIN)->create(['name' => 'Admin Kantor']);
        $this->owner = User::factory()->withBillingRole(Permissions::SUPERADMIN)->create(['name' => 'Bu Owner']);
        $this->service = $this->makeService($this->makeCustomer(['name' => 'Pak Migrasi']), $this->admin);
        $this->open();
        $this->actingAs($this->admin);
    }

    private function open(string $until = '2026-12-31', string $max = '2026-11'): void
    {
        app(ManualBillingWindow::class)->save(['enabled' => true, 'submit_until' => $until, 'max_month' => $max]);
    }

    /** Tagihan hasil sistem yang salah nominalnya. */
    private function wrongBill(int $month, float $amount, string $periodStatus = 'draft'): Billing
    {
        $period = BillingPeriod::create([
            'code' => sprintf('BP2026%02d', $month), 'month' => $month, 'year' => 2026,
            'start_date' => sprintf('2026-%02d-01', $month), 'end_date' => sprintf('2026-%02d-28', $month),
            'billing_date' => sprintf('2026-%02d-05', $month), 'status' => $periodStatus,
        ]);

        return Billing::create([
            'billing_period_id' => $period->id, 'customer_id' => $this->service->customer_id, 'customer_service_id' => $this->service->id,
            'invoice_number' => sprintf('INV26%02d00001', $month), 'customer_name' => 'Pak Migrasi', 'service_number' => $this->service->service_number,
            'package_name' => 'Paket', 'monthly_price' => $amount, 'subscription_amount' => $amount, 'total_amount' => $amount,
            'due_date' => sprintf('2026-%02d-05', $month), 'status' => 'unpaid',
        ]);
    }

    private function pay(Billing $billing, float $amount): void
    {
        app(PaymentService::class)->record($billing->fresh(), ['amount' => $amount, 'payment_date' => '2026-12-01', 'payment_method' => 'cash'], $this->admin->id);
    }

    private function row(string $month, array $data = []): array
    {
        return $data + ['selected' => 1, 'service_id' => $this->service->id, 'month' => $month, 'action' => 'set', 'amount' => 40000, 'paid_before' => 0, 'due_date' => $month.'-05'];
    }

    private function submit(array $rows, array $data = []): TestResponse
    {
        return $this->post(route('manual-billings.store', $this->service->customer), $data + ['items' => $rows, 'reason' => 'Salah input waktu migrasi']);
    }

    public function test_yearly_recap_follows_the_manual_months(): void
    {
        $aug = $this->wrongBill(8, 120000);
        $this->pay($aug, 120000);
        $this->actingAs($this->owner)->submit([
            $this->row('2026-08'), // 120rb → 40rb, kelebihan 80rb ke saldo
            $this->row('2026-09', ['amount' => 120000, 'paid_before' => 120000]),
            $this->row('2026-10', ['amount' => 120000, 'paid_before' => 50000]),
            $this->row('2026-11', ['amount' => 80000]),
        ], ['excess_to_deposit' => 1])->assertSessionHas('success');
        app(DepositService::class)->autoAllocate($this->billOf(11), $this->owner->id);

        $matrix = app(PaymentMatrixService::class)->build(2026);
        $cells = $matrix['rows']->sole()['cells'];
        $this->assertSame(['paid', 'paid', 'partial', 'deposit'], array_column([$cells[8], $cells[9], $cells[10], $cells[11]], 'state'));
        $this->assertEquals([40000, 120000, 50000, 0], array_column([$cells[8], $cells[9], $cells[10], $cells[11]], 'cash'));
        $this->assertEquals([0, 0, 0, 80000], array_column([$cells[8], $cells[9], $cells[10], $cells[11]], 'deposit'));
        $this->assertEquals([0, 0, 70000, 0], array_column([$cells[8], $cells[9], $cells[10], $cells[11]], 'outstanding'));
        $this->assertEquals([40000, 120000, 50000, 80000], array_map(fn ($m) => $matrix['totals'][$m]['received'], [8, 9, 10, 11]));
        $this->get(route('billings.payment-matrix', ['year' => 2026]))->assertOk()->assertSee('sebelum migrasi Rp120.000');
        $this->get(route('billings.payment-matrix.export', ['year' => 2026]))->assertOk();
    }

    public function test_admin_requests_and_owner_approves_several_months_at_once(): void
    {
        $aug = $this->wrongBill(8, 120000, 'closed');
        $this->get(route('manual-billings.customer', $this->service->customer))->assertOk()->assertSee('Agustus 2026')->assertSee('Rp 120.000')->assertDontSee('Desember 2026');
        $this->submit([
            'a' => $this->row('2026-08'),
            'b' => $this->row('2026-09', ['amount' => 120000, 'paid_before' => 120000]),
            'c' => $this->row('2026-10', ['amount' => 120000, 'paid_before' => 50000]),
            'd' => ['month' => '2026-07', 'service_id' => $this->service->id], // tidak dicentang
        ])->assertRedirect(route('manual-billings.index'))->assertSessionHas('success');

        // Belum ada yang berubah; admin tidak bisa menyetujui atau mengirim dua kali.
        $request = ManualBillingRequest::sole();
        $this->assertCount(3, $request->items);
        $this->assertEquals([120000, 110000], [$request->total_before, $request->total_after]);
        $this->assertEquals(120000, $aug->fresh()->total_amount);
        $this->assertSame(1, Billing::count());
        $this->submit([$this->row('2026-08')])->assertSessionHas('error');
        $this->post(route('manual-billings.approve', $request))->assertForbidden();
        $this->put(route('manual-billings.settings'), [])->assertForbidden();
        $this->get(route('manual-billings.index'))->assertOk()->assertSee('Pak Migrasi')->assertDontSee('Simpan batas');
        $this->assertTrue(UserNotification::where('user_id', $this->owner->id)->where('subject_type', ManualBillingRequest::class)->exists());

        $this->actingAs($this->owner)->getJson(route('live.summary'))->assertJsonPath('items.manual_billings.count', 1);
        $this->get(route('manual-billings.index'))->assertOk()->assertSee('Salah input waktu migrasi')->assertSee('Setujui');
        $this->post(route('manual-billings.approve', $request))->assertSessionHas('success');

        $aug->refresh();
        $this->assertSame(['INV260800001', 'unpaid', true], [$aug->invoice_number, $aug->status, $aug->isManual()]);
        $this->assertEquals(40000, $aug->total_amount);
        $this->assertEquals(120000, $aug->prorate_snapshot['previous'][0]['total']);
        $sep = $this->billOf(9);
        $this->assertSame(['paid', '2026-09-05'], [$sep->status, $sep->paid_at->toDateString()]);
        $this->assertEquals([0, 120000], [$sep->total_amount, $sep->openingInfo()['paid_before_cutover']]);
        $this->assertStringStartsWith('MIG2609', $sep->invoice_number);
        $this->assertEquals(70000, $this->billOf(10)->outstandingAmount());

        // Uang sebelum migrasi tidak masuk pembayaran, tidak ada WhatsApp, bulan lama baru tidak bisa di-generate.
        $this->assertSame([0, 0], [Payment::count(), NotificationLog::count()]);
        $this->assertSame('closed', $sep->billingPeriod->status);
        $this->assertSame(3, AuditLog::where('event', 'billing.manual_applied')->count());
        $this->assertTrue(UserNotification::where('user_id', $this->admin->id)->where('title', 'like', '%disetujui%')->exists());
        $this->post(route('manual-billings.approve', $request))->assertSessionHas('error');

        $this->get(route('billings.show', $this->billOf(10)))->assertOk()->assertSee('Tagihan manual (migrasi)')->assertSee('Dibayar sebelum migrasi');
        $this->get(route('billings.invoice', $this->billOf(10)))->assertOk()->assertSee('sudah dibayar Rp 50.000');
        $this->get(route('billings.index'))->assertOk()->assertSee('Manual');
    }

    private function billOf(int $month): Billing
    {
        return Billing::whereHas('billingPeriod', fn ($q) => $q->where('month', $month)->where('year', 2026))->sole();
    }

    public function test_paid_bill_can_be_raised_or_lowered_without_touching_payments(): void
    {
        $aug = $this->wrongBill(8, 40000);
        $oct = $this->wrongBill(10, 120000);
        $this->pay($aug, 40000);
        $this->pay($oct, 120000);
        $this->assertSame('paid', $aug->fresh()->status);

        // Turun di bawah pembayaran: ditolak kecuali kelebihannya sengaja masuk saldo.
        $this->submit([$this->row('2026-10')])->assertSessionHas('error');
        $this->submit([$this->row('2026-10', ['action' => 'cancel'])])->assertSessionHas('error');
        $this->assertSame(0, ManualBillingRequest::count());

        // Owner menyimpan langsung tanpa pengajuan.
        $this->actingAs($this->owner);
        $this->submit([$this->row('2026-08', ['amount' => 120000]), $this->row('2026-10')], ['excess_to_deposit' => 1])->assertSessionHas('success');
        $this->assertSame('approved', ManualBillingRequest::sole()->status);

        $aug->refresh();
        $this->assertSame(['unpaid', null], [$aug->status, $aug->paid_at]);
        $this->assertEquals([120000, 80000], [$aug->total_amount, $aug->outstandingAmount()]);
        $oct->refresh();
        $this->assertSame('paid', $oct->status);
        $this->assertEquals([40000, 40000], [$oct->total_amount, $oct->paidAmount()]);
        $this->assertEquals(80000, CustomerDeposit::sole()->amount);
        $this->assertFalse((bool) CustomerDeposit::sole()->is_cash);
        $this->assertEquals(160000, Payment::where('payment_method', 'cash')->sum('amount'));
    }

    public function test_cancel_and_revive_a_month_and_system_does_not_bill_it_again(): void
    {
        $nov = $this->wrongBill(11, 150000);
        $this->actingAs($this->owner);
        $this->submit([$this->row('2026-08', ['action' => 'cancel'])])->assertSessionHas('error'); // memang belum ada
        $this->submit([$this->row('2026-11', ['action' => 'cancel'])])->assertSessionHas('success');
        $this->assertSame('cancelled', $nov->fresh()->status);

        app(BillingService::class)->generate($nov->billingPeriod, $this->admin->id);
        $this->assertSame([1, 'cancelled'], [Billing::count(), $nov->fresh()->status]);

        $this->submit([$this->row('2026-11')])->assertSessionHas('success');
        $this->assertSame('unpaid', $nov->fresh()->status);
        $this->assertEquals(40000, $nov->fresh()->total_amount);
    }

    public function test_deadline_and_last_month_are_enforced(): void
    {
        $this->submit([$this->row('2026-12')])->assertSessionHas('error');
        $this->open('2026-12-31', '2027-03'); // batas melewati bulan berjalan: tetap berhenti di bulan ini
        $this->submit([$this->row('2027-01')])->assertSessionHas('error');
        $this->submit([$this->row('2026-12')])->assertSessionHas('success');
        $request = ManualBillingRequest::sole();

        // Lewat tenggat: tidak bisa mengajukan, pengajuan yang sudah masuk tetap bisa diputuskan.
        $this->travelTo(Carbon::parse('2027-01-01 08:00'));
        $this->submit([$this->row('2026-08')])->assertSessionHas('error');
        $this->get(route('manual-billings.index'))->assertOk()->assertSee('sudah lewat');
        $this->actingAs($this->owner)->post(route('manual-billings.approve', $request))->assertSessionHas('success');
        $this->assertSame('MIG', substr($this->billOf(12)->invoice_number, 0, 3));
        $this->submit([$this->row('2026-08')])->assertSessionHas('error');

        // Ditutup sepenuhnya.
        $this->put(route('manual-billings.settings'), ['enabled' => 1])->assertSessionHasErrors(['submit_until', 'max_month']);
        $this->put(route('manual-billings.settings'), ['submit_until' => '2027-02-01', 'max_month' => '2026-11'])->assertSessionHas('success');
        $this->submit([$this->row('2026-08')])->assertSessionHas('error');
        $this->put(route('manual-billings.settings'), ['enabled' => 1, 'submit_until' => '2027-02-01', 'max_month' => '2026-11'])->assertSessionHas('success');
        $this->submit([$this->row('2026-08')])->assertSessionHas('success');
        $this->assertTrue(AuditLog::where('event', 'billing.manual_window_updated')->exists());
    }

    public function test_changed_data_blocks_approval_and_request_can_be_rejected(): void
    {
        $aug = $this->wrongBill(8, 120000);
        $this->submit([$this->row('2026-08')])->assertSessionHas('success');
        $request = ManualBillingRequest::sole();
        $this->pay($aug, 20000);

        $this->actingAs($this->owner)->get(route('manual-billings.index'))->assertOk()->assertSee('sudah berubah sejak diajukan');
        $this->post(route('manual-billings.approve', $request))->assertSessionHas('error');
        $this->assertEquals(120000, $aug->fresh()->total_amount);
        $this->post(route('manual-billings.reject', $request), [])->assertSessionHasErrors('decision_note');
        $this->post(route('manual-billings.reject', $request), ['decision_note' => 'Ajukan ulang'])->assertSessionHas('success');
        $this->assertSame('rejected', $request->fresh()->status);
    }

    public function test_invalid_input_mitra_and_other_roles_are_refused(): void
    {
        $this->submit([])->assertSessionHasErrors('items');
        $this->submit([$this->row('2026-08', ['amount' => ''])])->assertSessionHasErrors();
        $this->submit([$this->row('2026-08', ['paid_before' => 50000])])->assertSessionHas('error');
        $this->submit([$this->row('2026-08'), $this->row('2026-08')])->assertSessionHas('error');
        $other = $this->makeService($this->makeCustomer(), $this->admin);
        $this->submit([$this->row('2026-08', ['service_id' => $other->id])])->assertSessionHas('error');

        $aug = $this->wrongBill(8, 120000);
        $this->get(route('billings.show', $aug))->assertOk()->assertSee(route('manual-billings.customer', $this->service->customer));
        $this->makeMitra($this->service->customer);
        $this->submit([$this->row('2026-08')])->assertSessionHas('error');
        $this->assertSame(0, ManualBillingRequest::count());

        $this->actingAs(User::factory()->withBillingRole(Permissions::OPERATOR)->create());
        $this->get(route('manual-billings.index'))->assertForbidden();
        $this->submit([$this->row('2026-08')])->assertForbidden();
        $this->get(route('billings.show', $aug))->assertOk()->assertDontSee('Tagihan Manual');
    }
}
