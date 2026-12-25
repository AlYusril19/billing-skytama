<?php

namespace Tests\Feature\Portal;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\CustomerDeposit;
use App\Models\NotificationLog;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Services\Billing\BillingService;
use App\Services\Payment\PaymentService;
use App\Services\PaymentGateway\OnlinePaymentService;
use Illuminate\Support\Facades\Http;

/**
 * Pembayaran online dari portal (Duitku sandbox palsu): pembuatan transaksi,
 * webhook (signature, nominal, idempoten, terlambat), status, deposit, rekonsiliasi.
 */
class PortalPaymentTest extends PortalTestCase
{
    private function startPayment(Billing $billing): OnlinePayment
    {
        $this->post(route('portal.billings.pay', $billing->invoice_number))->assertRedirect();

        return OnlinePayment::latest('id')->firstOrFail();
    }

    public function test_customer_creates_transaction_for_full_outstanding_and_sees_instructions_page(): void
    {
        $this->fakeDuitku();
        $this->enableWhatsapp();
        [$customer, $billing] = $this->customerWithBilling();
        $account = $this->activeAccount($customer);

        $this->actingAsCustomer($account);
        $online = $this->startPayment($billing);

        $this->assertSame(OnlinePayment::SOURCE_PORTAL, $online->source);
        $this->assertSame($account->id, $online->customer_account_id);
        $this->assertEquals(150000, $online->amount);
        $this->assertSame(OnlinePayment::STATUS_PENDING, $online->status);
        $this->assertSame('unpaid', $billing->fresh()->status, 'membuka halaman bayar tidak mengubah status');
        $this->assertSame(0, Payment::count());

        $this->get(route('portal.transactions.show', $online->merchant_order_id))->assertOk()
            ->assertSee($online->merchant_order_id)->assertSee($online->reference)
            ->assertSee('Menunggu pembayaran')
            ->assertSee('https://app-sandbox.duitku.com/lib/js/duitku.js', false)
            ->assertSee('checkout.process', false);

        $this->assertTrue(NotificationLog::where('type', 'portal_payment_instructions')->exists());
        $this->assertTrue(AuditLog::where('event', 'portal.payment_started')->where('actor_type', 'customer')->exists());

        // Bayar lagi memakai transaksi yang sama (tidak membuat invoice ganda).
        $this->post(route('portal.billings.pay', $billing->invoice_number))
            ->assertRedirect(route('portal.transactions.show', $online->merchant_order_id));
        $this->assertSame(1, OnlinePayment::count());
    }

    public function test_partially_paid_billing_is_paid_online_for_remaining_amount_only(): void
    {
        $this->fakeDuitku();
        [$customer, $billing] = $this->customerWithBilling();
        app(PaymentService::class)->record($billing, ['amount' => 40000, 'payment_date' => today()->toDateString(), 'payment_method' => 'cash'], $this->admin->id);

        $this->actingAsCustomer($this->activeAccount($customer));
        $online = $this->startPayment($billing);

        $this->assertEquals(110000, $online->amount);
        $this->sendCallback($online)->assertOk();

        $this->assertSame('paid', $billing->fresh()->status);
        $this->assertEquals(150000, $billing->fresh()->payments()->sum('amount'));
    }

    public function test_valid_webhook_records_payment_once_and_status_page_shows_success(): void
    {
        $this->fakeDuitku();
        [$customer, $billing] = $this->customerWithBilling();
        $this->actingAsCustomer($this->activeAccount($customer));
        $online = $this->startPayment($billing);

        $this->sendCallback($online)->assertOk();
        $this->sendCallback($online)->assertOk(); // callback duplikat

        $this->assertSame(1, Payment::count());
        $payment = Payment::sole();
        $this->assertEquals(150000, $payment->amount);
        $this->assertSame('duitku', $payment->payment_method);
        $this->assertSame($online->reference, $payment->reference_number);
        $this->assertSame('paid', $billing->fresh()->status);
        $this->assertSame(OnlinePayment::STATUS_PAID, $online->fresh()->status);
        $this->assertSame(2, AuditLog::where('event', 'payment.callback_received')->count());

        $this->get(route('portal.transactions.show', $online->merchant_order_id))->assertOk()->assertSee('Pembayaran berhasil');
        $this->getJson(route('portal.transactions.status', $online->merchant_order_id))
            ->assertOk()->assertJson(['status' => 'paid', 'billing_status' => 'paid']);
    }

