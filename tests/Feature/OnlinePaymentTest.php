<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\CustomerDeposit;
use App\Models\OnlinePayment;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\BillingPeriod\BillingPeriodService;
use App\Services\Notification\BillingNotifier;
use App\Services\Payment\PaymentService;
use App\Services\PaymentGateway\OnlinePaymentService;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/**
 * Pembayaran online lewat Duitku (POP Create Invoice + callback + cek status).
 */
class OnlinePaymentTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    private const MERCHANT = 'DTEST1';

    private const KEY = 'test-api-key-123';

    private Billing $billing;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.duitku.enabled' => true,
            'services.duitku.sandbox' => true,
            'services.duitku.merchant_code' => self::MERCHANT,
            'services.duitku.api_key' => self::KEY,
            'services.duitku.expiry_minutes' => 60,
            'services.duitku.verify_callback_ip' => false,
        ]);

        $this->seed(ConfigurationSeeder::class);
        $this->admin = $this->makeUser();
        $this->makeService($this->makeCustomer(['email' => 'pelanggan@example.test']), $this->admin);
        app(BillingService::class)->generate($this->makePeriod($this->admin), $this->admin->id);
        $this->billing = Billing::sole(); // 150.000
    }

    private function fakeDuitku(string $statusCode = '01'): void
    {
        Http::fake([
            'api-sandbox.duitku.com/api/merchant/createInvoice' => fn (HttpRequest $request) => Http::response([
                'merchantCode' => self::MERCHANT,
                'reference' => 'DREF'.$request['merchantOrderId'],
                'paymentUrl' => 'https://app-sandbox.duitku.com/redirect_checkout?reference=DREF'.$request['merchantOrderId'],
                'statusCode' => '00',
                'statusMessage' => 'SUCCESS',
            ]),
            'sandbox.duitku.com/webapi/api/merchant/transactionStatus' => fn (HttpRequest $request) => Http::response([
                'merchantOrderId' => $request['merchantOrderId'],
                'reference' => 'DREF'.$request['merchantOrderId'],
                'amount' => '150000',
                'fee' => '4000.00',
                'statusCode' => $statusCode,
                'statusMessage' => $statusCode === '00' ? 'SUCCESS' : 'PROCESS',
            ]),
        ]);
    }

    private function payUrl(string $name = 'pay.show'): string
    {
        return URL::signedRoute($name, ['billing' => $this->billing->invoice_number]);
    }

    private function checkout(): OnlinePayment
    {
        $this->post($this->payUrl('pay.checkout'))->assertRedirect();

        return OnlinePayment::latest('id')->firstOrFail();
    }

    private function sendCallback(OnlinePayment $online, array $overrides = [])
    {
        $amount = $overrides['amount'] ?? (string) (int) $online->amount;
        $payload = array_merge([
            'merchantCode' => self::MERCHANT,
            'amount' => $amount,
            'merchantOrderId' => $online->merchant_order_id,
            'productDetail' => 'Tagihan',
            'paymentCode' => 'BC',
            'resultCode' => '00',
            'reference' => $online->reference,
            'signature' => hash_hmac('sha256', self::MERCHANT.$amount.$online->merchant_order_id, self::KEY),
        ], $overrides);

        return $this->post('/api/payments/duitku/callback', $payload);
    }

    public function test_public_page_requires_valid_signature(): void
    {
        $this->get('/bayar/'.$this->billing->invoice_number)->assertForbidden();
        $this->get($this->payUrl().'x')->assertForbidden();

        $this->get($this->payUrl())
            ->assertOk()
            ->assertSee($this->billing->invoice_number)
            ->assertSee('Rp 150.000')
            ->assertSee('Bayar Sekarang');
    }

    public function test_checkout_creates_signed_invoice_and_reuses_it(): void
    {
        $this->fakeDuitku();

        $response = $this->post($this->payUrl('pay.checkout'));
        $online = OnlinePayment::sole();

        $response->assertRedirect($online->payment_url);
        $this->assertSame(150000.0, (float) $online->amount);
        $this->assertSame('pending', $online->status);
        $this->assertStringStartsWith($this->billing->invoice_number.'-', $online->merchant_order_id);

        Http::assertSent(function (HttpRequest $request) {
            $timestamp = $request->header('x-duitku-timestamp')[0] ?? '';

            return str_contains($request->url(), 'createInvoice')
                && $request->header('x-duitku-merchantcode')[0] === self::MERCHANT
                && hash_equals(hash_hmac('sha256', self::MERCHANT.$timestamp, self::KEY), $request->header('x-duitku-signature')[0])
                && $request['paymentAmount'] === 150000
                && $request['itemDetails'][0]['price'] === 150000
                && $request['email'] === 'pelanggan@example.test'
                && str_ends_with($request['callbackUrl'], '/api/payments/duitku/callback')
                && str_contains($request['returnUrl'], 'signature=');
        });

        // Klik "Bayar" lagi: invoice yang masih berlaku dipakai ulang.
        $this->post($this->payUrl('pay.checkout'))->assertRedirect($online->payment_url);
        Http::assertSentCount(1);
        $this->assertTrue(AuditLog::where('event', 'payment.link_created')->exists());
    }

    public function test_successful_callback_records_payment_once(): void
    {
        $this->fakeDuitku();
        $online = $this->checkout();

        $this->sendCallback($online)->assertOk();
        $this->sendCallback($online)->assertOk(); // Duitku mengirim ulang

        $online->refresh();
        $billing = $this->billing->fresh();

        $this->assertSame('paid', $online->status);
        $this->assertSame('BC', $online->payment_code);
        $this->assertFalse($online->needs_review);
        $this->assertSame(Billing::STATUS_PAID, $billing->status);
        $this->assertSame(1, $billing->payments()->count());

        $payment = $billing->payments()->sole();
        $this->assertSame($online->payment_id, $payment->id);
        $this->assertSame('duitku', $payment->payment_method);
        $this->assertSame('Duitku (online)', $payment->methodLabel());
        $this->assertSame($online->reference, $payment->reference_number);

        $audit = AuditLog::where('event', 'payment.online_paid')->sole();
        $this->assertSame('system', $audit->actor_type);
    }

    public function test_sandbox_in_production_is_hidden_from_customers_and_never_settles_bills(): void
    {
        $this->app['env'] = 'production';
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class); // di luar env testing CSRF aktif
        $this->fakeDuitku();
        $online = app(OnlinePaymentService::class);

        $this->assertTrue($online->testModeInProduction());
        $this->assertFalse($online->customerEnabled());
        $this->assertNull($online->publicUrlIfPayable($this->billing)); // {link_bayar} WhatsApp kosong

        // Pelanggan (tanpa login staf): halaman bayar menolak, checkout tidak membuat transaksi.
        $this->get($this->payUrl())->assertOk()->assertSee('Pembayaran online belum tersedia.');
        $this->post($this->payUrl('pay.checkout'))->assertRedirect()->assertSessionHas('error');
        $this->assertSame(0, OnlinePayment::count());

        // Staf yang login tetap bisa menguji, tetapi transaksi sandbox tidak melunasi tagihan.
        $this->actingAs($this->admin);
        $this->get(route('online-payments.index'))->assertOk()->assertSee('Duitku masih mode sandbox di server production');
        $transaction = $this->checkout();
        $this->sendCallback($transaction)->assertOk();

        $transaction->refresh();
        $this->assertSame('paid', $transaction->status);
        $this->assertTrue($transaction->needs_review);
        $this->assertStringContainsString('sandbox', $transaction->review_note);
        $this->assertSame(Billing::STATUS_UNPAID, $this->billing->fresh()->status);
        $this->assertSame(0, $this->billing->payments()->count());
        $this->assertTrue(AuditLog::where('event', 'payment.online_sandbox_ignored')->exists());

        // Live (sandbox=false) di production: normal lagi.
        config(['services.duitku.sandbox' => false]);
        $this->assertFalse($online->testModeInProduction());
        $this->assertNotNull($online->publicUrlIfPayable($this->billing));
    }

    public function test_callback_rejects_bad_signature_wrong_merchant_and_wrong_amount(): void
    {
        $this->fakeDuitku();
        $online = $this->checkout();

        $this->sendCallback($online, ['signature' => str_repeat('a', 64)])->assertForbidden();
        $this->sendCallback($online, ['merchantCode' => 'DLAIN'])->assertForbidden();

        $amount = '1000';
        $this->sendCallback($online, [
            'amount' => $amount,
            'signature' => hash_hmac('sha256', self::MERCHANT.$amount.$online->merchant_order_id, self::KEY),
        ])->assertStatus(400);

        $this->assertSame('pending', $online->fresh()->status);
        $this->assertSame(0, $this->billing->payments()->count());
    }

    public function test_callback_ip_whitelist_when_enabled(): void
    {
        $this->fakeDuitku();
        $online = $this->checkout();
        config(['services.duitku.verify_callback_ip' => true]);

        $this->sendCallback($online)->assertForbidden(); // 127.0.0.1 bukan IP Duitku

        $this->withServerVariables(['REMOTE_ADDR' => '182.23.85.11']);
        $this->sendCallback($online)->assertOk();
        $this->assertSame('paid', $online->fresh()->status);
    }

    public function test_failed_callback_marks_transaction_failed(): void
    {
        $this->fakeDuitku();
        $online = $this->checkout();

        $this->sendCallback($online, ['resultCode' => '01'])->assertOk();

        $this->assertSame('failed', $online->fresh()->status);
        $this->assertSame(Billing::STATUS_UNPAID, $this->billing->fresh()->status);
    }

    public function test_payment_after_manual_settlement_is_flagged_for_review(): void
    {
        $this->fakeDuitku();
        $online = $this->checkout();

        // Kasir mencatat pembayaran tunai sebelum callback Duitku masuk.
        app(PaymentService::class)->record($this->billing, [
            'amount' => 150000, 'payment_date' => today()->toDateString(), 'payment_method' => 'cash',
        ], $this->admin->id);

        $this->sendCallback($online)->assertOk();

        $online->refresh();
        $this->assertSame('paid', $online->status);
        $this->assertTrue($online->needs_review);
        $this->assertStringContainsString('sudah lunas', $online->review_note);
        $this->assertNull($online->payment_id);
        $this->assertSame(1, $this->billing->payments()->count());

        // Uangnya tidak hilang: menjadi saldo deposit layanan (sekali saja walau callback diulang).
        $deposit = CustomerDeposit::sole();
        $this->assertSame('online', $deposit->source);
        $this->assertEquals(150000, $deposit->amount);
        $this->assertSame($this->billing->customer_service_id, $deposit->customer_service_id);
        $this->assertStringContainsString($deposit->deposit_number, $online->review_note);
        $this->sendCallback($online)->assertOk();
        $this->assertSame(1, CustomerDeposit::count());
    }

    public function test_deposit_topup_link_becomes_customer_balance_once(): void
    {
        $this->fakeDuitku();
        $this->actingAs($this->admin);
        $service = $this->billing->customerService;

        // Masih ada tunggakan → link isi saldo ditolak.
        $this->post(route('customers.deposit-topup', $this->billing->customer_id), ['amount' => 300000])
            ->assertSessionHas('error', fn ($message) => str_contains($message, 'tagihan belum lunas'));
        $this->assertSame(0, OnlinePayment::count());

        app(PaymentService::class)->record($this->billing, [
            'amount' => 150000, 'payment_date' => today()->toDateString(), 'payment_method' => 'cash',
        ], $this->admin->id);

        $this->post(route('customers.deposit-topup', $this->billing->customer_id), [
            'amount' => 300000, 'customer_service_id' => $service->id,
        ])->assertRedirect()->assertSessionHas('topup_url');

        $online = OnlinePayment::latest('id')->firstOrFail();
        $this->assertSame(OnlinePayment::PURPOSE_DEPOSIT, $online->purpose);
        $this->assertNull($online->billing_id);
        $this->assertSame($service->id, $online->customer_service_id);
        $this->assertStringStartsWith('DEP-', $online->merchant_order_id);

        $this->sendCallback($online)->assertOk();
        $this->sendCallback($online)->assertOk(); // callback ulang tidak menggandakan saldo

        $online->refresh();
        $this->assertSame(OnlinePayment::STATUS_PAID, $online->status);
        $this->assertFalse($online->needs_review);
        $deposit = CustomerDeposit::sole();
        $this->assertSame('online', $deposit->source);
        $this->assertTrue($deposit->is_cash);
        $this->assertEquals(300000, $deposit->amount);
        $this->assertSame($online->id, $deposit->online_payment_id);
        $this->assertSame($service->id, $deposit->customer_service_id);
        $this->assertSame(1, $this->billing->payments()->count(), 'isi saldo bukan pembayaran tagihan');

        $this->get(URL::signedRoute('pay.topup.return', ['order' => $online->merchant_order_id]).'&merchantOrderId='.$online->merchant_order_id.'&resultCode=00')
            ->assertOk()->assertSee('Isi saldo berhasil');
        $this->get(route('pay.topup.return', ['order' => $online->merchant_order_id]))->assertForbidden();
        $this->get(route('online-payments.index'))->assertOk()->assertSee('Isi saldo')->assertSee($deposit->deposit_number);
        $this->get(route('customers.deposits', $this->billing->customer_id))->assertOk()->assertSee('Isi Saldo lewat Duitku');
        $this->get(route('payments.report', ['start_date' => today()->toDateString(), 'end_date' => today()->toDateString()]))
            ->assertViewHas('cash', fn ($cash) => $cash['deposit_received'] == 300000);
    }

    public function test_deposit_topup_via_api_and_permission(): void
    {
        $this->fakeDuitku();
        config(['services.billing_api.key' => 'k', 'services.billing_api.permissions' => 'deposits.create,payments.online']);

        $this->withHeaders(['X-API-Key' => 'k'])->postJson(route('api.v1.customers.deposit-topup', $this->billing->customer_id), ['amount' => 50000])
            ->assertUnprocessable(); // tunggakan
        app(PaymentService::class)->record($this->billing, [
            'amount' => 150000, 'payment_date' => today()->toDateString(), 'payment_method' => 'cash',
        ], $this->admin->id);

        $this->withHeaders(['X-API-Key' => 'k'])->postJson(route('api.v1.customers.deposit-topup', $this->billing->customer_id), ['amount' => 50000])
            ->assertCreated()
            ->assertJsonPath('data.purpose', 'deposit')
            ->assertJsonPath('data.billing_id', null);

        $this->withHeaders(['X-API-Key' => 'k'])->postJson(route('api.v1.customers.deposit-topup', $this->billing->customer_id), ['amount' => 5000])
            ->assertUnprocessable();

        config(['services.billing_api.permissions' => 'deposits.create']);
        $this->withHeaders(['X-API-Key' => 'k'])->postJson(route('api.v1.customers.deposit-topup', $this->billing->customer_id), ['amount' => 50000])
            ->assertForbidden();
    }

    public function test_topup_paid_after_new_arrears_appear_settles_those_arrears(): void
    {
        $this->fakeDuitku();
        app(PaymentService::class)->record($this->billing, [
            'amount' => 150000, 'payment_date' => today()->toDateString(), 'payment_method' => 'cash',
        ], $this->admin->id);
        $online = app(OnlinePaymentService::class)
            ->depositCheckout($this->billing->customer, 150000, null, $this->admin->id);

        // Tagihan baru terbit sebelum pelanggan membayar link isi saldo.
        $december = app(BillingPeriodService::class)->findOrCreateFor(now()->addMonthNoOverflow());
        app(BillingService::class)->generate($december, $this->admin->id);
        $newBilling = Billing::latest('id')->firstOrFail();
        $this->assertSame(Billing::STATUS_UNPAID, $newBilling->status);

        $this->sendCallback($online)->assertOk();

        $this->assertSame(Billing::STATUS_PAID, $newBilling->fresh()->status, 'uang tidak ditolak: langsung melunasi tunggakan');
        // Dibayar sebagai pembayaran Duitku biasa (bukti bayar di tagihan itu), bukan lewat deposit.
        $this->assertSame('duitku', $newBilling->payments()->sole()->payment_method);
        $this->assertSame(0, CustomerDeposit::count());
        $this->assertTrue($online->fresh()->needs_review);
    }

    public function test_return_page_confirms_status_with_duitku(): void
    {
        $this->fakeDuitku('00');
        $online = $this->checkout();

        $returnUrl = $this->payUrl('pay.return').'&merchantOrderId='.$online->merchant_order_id.'&resultCode=00&reference='.$online->reference;

        $this->get($returnUrl)->assertOk()->assertSee('Pembayaran berhasil');
        $this->assertSame('paid', $online->fresh()->status);
        $this->assertSame(Billing::STATUS_PAID, $this->billing->fresh()->status);

        // Tanpa signature aplikasi → ditolak walau parameter Duitku lengkap.
        $this->get('/bayar/'.$this->billing->invoice_number.'/selesai?merchantOrderId=x&resultCode=00')->assertForbidden();
    }

    public function test_return_page_does_not_trust_result_code(): void
    {
        $this->fakeDuitku('01'); // Duitku: masih proses
        $online = $this->checkout();

        $this->get($this->payUrl('pay.return').'&merchantOrderId='.$online->merchant_order_id.'&resultCode=00')
            ->assertOk()
            ->assertSee('Menunggu pembayaran');

        $this->assertSame('pending', $online->fresh()->status);
    }

    public function test_sync_command_settles_missed_callbacks(): void
    {
        $this->fakeDuitku('00');
        $online = $this->checkout();
        $online->forceFill(['created_at' => now()->subMinutes(15)])->save();

        $this->artisan('payments:sync-online')->expectsOutputToContain('lunas: 1')->assertSuccessful();

        $this->assertSame('paid', $online->fresh()->status);
    }

    public function test_disabled_gateway_shows_message_and_blocks_checkout(): void
    {
        config(['services.duitku.enabled' => false]);
        Http::fake();

        $this->get($this->payUrl())->assertOk()->assertSee('belum tersedia');
        $this->post($this->payUrl('pay.checkout'))->assertSessionHas('error');
        Http::assertNothingSent();
    }

    public function test_admin_pages_link_and_permissions(): void
    {
        $this->fakeDuitku();
        $online = $this->checkout();

        $operator = User::factory()->withBillingRole('operator')->create();
        $this->actingAs($operator);

        $this->get(route('billings.show', $this->billing))
            ->assertOk()
            ->assertSee('Pembayaran Online')
            ->assertSee('/bayar/'.$this->billing->invoice_number, false);
        $this->get(route('online-payments.index'))->assertOk()->assertSee($online->merchant_order_id);
        $this->post(route('online-payments.check', $online))->assertSessionHas('info');

        $viewer = Role::create(['name' => 'viewer', 'guard_name' => 'web']);
        $viewer->syncPermissions(['billings.view']);
        $this->actingAs(User::factory()->withBillingRole('viewer')->create());
        $this->get(route('online-payments.index'))->assertForbidden();
        $this->get(route('billings.show', $this->billing))->assertOk()->assertDontSee('Link bayar untuk pelanggan');
    }

    public function test_api_payment_link_and_reminder_placeholder(): void
    {
        config(['services.billing_api.key' => 'k', 'services.billing_api.permissions' => 'payments.online']);

        $this->getJson("/api/v1/billings/{$this->billing->invoice_number}/payment-link", ['X-API-Key' => 'k'])
            ->assertOk()
            ->assertJsonPath('data.payable', true)
            ->assertJsonPath('data.amount', 150000)
            ->assertJsonPath('data.url', fn ($url) => str_contains($url, '/bayar/'.$this->billing->invoice_number) && str_contains($url, 'signature='));

        $vars = app(BillingNotifier::class)->billingVars($this->billing->fresh());
        $this->assertStringContainsString('/bayar/'.$this->billing->invoice_number, $vars['{link_bayar}']);

        config(['services.duitku.enabled' => false]);
        $this->assertSame('', app(BillingNotifier::class)->billingVars($this->billing->fresh())['{link_bayar}']);
    }
}
