<?php

namespace Tests\Feature\Portal;

use App\Http\Middleware\EnsurePortalCustomer;
use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\Configuration;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\OnlinePayment;
use App\Models\User;
use App\Services\Billing\BillingService;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/**
 * Dasar test portal pelanggan. Duitku memakai sandbox palsu (Http::fake):
 * tidak ada transaksi uang sungguhan.
 */
abstract class PortalTestCase extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    protected const MERCHANT = 'DTEST1';

    protected const KEY = 'test-api-key-123';

    protected const PASSWORD = 'rahasia123';

    protected User $admin;

    /** Jawaban API cek status Duitku palsu (bisa diubah di tengah test). */
    protected string $gatewayStatus = '01';

    protected ?string $gatewayAmount = null;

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
    }

    protected function enableWhatsapp(): void
    {
        Configuration::where('key', 'notification_whatsapp_enabled')->update(['value' => '1']);
    }

    /** Customer + layanan + 1 tagihan Rp 150.000 (periode Nov 2026). */
    protected function customerWithBilling(array $attributes = []): array
    {
        static $n = 0;
        // No. HP valid (normalisasi WhatsApp butuh minimal 10 digit).
        $customer = $this->makeCustomer($attributes + ['phone' => '081234'.str_pad((string) ++$n, 5, '0', STR_PAD_LEFT)]);
        $this->makeService($customer, $this->admin);
        $period = Billing::query()->exists() ? BillingPeriod::first() : $this->makePeriod($this->admin);
        app(BillingService::class)->generate($period, $this->admin->id);

        return [$customer, Billing::where('customer_id', $customer->id)->sole()];
    }

    protected function activeAccount(Customer $customer): CustomerAccount
    {
        return CustomerAccount::create([
            'customer_id' => $customer->id,
            'password' => self::PASSWORD,
            'status' => CustomerAccount::STATUS_ACTIVE,
            'activated_at' => now(),
            'password_changed_at' => now(),
        ]);
    }

    /** Login portal lewat sesi (guard customer). */
    protected function actingAsCustomer(CustomerAccount $account): static
    {
        $this->actingAs($account, 'customer');
        // actingAs() menjadikan guard customer default; di aplikasi nyata default tetap 'web'.
        $this->app['auth']->shouldUse('web');

        return $this->withSession([EnsurePortalCustomer::SESSION_PASSWORD_KEY => (string) $account->password_changed_at?->timestamp]);
    }

    protected function fakeDuitku(string $statusCode = '01', ?string $amount = null): void
    {
        $this->gatewayStatus = $statusCode;
        $this->gatewayAmount = $amount;
        static $registered = null;

        if ($registered === spl_object_id($this)) {
            return; // stub sudah terpasang; jawaban dibaca dari properti saat dipanggil
        }

        $registered = spl_object_id($this);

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
                'amount' => $this->gatewayAmount ?? '150000',
                'fee' => '4000.00',
                'statusCode' => $this->gatewayStatus,
                'statusMessage' => $this->gatewayStatus === '00' ? 'SUCCESS' : 'PROCESS',
            ]),
        ]);
    }

    protected function sendCallback(OnlinePayment $online, array $overrides = [])
    {
        $amount = $overrides['amount'] ?? (string) (int) $online->amount;
        $payload = array_merge([
            'merchantCode' => self::MERCHANT,
            'amount' => $amount,
            'merchantOrderId' => $online->merchant_order_id,
            'productDetail' => 'Tagihan',
            'paymentCode' => 'SP',
            'resultCode' => '00',
            'reference' => $online->reference,
            'signature' => hash_hmac('sha256', self::MERCHANT.$amount.$online->merchant_order_id, self::KEY),
        ], $overrides);

        return $this->post('/api/payments/duitku/callback', $payload);
    }
}