    public function test_webhook_with_invalid_signature_or_wrong_amount_is_rejected(): void
    {
        $this->fakeDuitku();
        [$customer, $billing] = $this->customerWithBilling();
        $this->actingAsCustomer($this->activeAccount($customer));
        $online = $this->startPayment($billing);

        $this->sendCallback($online, ['signature' => str_repeat('0', 64)])->assertForbidden();
        $this->sendCallback($online, ['merchantCode' => 'LAIN', 'signature' => hash_hmac('sha256', 'LAIN150000'.$online->merchant_order_id, self::KEY)])->assertForbidden();
        $this->sendCallback($online, ['amount' => '1000'])->assertStatus(400);
        $this->sendCallback($online, ['merchantOrderId' => 'TIDAK-ADA', 'signature' => hash_hmac('sha256', self::MERCHANT.'150000TIDAK-ADA', self::KEY)])->assertNotFound();

        $this->assertSame(0, Payment::count());
        $this->assertSame('unpaid', $billing->fresh()->status);
        $this->assertSame(OnlinePayment::STATUS_PENDING, $online->fresh()->status);
        $this->assertSame(4, AuditLog::where('event', 'payment.callback_rejected')->count());
        // Signature yang dikirim tidak pernah disimpan di log.
        $this->assertStringNotContainsString(str_repeat('0', 64), json_encode(AuditLog::where('event', 'payment.callback_rejected')->get()->toArray()));
    }

    public function test_failed_webhook_creates_no_payment_and_notifies_customer(): void
    {
        $this->fakeDuitku();
        $this->enableWhatsapp();
        [$customer, $billing] = $this->customerWithBilling();
        $this->actingAsCustomer($this->activeAccount($customer));
        $online = $this->startPayment($billing);

        $this->sendCallback($online, ['resultCode' => '01'])->assertOk();

        $this->assertSame(OnlinePayment::STATUS_FAILED, $online->fresh()->status);
        $this->assertSame(0, Payment::count());
        $this->assertSame('unpaid', $billing->fresh()->status);
        $this->assertTrue(AuditLog::where('event', 'payment.online_failed')->exists());
        $this->assertTrue(NotificationLog::where('type', 'portal_payment_failed')->exists());

        $this->get(route('portal.transactions.show', $online->merchant_order_id))->assertSee('Pembayaran gagal');
        // Tagihan bisa dibayar lagi dengan transaksi baru.
        $this->post(route('portal.billings.pay', $billing->invoice_number));
        $this->assertSame(2, OnlinePayment::count());
    }

    public function test_expired_transaction_creates_no_payment(): void
    {
        $this->fakeDuitku('02');
        [$customer, $billing] = $this->customerWithBilling();
        $this->actingAsCustomer($this->activeAccount($customer));
        $online = $this->startPayment($billing);

        $this->travel(2)->hours();
        $this->getJson(route('portal.transactions.status', $online->merchant_order_id))->assertJson(['status' => 'expired']);

        $this->assertSame(OnlinePayment::STATUS_EXPIRED, $online->fresh()->status);
        $this->assertSame(0, Payment::count());
        $this->get(route('portal.transactions.show', $online->merchant_order_id))->assertSee('Pembayaran kedaluwarsa');
    }

