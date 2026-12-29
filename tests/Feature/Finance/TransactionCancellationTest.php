<?php

namespace Tests\Feature\Finance;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\CashAccount;
use App\Models\CollectionAssignment;
use App\Models\CollectionReceipt;
use App\Models\Customer;
use App\Models\CustomerDeposit;
use App\Models\DepositAllocation;
use App\Models\DepositRefund;
use App\Models\MitraPaymentConfirmation;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Models\PaymentCancellation;
use App\Models\RevenueShare;
use App\Models\ServiceRefund;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Cashier\CashierService;
use App\Services\Collection\CollectionPerformanceService;
use App\Services\Collection\FieldService;
use App\Services\Deposit\DepositService;
use App\Services\Mitra\MitraPaymentConfirmationService;
use App\Services\Payment\PaymentCancellationService;
use App\Services\Payment\PaymentService;
use App\Services\Refund\ServiceRefundService;
use App\Services\RevenueShare\RevenueShareService;
use App\Support\Permissions;
use DomainException;
use Illuminate\Database\Eloquent\Model;

/**
 * Pembatalan semua jenis transaksi: saldo & status tagihan kembali benar, ada pengaju / penyetuju / audit, dan API finance
 * mengirim id yang sama berstatus dibatalkan tepat satu kali.
 */
class TransactionCancellationTest extends FinanceTestCase
{
    private const KEY = ['X-API-Key' => 'k'];

    private User $owner;

    private User $admin;

    /** Nama yang membatalkan pada cancel() terakhir. */
    private string $cancelledBy = '';

    protected function setUp(): void
    {
        parent::setUp();
        // Tunai yang dicatat admin langsung masuk kas finance; yang dipegang operator / kasir diuji di CashHandoverTest.
        $this->user = User::factory()->withBillingRole(Permissions::SUPERADMIN)->withBillingRole(Permissions::ADMIN)->create();
        $this->actingAs($this->user);
        config(['services.billing_api.key' => 'k', 'services.billing_api.permissions' => 'finance.read']);
        $this->travelTo('2026-11-20 10:00:00');
        $this->owner = User::factory()->withBillingRole(Permissions::SUPERADMIN)->create(['name' => 'Owner']);
        $this->admin = User::factory()->withBillingRole(Permissions::ADMIN)->create(['name' => 'Admin Kantor']);
    }

    // ── Bantuan ──

    /** @return array{0: Customer, 1: list<Billing>} */
    private function customerWithBills(int $count = 1): array
    {
        $customer = $this->makeCustomer();
        $this->activeService('2026-01-01', customer: $customer);
        for ($month = 12 - $count; $month <= 11; $month++) {
            app(BillingService::class)->generate($this->period(2026, $month));
        }

        return [$customer, Billing::where('customer_id', $customer->id)->orderBy('due_date')->get()->all()];
    }

    private function pay(Billing $billing, float $amount, string $method = 'cash'): array
    {
        return app(PaymentService::class)->recordWithExcess($billing->fresh(), [
            'amount' => $amount, 'payment_date' => '2026-11-20', 'payment_method' => $method,
        ], $this->user->id);
    }

    private function deposit(Customer $customer, float $amount, array $data = []): CustomerDeposit
    {
        return app(DepositService::class)->record($customer, $data + ['amount' => $amount, 'received_date' => '2026-11-18', 'payment_method' => 'cash'], $this->user->id);
    }

    /** Dibatalkan admin (revenue share & mitra: disetujui owner), 1 hari setelah transaksinya. */
    private function cancel(Model $transaction): PaymentCancellation
    {
        $this->travelTo('2026-11-21 09:00:00');
        $service = app(PaymentCancellationService::class);
        $request = $service->request($transaction, 'Salah catat', $this->admin);
        $needsOwner = PaymentCancellationService::needsOwner($request->kind, $request->customer_id);
        $this->assertSame($needsOwner ? 'pending' : 'approved', $request->status);

        $this->cancelledBy = $needsOwner ? 'Owner' : 'Admin Kantor';

        return $needsOwner ? $service->approve($request, $this->owner) : $request;
    }

