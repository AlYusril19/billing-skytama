<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\OnlinePayment;
use App\Models\User;
use App\Services\Billing\BillingService;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/**
 * Data finance pembayaran gateway: biaya admin Duitku, uang bersih, tanggal settlement,
 * dan API GET /payments/gateway.
 */
class GatewayFeeTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    private const MERCHANT = 'DTEST1';

    private const KEY = 'test-api-key-123';

    private Billing $billing;

    private ?string $fee = '4000.00';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.duitku.enabled' => true,
            'services.duitku.sandbox' => true,
            'services.duitku.merchant_code' => self::MERCHANT,
            'services.duitku.api_key' => self::KEY,
            'services.duitku.verify_callback_ip' => false,
            'services.duitku.fee_bearer' => 'merchant',
        ]);

        $this->seed(ConfigurationSeeder::class);
        $admin = $this->makeUser();
        $this->makeService($this->makeCustomer(['email' => 'pelanggan@example.test']), $admin);
        app(BillingService::class)->generate($this->makePeriod($admin), $admin->id);
        $this->billing = Billing::sole(); // 150.000

        Http::fake([
            'api-sandbox.duitku.com/api/merchant/createInvoice' => fn (HttpRequest $r) => Http::response([
                'merchantCode' => self::MERCHANT, 'reference' => 'DREF'.$r['merchantOrderId'],
                'paymentUrl' => 'https://app-sandbox.duitku.com/x', 'statusCode' => '00', 'statusMessage' => 'SUCCESS',
            ]),
            'sandbox.duitku.com/webapi/api/merchant/transactionStatus' => fn (HttpRequest $r) => Http::response([
                'merchantOrderId' => $r['merchantOrderId'], 'reference' => 'DREF'.$r['merchantOrderId'],
                'amount' => '150000', 'fee' => $this->fee, 'statusCode' => '00', 'statusMessage' => 'SUCCESS',
            ]),
        ]);
    }

    /** Header Bearer untuk $user (token Gudang palsu yang divalidasi lewat /api/auth/me). */
    private function bearerFor(User $user): array
    {
        config(['services.gudang.url' => 'http://gudang.test']);
        Http::fake([
            'http://gudang.test/api/auth/me' => Http::response(['data' => [
                'id' => $user->master_user_id, 'status' => 'aktif', 'role' => $user->role,
            ]]),
        ]);

        return ['Authorization' => 'Bearer token-'.$user->id];
    }

    /** Checkout lalu callback lunas (callback Duitku tidak membawa biaya admin). */
    private function paidByCallback(): OnlinePayment
    {
        $this->post(URL::signedRoute('pay.checkout', ['billing' => $this->billing->invoice_number]))->assertRedirect();
        $online = OnlinePayment::latest('id')->firstOrFail();

        $amount = (string) (int) $online->amount;
        $this->post('/api/payments/duitku/callback', [
            'merchantCode' => self::MERCHANT, 'amount' => $amount, 'merchantOrderId' => $online->merchant_order_id,
            'paymentCode' => 'BC', 'resultCode' => '00', 'reference' => $online->reference, 'settlementDate' => '2026-12-12',
            'signature' => hash_hmac('sha256', self::MERCHANT.$amount.$online->merchant_order_id, self::KEY),
        ])->assertOk();

        return $online->fresh();
    }

    public function test_callback_stores_settlement_date_and_sync_fills_fee_and_net_amount(): void
    {
        $online = $this->paidByCallback();
        $this->assertSame('paid', $online->status);
        $this->assertNull($online->fee);
        $this->assertSame('2026-12-12', $online->settlement_date->toDateString());

        $this->artisan('payments:sync-gateway-fees')->expectsOutputToContain('biaya admin terisi: 1')->assertSuccessful();

        $online->refresh();
        $this->assertSame('4000.00', (string) $online->fee);
        $this->assertSame('146000.00', (string) $online->net_amount);
        $this->assertSame(OnlinePayment::FEE_SOURCE_GATEWAY, $online->fee_source);
        // Pembayaran tagihan tetap nominal penuh: biaya admin tidak mengurangi pelunasan.
        $this->assertSame('paid', $this->billing->fresh()->status);

        // Sudah terisi → tidak dicek ulang.
        $this->artisan('payments:sync-gateway-fees')->expectsOutputToContain('Dicek: 0')->assertSuccessful();
    }

    public function test_sync_without_fee_from_duitku_waits_six_hours_before_retrying(): void
    {
        $this->fee = null;
        $online = $this->paidByCallback();

        $this->artisan('payments:sync-gateway-fees')->expectsOutputToContain('Dicek: 1, biaya admin terisi: 0')->assertSuccessful();
        $this->assertNull($online->fresh()->fee);
        $this->assertNotNull($online->fresh()->fee_checked_at);

        $this->artisan('payments:sync-gateway-fees')->expectsOutputToContain('Dicek: 0')->assertSuccessful();
        $this->travel(7)->hours();
        $this->artisan('payments:sync-gateway-fees')->expectsOutputToContain('Dicek: 1')->assertSuccessful();
    }

    public function test_status_check_settlement_records_fee_immediately_and_customer_bearer_keeps_full_amount(): void
    {
        config(['services.duitku.fee_bearer' => 'customer']);
        $this->post(URL::signedRoute('pay.checkout', ['billing' => $this->billing->invoice_number]))->assertRedirect();
        $online = OnlinePayment::latest('id')->firstOrFail();
        $online->forceFill(['created_at' => now()->subMinutes(15)])->save();

        $this->artisan('payments:sync-online')->assertSuccessful();

        $online->refresh();
        $this->assertSame('paid', $online->status);
        $this->assertSame('4000.00', (string) $online->fee);
        $this->assertSame('150000.00', (string) $online->net_amount);
    }

    public function test_admin_can_set_fee_manually_on_web_and_api(): void
    {
        $this->fee = null;
        $online = $this->paidByCallback();
        $operator = User::factory()->withBillingRole('operator')->create();

        $this->actingAs($operator)->get(route('online-payments.index'))->assertOk()
            ->assertSee('Biaya admin belum diketahui');

        $this->put(route('online-payments.fee', $online), ['fee' => 3500])->assertSessionHas('success');
        $online->refresh();
        $this->assertSame('3500.00', (string) $online->fee);
        $this->assertSame('146500.00', (string) $online->net_amount);
        $this->assertSame(OnlinePayment::FEE_SOURCE_MANUAL, $online->fee_source);
        $this->assertTrue(AuditLog::where('event', 'payment.gateway_fee_set')->exists());

        $this->get(route('online-payments.index'))->assertSee('Bersih Rp 146.500');

        $bearer = $this->bearerFor($operator);
        $this->putJson("/api/v1/online-payments/{$online->id}/fee", ['fee' => 999999], $bearer)->assertStatus(422);
        $this->putJson("/api/v1/online-payments/{$online->id}/fee", ['fee' => 3000], $bearer)->assertOk()
            ->assertJsonPath('data.fee', 3000)->assertJsonPath('data.net_amount', 147000)
            ->assertJsonPath('data.fee_source', 'manual')->assertJsonPath('data.settlement_date', '2026-12-12');
    }

    public function test_manual_fee_rejected_for_unpaid_transaction(): void
    {
        $this->post(URL::signedRoute('pay.checkout', ['billing' => $this->billing->invoice_number]))->assertRedirect();
        $online = OnlinePayment::latest('id')->firstOrFail();

        $operator = User::factory()->withBillingRole('operator')->create();
        $this->putJson("/api/v1/online-payments/{$online->id}/fee", ['fee' => 1000], $this->bearerFor($operator))->assertStatus(422);
        $this->assertNull($online->fresh()->fee);
    }

    public function test_finance_api_lists_gross_fee_net_and_settlement_with_api_key(): void
    {
        $known = $this->paidByCallback();
        $this->artisan('payments:sync-gateway-fees')->assertSuccessful();

        // Transaksi kedua: biaya admin belum diketahui.
        $unknown = OnlinePayment::create([
            'billing_id' => null, 'customer_id' => $this->billing->customer_id, 'purpose' => 'deposit',
            'gateway' => 'duitku', 'merchant_order_id' => 'DEP-1', 'amount' => 50000, 'status' => 'paid',
            'payment_code' => 'SP', 'paid_at' => now(), 'settlement_date' => '2026-12-13',
        ]);

        config(['services.billing_api.key' => 'k', 'services.billing_api.permissions' => null]);
        $today = now()->toDateString();

        $this->getJson("/api/v1/payments/gateway?start_date={$today}&end_date={$today}", ['X-API-Key' => 'k'])
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.merchant_order_id', $known->merchant_order_id)
            ->assertJsonPath('data.0.amount', '150000.00')
            ->assertJsonPath('data.0.fee', '4000.00')
            ->assertJsonPath('data.0.net_amount', '146000.00')
            ->assertJsonPath('data.0.fee_known', true)
            ->assertJsonPath('data.0.settlement_date', '2026-12-12')
            ->assertJsonPath('data.0.invoice_number', $this->billing->invoice_number)
            ->assertJsonPath('data.1.fee', null)
            ->assertJsonPath('data.1.fee_known', false)
            ->assertJsonPath('data.1.purpose', 'deposit')
            ->assertJsonPath('meta.fee_bearer', 'merchant')
            ->assertJsonPath('meta.gross_total', '200000.00')
            ->assertJsonPath('meta.fee_total', '4000.00')
            ->assertJsonPath('meta.net_total', '146000.00')
            ->assertJsonPath('meta.fee_unknown_count', 1)
            ->assertJsonPath('meta.fee_unknown_gross', '50000.00');

        $this->getJson('/api/v1/payments/gateway?start_date=2026-12-13&end_date=2026-12-13&date_field=settlement_date', ['X-API-Key' => 'k'])
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.merchant_order_id', $unknown->merchant_order_id);

        $this->getJson("/api/v1/payments/gateway?start_date={$today}&end_date={$today}&fee_status=unknown", ['X-API-Key' => 'k'])
            ->assertOk()->assertJsonCount(1, 'data');

        $this->getJson('/api/v1/payments/gateway?start_date=2026-01-01&end_date=2026-12-31', ['X-API-Key' => 'k'])->assertStatus(422);
        $this->getJson('/api/v1/payments/gateway', ['X-API-Key' => 'k'])->assertStatus(422);

        // API key hanya-baca tidak bisa mengubah biaya admin.
        $this->putJson("/api/v1/online-payments/{$unknown->id}/fee", ['fee' => 1000], ['X-API-Key' => 'k'])->assertForbidden();
    }
}