    public function test_late_success_callback_after_expiry_is_still_recorded_once(): void
    {
        $this->fakeDuitku('02');
        [$customer, $billing] = $this->customerWithBilling();
        $this->actingAsCustomer($this->activeAccount($customer));
        $online = $this->startPayment($billing);
        $this->travel(2)->hours();
        $this->getJson(route('portal.transactions.status', $online->merchant_order_id));
        $this->assertSame(OnlinePayment::STATUS_EXPIRED, $online->fresh()->status);

        // Gateway ternyata menerima uangnya: callback sukses yang terlambat tetap dicatat.
        $this->sendCallback($online->fresh())->assertOk();
        $this->sendCallback($online->fresh())->assertOk();

        $this->assertSame(OnlinePayment::STATUS_PAID, $online->fresh()->status);
        $this->assertSame(1, Payment::count());
        $this->assertSame('paid', $billing->fresh()->status);
        $this->assertTrue(AuditLog::where('event', 'payment.callback_received')->get()->contains(fn ($l) => $l->meta['late'] === true));

        // Callback gagal setelah lunas tidak menurunkan status.
        $this->sendCallback($online->fresh(), ['resultCode' => '01'])->assertOk();
        $this->assertSame(OnlinePayment::STATUS_PAID, $online->fresh()->status);
    }

    public function test_browser_return_parameters_never_confirm_payment(): void
    {
        $this->fakeDuitku('01'); // gateway: masih proses
        [$customer, $billing] = $this->customerWithBilling();
        $this->actingAsCustomer($this->activeAccount($customer));
        $online = $this->startPayment($billing);
        $this->travel(1)->minutes();

        $this->get(route('portal.transactions.return', ['merchantOrderId' => $online->merchant_order_id, 'resultCode' => '00', 'reference' => 'X']))
            ->assertRedirect(route('portal.transactions.show', [$online->merchant_order_id, 'checking' => 1]));
        $this->get(route('portal.transactions.show', [$online->merchant_order_id, 'checking' => 1]))->assertSee('sedang diverifikasi');

        $this->assertSame(OnlinePayment::STATUS_PENDING, $online->fresh()->status);
        $this->assertSame(0, Payment::count());

        // Gateway (server-to-server) sudah sukses → baru dicatat.
        $this->travel(1)->minutes();
        $this->fakeDuitku('00');
        $this->getJson(route('portal.transactions.status', $online->merchant_order_id))->assertJson(['status' => 'paid']);
        $this->assertSame(1, Payment::count());
    }

    public function test_deposit_topup_before_billing_exists_becomes_balance_then_allocated(): void
    {
        $this->fakeDuitku('01', '150000');
        $customer = $this->makeCustomer(['phone' => '081299900001']);
        $this->makeService($customer, $this->admin);
        $account = $this->activeAccount($customer);

        $this->actingAsCustomer($account)->post(route('portal.topup'), ['amount' => 5000])->assertSessionHasErrors('amount');
        $this->post(route('portal.topup'), ['amount' => 150000])->assertRedirect();
        $online = OnlinePayment::sole();
        $this->assertSame(OnlinePayment::PURPOSE_DEPOSIT, $online->purpose);
        $this->assertNull($online->billing_id);

        $this->sendCallback($online)->assertOk();

        // Penerimaan kas sebagai deposit, bukan pelunasan tagihan fiktif.
        $this->assertSame(0, Payment::count());
        $deposit = CustomerDeposit::sole();
        $this->assertEquals(150000, $deposit->amount);
        $this->assertTrue((bool) $deposit->is_cash);

        // Tagihan terbit → saldo dialokasikan otomatis.
        app(BillingService::class)->generate($this->makePeriod($this->admin), $this->admin->id);
        $billing = Billing::sole();
        $this->assertSame('paid', $billing->status);
        $this->assertEquals(0, $deposit->fresh()->remainingAmount());
    }

    public function test_topup_is_refused_while_customer_has_unpaid_billing(): void
    {
        $this->fakeDuitku();
        [$customer] = $this->customerWithBilling();

        $this->actingAsCustomer($this->activeAccount($customer))->post(route('portal.topup'), ['amount' => 100000])->assertSessionHas('error');
        $this->assertSame(0, OnlinePayment::count());
    }