    private function assertBlocked(Model $transaction, string $message): void
    {
        try {
            app(PaymentCancellationService::class)->request($transaction->fresh(), 'Salah catat', $this->owner);
            $this->fail('Seharusnya ditolak: '.$message);
        } catch (DomainException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
        $this->assertSame(0, PaymentCancellation::where('kind', '!=', 'none')->where('status', 'pending')->count());
    }

    private function rows(string $what, array $query = []): array
    {
        return $this->getJson("/api/v1/finance/{$what}?".http_build_query($query), self::KEY)->assertOk()->json('data');
    }

    /** Baris batal: datang lagi lewat diubah_sejak, tepat sekali, isi lain tidak berubah, dan ringkasan ikut. */
    private function assertFinanceCancelled(string $what, array $before): void
    {
        $changed = $this->rows($what, ['diubah_sejak' => '2026-11-21T08:59:00+00:00']);
        $all = $this->rows($what);
        foreach ($before as $old) {
            $matches = array_values(array_filter($all, fn ($r) => $r['id'] === $old['id']));
            $this->assertCount(1, $matches, $old['id'].' harus tepat satu baris');
            $this->assertContains($old['id'], array_column($changed, 'id'));
            $new = $matches[0];
            $this->assertSame('dibatalkan', $new['status']);
            $this->assertSame([$this->cancelledBy, 'Salah catat'], [$new['dibatalkan']['oleh'], $new['dibatalkan']['alasan']]);
            $this->assertSame('2026-11-21T16:00:00+07:00', $new['diubah_at']);
            $strip = fn (array $r) => array_diff_key($r, array_flip(['status', 'dibatalkan', 'diubah_at']));
            $this->assertSame($strip($old), $strip($new));
            $this->getJson("/api/v1/finance/{$what}/{$old['id']}", self::KEY)->assertOk()->assertJsonPath('data.status', 'dibatalkan');
        }
        $key = str_replace('-', '_', $what);
        $summary = $this->getJson('/api/v1/finance/ringkasan?dari=2026-11-01&sampai=2026-11-30', self::KEY)->assertOk()->json("data.{$key}");
        $valid = array_filter($all, fn ($r) => $r['status'] !== 'dibatalkan');
        $this->assertSame(array_sum(array_column($valid, 'jumlah')), $summary['jumlah']);
        $this->assertSame(array_sum(array_column($all, 'jumlah')) - $summary['jumlah'], $summary['dibatalkan']['jumlah']);
        $this->artisan('finance:cek', ['--dari' => '2026-11-01', '--sampai' => '2026-11-30'])->assertSuccessful();
    }

    private function share(array $attrs = []): RevenueShare
    {
        [$customer, [$billing]] = $this->customerWithBills();
        $this->pay($billing, 150000);

        return RevenueShare::create($attrs + [
            'number' => 'RS-'.$billing->id, 'customer_id' => $customer->id, 'customer_service_id' => $billing->customer_service_id, 'billing_id' => $billing->id,
            'customer_name' => $customer->name, 'service_number' => $billing->service_number, 'invoice_number' => $billing->invoice_number,
            'billing_total' => 150000, 'amount' => 40000, 'status' => 'pending', 'payout_date' => '2026-11-20',
        ]);
    }

    private function balance(Customer $customer): float
    {
        return app(DepositService::class)->balance($customer)['total'];
    }

    // ── Uang masuk ──

    public function test_cashier_receipt_is_cancelled_as_a_whole(): void
    {
        [$customer, $bills] = $this->customerWithBills(2);
        $receipt = app(CashierService::class)->pay($customer, array_map(fn ($b) => $b->id, $bills), 350000, true, $this->user);
        $before = $this->rows('uang-masuk');
        $this->assertCount(3, $before);

        // Diajukan dari salah satu pembayarannya: tetap satu kwitansi utuh.
        $done = $this->cancel(Payment::where('billing_id', $bills[1]->id)->sole());

        $this->assertSame(['cashier', $receipt->id, $receipt->receipt_number], [$done->kind, $done->subject_id, $done->invoice_number]);
        $this->assertEquals(350000, $done->amount);
        $this->assertSame([$this->admin->id, $this->admin->id], [$done->requested_by, $done->decided_by]);
        $this->assertSame([0, 0], [Payment::count(), CustomerDeposit::count()]);
        foreach ($bills as $bill) {
            $this->assertSame(Billing::STATUS_UNPAID, $bill->fresh()->status);
            $this->assertNull($bill->fresh()->paid_at);
        }
        $this->assertTrue($receipt->fresh()->isCancelled());
        $this->assertFinanceCancelled('uang-masuk', $before);

        $report = app(CashierService::class)->report($receipt->received_at);
        $this->assertCount(1, $report['receipts']);
        $this->assertSame([0, 0.0], [$report['summary']['count'], $report['summary']['cash_kept']]);
        $this->actingAs($this->owner);
        $this->get(route('cashier.report', ['tanggal' => '2026-11-20']))->assertOk()->assertSee('Tidak dihitung di total');
        $this->get(route('cashier.receipt', $receipt))->assertOk()->assertSee('DIBATALKAN - TIDAK BERLAKU');
        $this->assertBlocked($receipt, 'sudah dibatalkan');

        $audit = AuditLog::where('event', 'payment.cancelled')->sole();
        $this->assertSame('Salah catat', $audit->new_values['reason']);
        $this->assertCount(3, $audit->new_values['dampak']);
    }

    public function test_approved_collector_receipt(): void
    {
        [, [$billing]] = $this->customerWithBills();
        $collector = $this->makeUser();
        $assignment = CollectionAssignment::query()->forceCreate(['billing_period_id' => $billing->billing_period_id, 'customer_id' => $billing->customer_id,
            'collector_user_id' => $collector->id, 'source' => 'individual', 'assigned_at' => now()]);
        $receipt = CollectionReceipt::create(['assignment_id' => $assignment->id, 'billing_id' => $billing->id, 'collector_user_id' => $collector->id,
            'amount' => 150000, 'received_at' => '2026-10-31', 'payment_method' => 'cash', 'status' => 'pending']);
        app(FieldService::class)->approve($receipt, $this->user);
        $before = $this->rows('uang-masuk', ['dari' => '2026-11-01']);
        $this->assertCount(1, $before);

        $this->cancel(Payment::sole());

        $receipt->refresh();
        $this->assertSame(['cancelled', 'Dibatalkan: Salah catat', null], [$receipt->status, $receipt->review_note, $receipt->payment_id]);
        $this->assertSame(Billing::STATUS_UNPAID, $billing->fresh()->status);
        $this->assertSame(0.0, app(CollectionPerformanceService::class)->assignmentStats($assignment->fresh(['billings', 'receipts']))['collected']);
        $this->assertFinanceCancelled('uang-masuk', $before); // tanggal = saat disahkan (November), bukan tanggal diterima
        $this->actingAs($this->owner)->get(route('collection.receipts.index', ['status' => 'cancelled']))->assertOk()->assertSee('Dibatalkan: Salah catat');
        $this->get(route('collection.assignments.show', $assignment))->assertOk()->assertSee('Dibatalkan');
    }

    public function test_mitra_transfer_confirmation(): void
    {
        [$customer, [$billing]] = $this->customerWithBills();
        $this->makeMitra($customer);
        $mitra = $this->makeUser();
        $confirmation = MitraPaymentConfirmation::create(['billing_id' => $billing->id, 'customer_service_id' => $billing->customer_service_id, 'amount' => 150000,
            'transfer_date' => '2026-11-19', 'sender_bank' => 'bca', 'sender_account_name' => 'Mitra', 'proof_path' => 'mitra-payments/a.jpg', 'status' => 'pending', 'submitted_by' => $mitra->id]);
        app(MitraPaymentConfirmationService::class)->approve($this->user, $confirmation);
        $before = $this->rows('uang-masuk');

        $this->cancel(Payment::sole());

        $this->assertSame(['voided', 'Dibatalkan admin'], [$confirmation->fresh()->status, $confirmation->fresh()->statusLabel()]);
        $this->assertSame(Billing::STATUS_UNPAID, $billing->fresh()->status);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $mitra->id, 'title' => "Pembayaran {$billing->invoice_number} dibatalkan"]);
        $this->assertFinanceCancelled('uang-masuk', $before);
    }

    public function test_deposit_already_used_pulls_the_payment_back_from_the_bill(): void
    {
        $customer = $this->makeCustomer();
        $deposit = $this->deposit($customer, 200000);
        $other = $this->deposit($customer, 30000, ['received_date' => '2026-11-19']);
        $this->activeService('2026-01-01', customer: $customer);
        app(BillingService::class)->generate($this->period(2026, 11)); // saldo otomatis dipakai
        $billing = Billing::sole();
        $this->assertSame(Billing::STATUS_PAID, $billing->status);
        $this->assertSame(80000.0, $this->balance($customer));
        $before = array_values(array_filter($this->rows('uang-masuk'), fn ($r) => $r['id'] === "deposit-{$deposit->id}"));

        $this->cancel($deposit);

        $this->assertSame(Billing::STATUS_UNPAID, $billing->fresh()->status);
        $this->assertSame(150000.0, $billing->fresh()->outstandingAmount());
        $this->assertSame([0, 0], [Payment::count(), DepositAllocation::count()]);
        $this->assertSame(30000.0, $this->balance($customer));
        $this->assertSame([$other->id], CustomerDeposit::pluck('id')->all());
        $this->assertFinanceCancelled('uang-masuk', $before);
        $this->assertCount(2, $this->rows('uang-masuk')); // pemakaian saldo tidak pernah ikut terkirim
    }

    public function test_deposit_with_a_refund_waits_until_the_refund_is_cancelled(): void
    {
        $customer = $this->makeCustomer();
        $deposit = $this->deposit($customer, 100000);
        $refund = app(DepositService::class)->refund($deposit, ['amount' => 40000, 'refund_date' => '2026-11-20', 'payment_method' => 'cash', 'reason' => 'Batal', 'source' => 'kas-'.CashAccount::defaultId()], $this->user->id);
        $this->assertBlocked($deposit, 'sudah di-refund');
        $before = $this->rows('uang-keluar');
        $this->assertCount(1, $before);

        $this->cancel($refund);
        $this->assertSame(0, DepositRefund::count());
        $this->assertSame(100000.0, $this->balance($customer));
        $this->assertFinanceCancelled('uang-keluar', $before);
        $this->assertSame(0.0, app(DepositService::class)->cashSummary('2026-11-01', '2026-11-30')['refunded']);

        // Depositnya lalu ikut dibatalkan: baris refund yang batal tetap lengkap.
        $this->cancel($deposit->fresh());
        $this->assertSame(0.0, $this->balance($customer));
        $this->assertFinanceCancelled('uang-keluar', $before);
    }

    public function test_overpayment_is_cancelled_together_with_other_bills_and_the_balance(): void
    {
        [$customer, $bills] = $this->customerWithBills(2);
        $result = $this->pay($bills[0], 400000);
        $before = $this->rows('uang-masuk');
        $this->assertCount(3, $before);

        $this->actingAs($this->owner)->get(route('cancellations.create', ['deposit', $result['deposit']->id]))->assertOk()
            ->assertSee($bills[1]->invoice_number)->assertSee('ditarik');
        $done = $this->cancel($result['deposit']); // dari baris mana pun hasilnya sama

        $this->assertSame(['payment', $result['payment']->id], [$done->kind, $done->subject_id]);
        $this->assertEquals(400000, $done->amount);
        $this->assertSame([0, 0, 0.0], [Payment::count(), CustomerDeposit::count(), $this->balance($customer)]);
        $this->assertSame(['unpaid', 'unpaid'], [$bills[0]->fresh()->status, $bills[1]->fresh()->status]);
        $this->assertFinanceCancelled('uang-masuk', $before);
    }

    public function test_one_request_per_money_received_and_changed_transactions_are_not_executed(): void
    {
        [$customer, $bills] = $this->customerWithBills(2);
        $this->pay($bills[0], 300000);
        $this->makeMitra($customer);
        [$first, $second] = Payment::orderBy('id')->get()->all();
        $service = app(PaymentCancellationService::class);
        $request = $service->request($second, 'Salah catat', $this->admin);

        $this->actingAs($this->admin);
        $this->post(route('payments.cancel.store', $first), ['reason' => 'Ajukan lagi'])->assertSessionHas('error');
        foreach ($bills as $bill) {
            $this->get(route('billings.show', $bill))->assertOk()->assertSee('Pembatalan diajukan');
        }
        $this->actingAs($this->owner)->get(route('payment-cancellations.index'))->assertOk()->assertSee('kembali belum lunas');

        $request->update(['amount' => 150000]);
        try {
            $service->approve($request, $this->owner);
            $this->fail('Seharusnya ditolak.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('berubah sejak diajukan', $e->getMessage());
        }
        $this->assertSame(['pending', 2], [$request->fresh()->status, Payment::count()]);
    }

    public function test_balance_that_is_not_new_money_or_was_moved_by_an_adjustment_is_refused(): void
    {
        [$customer, [$billing]] = $this->customerWithBills();
        $payment = $this->pay($billing, 150000)['payment'];
        $moved = app(DepositService::class)->transferExcessFromBilling($billing->fresh(), 50000, 'prorata', $this->user->id);
        $this->assertBlocked($payment, 'pernah disesuaikan');
        $this->assertBlocked($moved, 'uang yang diterima langsung');

        $online = OnlinePayment::create(['gateway' => 'duitku', 'merchant_order_id' => 'O-1', 'status' => 'paid', 'purpose' => 'deposit', 'customer_id' => $customer->id, 'amount' => 10000]);
        $this->assertBlocked($this->deposit($customer, 10000, ['source' => 'online', 'payment_method' => 'duitku', 'online_payment_id' => $online->id]), 'Duitku');

        // Kelebihan bayar lama tanpa kode kelompok: tetap ditolak seperti sebelumnya.
        [, [$old]] = $this->customerWithBills();
        $legacy = $this->pay($old, 200000);
        Payment::query()->update(['receipt_group' => null]);
        CustomerDeposit::query()->update(['receipt_group' => null]);
        $this->assertBlocked($legacy['payment'], 'Kelebihan pembayaran lama');
    }

    // ── Uang keluar ──

    public function test_paid_service_refund_returns_the_balance_and_queues_a_replacement(): void
    {
        $service = $this->activeService('2026-06-01');
        $customer = $service->customer;
        foreach ([40000, 60000] as $amount) {
            $this->deposit($customer, $amount, ['customer_service_id' => $service->id]);
        }
        $refund = ServiceRefund::create(['refund_number' => 'RFD26110001', 'customer_id' => $customer->id, 'customer_service_id' => $service->id, 'amount' => 100000, 'reason' => 'Berhenti', 'status' => 'pending']);
        $this->assertBlocked($refund, 'sudah dibayar');
        $pay = ['paid_date' => '2026-11-20', 'payment_method' => 'cash', 'source' => 'kas-'.CashAccount::defaultId()];
        app(ServiceRefundService::class)->pay($refund, $pay, $this->user->id);
        $before = $this->rows('uang-keluar');
        $this->assertSame(["refund-layanan-{$refund->id}"], array_column($before, 'id'));

        $this->actingAs($this->owner)->get(route('refunds.index'))->assertOk()->assertSee(route('cancellations.create', ['refund-layanan', $refund->id]), false);
        $this->cancel(DepositRefund::first()); // dari rincian saldonya pun tetap satu refund utuh

        $this->assertSame(['cancelled', $this->admin->id], [$refund->fresh()->status, $refund->fresh()->cancelled_by]);
        $this->assertSame([0, 100000.0], [DepositRefund::count(), $this->balance($customer)]);
        $new = ServiceRefund::where('status', 'pending')->sole();
        $this->assertNotSame($refund->refund_number, $new->refund_number);
        $this->assertEquals(100000, $new->amount);
        $this->assertFinanceCancelled('uang-keluar', $before);

        app(ServiceRefundService::class)->pay($new, $pay, $this->user->id);
        $this->assertSame(['dibatalkan', 'dibayar'], collect($this->rows('uang-keluar'))->sortBy('nomor')->pluck('status')->values()->all());
        $this->assertSame(0.0, $this->balance($customer));
    }

    public function test_revenue_share_payout_must_be_cancelled_before_the_payment_and_can_be_paid_again(): void
    {
        $share = $this->share();
        $payment = Payment::sole();
        $service = app(RevenueShareService::class);
        $service->pay($share, ['payout_method' => 'cash', 'source' => 'kas-'.CashAccount::defaultId()]);
        $before = $this->rows('uang-keluar');
        $this->assertBlocked($payment, 'batalkan pencairannya dulu');

        $this->cancel($share->fresh());

        $new = RevenueShare::where('status', 'pending')->sole();
        $this->assertSame(["{$share->number}-U2", 40000.0], [$new->number, (float) $new->amount]);
        $this->assertSame($new->id, $share->billing->revenueShare->id);
        $this->assertFinanceCancelled('uang-keluar', $before);
        $this->actingAs($this->owner)->get(route('revenue-shares.show', $share))->assertOk()->assertSee('Salah catat');

        // Sekarang pembayarannya boleh dibatalkan; penggantinya ikut batal otomatis dan tidak pernah terkirim.
        $billing = $share->billing;
        $billing->updateQuietly(['price_breakdown' => ['mitra_invoice' => true]]);
        $this->cancel($payment->fresh());
        $this->assertSame(Billing::STATUS_UNPAID, $billing->fresh()->status);
        $this->assertSame('cancelled', $new->fresh()->status);
        $this->assertSame(["revenue-share-{$share->id}"], array_column($this->rows('uang-keluar'), 'id'));
    }

    public function test_revenue_share_turned_into_balance_pulls_the_balance_back(): void
    {
        $share = $this->share();
        app(RevenueShareService::class)->pay($share, ['payout_method' => 'deposit']);
        $deposit = CustomerDeposit::where('source', 'revenue_share')->sole();
        $this->assertBlocked($deposit, 'berasal dari revenue share');

        $this->cancel($share->fresh());

        $this->assertSame(0, CustomerDeposit::count());
        $this->assertSame('cancelled', $share->fresh()->status);
        $this->assertSame([], $this->rows('uang-keluar'));
        $this->assertCount(1, $this->rows('uang-masuk')); // hanya pembayaran tagihannya
        app(RevenueShareService::class)->pay(RevenueShare::where('status', 'pending')->sole(), ['payout_method' => 'deposit']);
        $this->assertSame(40000.0, $this->balance($share->customer));
    }

    // ── Hak akses & halaman ──

    public function test_pages_and_permissions_for_every_kind(): void
    {
        $customer = $this->makeCustomer();
        $this->activeService('2026-01-01', customer: $customer);
        $this->makeMitra($customer);
        $deposit = $this->deposit($customer, 100000);
        $refund = app(DepositService::class)->refund($deposit, ['amount' => 10000, 'refund_date' => '2026-11-20', 'payment_method' => 'cash', 'reason' => 'x'], $this->user->id);

        $operator = User::factory()->withBillingRole(Permissions::OPERATOR)->create();
        $this->actingAs($operator)->get(route('cancellations.create', ['refund', $refund->id]))->assertForbidden();
        $this->actingAs($this->admin);
        $this->get(route('deposits.show', $deposit))->assertOk()->assertSee(route('cancellations.create', ['refund', $refund->id]), false);
        $this->get(route('cancellations.create', ['deposit', $deposit->id]))->assertOk()->assertSee('tidak bisa dibatalkan');
        $this->get('/pembatalan/lain/1')->assertNotFound();
        $this->get(route('cancellations.create', ['refund', 999]))->assertNotFound();
        $this->get(route('cancellations.create', ['refund', $refund->id]))->assertOk()->assertSee('Ajukan pembatalan')->assertSee('kembali bertambah Rp 10.000');
        $this->post(route('cancellations.store', ['refund', $refund->id]), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('cancellations.store', ['refund', $refund->id]), ['reason' => 'Salah nominal'])->assertRedirect(route('deposits.show', $deposit))->assertSessionHas('success');
        $request = PaymentCancellation::sole();
        $this->post(route('payment-cancellations.approve', $request))->assertForbidden();
        $this->assertSame(1, DepositRefund::count());

        $this->actingAs($this->owner);
        $this->post(route('payment-cancellations.reject', $request), ['decision_note' => 'Sudah benar'])->assertSessionHas('success');
        $this->assertSame(1, DepositRefund::count());
        $this->assertSame('dibayar', $this->rows('uang-keluar')[0]['status']);
        $this->get(route('payment-cancellations.index', ['status' => 'all']))->assertOk()->assertSee('Refund deposit');
    }
}