    public function test_reconciliation_recovers_missed_callback_and_flags_unrecorded_payment(): void
    {
        $this->fakeDuitku('00');
        [$customer, $billing] = $this->customerWithBilling();
        $service = app(OnlinePaymentService::class);
        $online = $service->checkoutUrl($billing);
        $online->update(['status' => OnlinePayment::STATUS_EXPIRED]); // callback tidak pernah sampai

        $orphan = OnlinePayment::create([
            'billing_id' => null, 'customer_id' => $customer->id, 'gateway' => 'duitku', 'purpose' => 'billing',
            'merchant_order_id' => 'ORPHAN-1', 'amount' => 1000, 'status' => OnlinePayment::STATUS_PAID, 'paid_at' => now()->subHour(),
        ]);

        $this->artisan('payments:reconcile-online')->assertSuccessful();

        $this->assertSame(OnlinePayment::STATUS_PAID, $online->fresh()->status);
        $this->assertSame('paid', $billing->fresh()->status);
        $this->assertSame(1, Payment::count());
        $this->assertTrue($orphan->fresh()->needs_review);
        $this->assertTrue(AuditLog::where('event', 'payment.reconcile_flagged')->exists());

        // Jalan ulang tidak membuat pembayaran ganda.
        $this->artisan('payments:reconcile-online')->assertSuccessful();
        $this->assertSame(1, Payment::count());
    }

    public function test_portal_api_login_billing_pay_and_isolation(): void
    {
        $this->fakeDuitku();
        [$customer, $billing] = $this->customerWithBilling();
        [, $otherBilling] = $this->customerWithBilling();
        $this->activeAccount($customer);

        $this->getJson('/api/v1/portal/dashboard')->assertUnauthorized();
        $this->postJson('/api/v1/portal/auth/login', ['identifier' => $customer->customer_code, 'password' => 'salah'])->assertStatus(422);

        $token = $this->postJson('/api/v1/portal/auth/login', ['identifier' => $customer->customer_code, 'password' => self::PASSWORD])
            ->assertOk()->json('data.token');
        $headers = ['Authorization' => 'Bearer '.$token];

        $this->getJson('/api/v1/portal/dashboard', $headers)->assertOk()
            ->assertJsonPath('data.customer.customer_code', $customer->customer_code)
            ->assertJsonPath('data.unpaid_total', 150000);
        $this->getJson('/api/v1/portal/billings?status=unpaid', $headers)->assertOk()
            ->assertJsonPath('data.0.invoice_number', $billing->invoice_number)->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/portal/billings/'.$otherBilling->invoice_number, $headers)->assertNotFound();
        $this->postJson('/api/v1/portal/billings/'.$otherBilling->invoice_number.'/pay', [], $headers)->assertNotFound();

        $detail = $this->getJson('/api/v1/portal/billings/'.$billing->invoice_number, $headers)->assertOk()->json('data');
        $this->assertArrayNotHasKey('notes', $detail);
        $this->assertArrayNotHasKey('created_by', $detail);

        $tx = $this->postJson('/api/v1/portal/billings/'.$billing->invoice_number.'/pay', ['amount' => 1], $headers)
            ->assertCreated()->assertJsonPath('data.amount', 150000)->json('data');
        $this->assertSame('https://app-sandbox.duitku.com/lib/js/duitku.js', $tx['checkout_script']);
        $this->assertArrayNotHasKey('callback_payload', $tx);

        // Token portal tidak berlaku di API admin (diteruskan ke Gudang, yang menolaknya).
        config(['services.gudang.url' => 'http://gudang.test']);
        Http::fake(['http://gudang.test/api/auth/me' => Http::response(['message' => 'Unauthenticated'], 401)]);
        $this->getJson('/api/v1/billings', $headers)->assertUnauthorized();

        $this->postJson('/api/v1/portal/auth/logout', [], $headers)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/portal/dashboard', $headers)->assertUnauthorized();
    }
}
