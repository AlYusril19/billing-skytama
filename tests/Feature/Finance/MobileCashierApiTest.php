<?php

namespace Tests\Feature\Finance;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\CashierReceipt;
use App\Models\Payment;
use App\Models\ReceiptPrint;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Collection\CollectorService;
use App\Support\Permissions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** APK Skytama: penentu mode (kolektif / kasir) & API kasir online + izin cetak kwitansi. */
class MobileCashierApiTest extends FinanceTestCase
{
    private User $kasir;

    /** @var array<string, User> */
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->kasir = User::factory()->withBillingRole(Permissions::CASHIER)->create(['name' => 'Kasir Ratna']);
        config(['services.gudang.url' => 'http://gudang.test']);
        Http::fake(['http://gudang.test/api/auth/me' => function ($request) {
            $user = $this->tokens[str_replace('Bearer ', '', $request->header('Authorization')[0] ?? '')] ?? null;

            return $user
                ? Http::response(['data' => ['id' => $user->master_user_id, 'status' => 'aktif', 'role' => $user->role]])
                : Http::response(['message' => 'Unauthenticated'], 401);
        }]);
    }

    private function as(User $user)
    {
        $token = 'tok-'.$user->id;
        $this->tokens[$token] = $user;

        return $this->withToken($token);
    }

    /** Pelanggan dengan tagihan Oktober & November (masing-masing 150.000). */
    private function customerWithTwoBills(): array
    {
        $this->travelTo('2026-10-01');
        $service = $this->activeService('2026-06-01', customer: $this->makeCustomer(['name' => 'Siti Aisyah', 'alias' => 'Ica']));
        app(BillingService::class)->generate($this->period(2026, 10));
        $this->travelTo('2026-11-01');
        app(BillingService::class)->generate($this->period(2026, 11));
        $this->travelTo('2026-11-30 09:15');

        $bills = Billing::where('customer_service_id', $service->id)->orderBy('due_date')->get();

        return [$service->customer, $bills[0], $bills[1]];
    }

    public function test_profile_picks_mode_by_role(): void
    {
        $admin = User::factory()->withBillingRole(Permissions::ADMIN)->create();
        $operator = User::factory()->withBillingRole(Permissions::OPERATOR)->create();
        $collector = User::factory()->withoutAccess()->create(['role' => 'staff']);
        app(CollectorService::class)->appoint($collector, null, null, $admin);
        $noAccess = User::factory()->withoutAccess()->create(['role' => 'staff']);

        $this->as($this->kasir)->getJson('/api/v1/mobile/profile')->assertOk()->assertJsonPath('data.mode', 'cashier');
        $this->as($admin)->getJson('/api/v1/mobile/profile')->assertOk()->assertJsonPath('data.mode', 'cashier')
            ->assertJsonPath('data.permissions.cashier_report', true);
        $this->as($operator)->getJson('/api/v1/mobile/profile')->assertOk()->assertJsonPath('data.mode', 'cashier');
        $this->as($collector->fresh())->getJson('/api/v1/mobile/profile')->assertOk()->assertJsonPath('data.mode', 'collector');
        $this->as($noAccess)->getJson('/api/v1/mobile/profile')->assertOk()->assertJsonPath('data.mode', null);
        $this->flushHeaders()->getJson('/api/v1/mobile/profile')->assertUnauthorized();

        // Petugas kolektif tidak boleh memakai API kasir.
        $this->as($collector->fresh())->getJson('/api/v1/cashier/customers?q=ab')->assertForbidden();
    }

    public function test_cashier_pays_online_directly_and_retry_with_same_uuid_does_not_pay_twice(): void
    {
        [$customer, $oct, $nov] = $this->customerWithTwoBills();

        $this->as($this->kasir)->getJson('/api/v1/cashier/customers?q=ica')->assertOk()
            ->assertJsonPath('data.0.bills', 2)->assertJsonPath('data.0.outstanding', 300000);
        $this->as($this->kasir)->getJson('/api/v1/cashier/customers/'.$customer->id)->assertOk()
            ->assertJsonCount(2, 'data.billings')->assertJsonPath('data.billings.0.id', $oct->id)
            ->assertJsonPath('data.billings.0.outstanding', 150000);

        $uuid = (string) Str::uuid();
        $payload = ['client_uuid' => $uuid, 'customer_id' => $customer->id, 'billing_ids' => [$oct->id, $nov->id], 'cash_received' => 350000];

        $first = $this->as($this->kasir)->postJson('/api/v1/cashier/payments', $payload)->assertCreated()
            ->assertJsonPath('data.duplicate', false)
            ->assertJsonPath('data.total_paid', 300000)
            ->assertJsonPath('data.change_amount', 50000)
            ->assertJsonPath('data.paid_off', true)
            ->assertJsonPath('data.cashier', 'Kasir Ratna')
            ->assertJsonPath('data.unpaid_after.total', 0)
            ->json('data');
        $this->assertMatchesRegularExpression('/^KWK-\d{6}-\d{4}$/', $first['receipt_number']);

        // Langsung sah (tanpa pengesahan admin), lewat Payment existing.
        $this->assertSame(Billing::STATUS_PAID, $oct->fresh()->status);
        $this->assertSame(Billing::STATUS_PAID, $nov->fresh()->status);
        $this->assertSame(2, Payment::count());

        // Sinyal putus setelah server menyimpan → kasir tekan Bayar lagi (UUID sama, dua kali).
        $again = $this->as($this->kasir)->postJson('/api/v1/cashier/payments', $payload)->assertOk()
            ->assertJsonPath('data.duplicate', true)->json('data');
        $this->as($this->kasir)->postJson('/api/v1/cashier/payments', ['client_uuid' => strtoupper($uuid)] + $payload)->assertOk();
        $this->assertSame($first['receipt_number'], $again['receipt_number']);
        $this->assertSame(1, CashierReceipt::count());
        $this->assertSame(2, Payment::count());
        $this->assertSame($uuid, CashierReceipt::sole()->client_uuid);
        $this->assertSame(2, AuditLog::where('event', 'cashier.payment_duplicate')->count());

        // UUID milik kasir lain → ditolak.
        $other = User::factory()->withBillingRole(Permissions::CASHIER)->create();
        $this->as($other)->postJson('/api/v1/cashier/payments', $payload)->assertStatus(422)->assertJsonValidationErrors('client_uuid');

        // Laporan kas sendiri hari ini.
        $this->as($this->kasir)->getJson('/api/v1/cashier/report')->assertOk()
            ->assertJsonPath('data.summary.count', 1)->assertJsonPath('data.summary.total_paid', 300000)
            ->assertJsonPath('data.full', false);
    }

    public function test_uncertain_payment_can_be_checked_by_uuid(): void
    {
        [$customer, $oct] = $this->customerWithTwoBills();
        $uuid = (string) Str::uuid();

        // Belum pernah sampai server → 404 (aman dikirim ulang / dibatalkan).
        $this->as($this->kasir)->getJson('/api/v1/cashier/payments/'.$uuid)->assertNotFound();

        $this->as($this->kasir)->postJson('/api/v1/cashier/payments', ['client_uuid' => $uuid, 'customer_id' => $customer->id, 'billing_ids' => [$oct->id], 'cash_received' => 150000])
            ->assertCreated();
        $this->as($this->kasir)->getJson('/api/v1/cashier/payments/'.strtoupper($uuid))->assertOk()
            ->assertJsonPath('data.total_paid', 150000)->assertJsonPath('data.customer.id', $customer->id);

        // Kasir lain tidak bisa melihat transaksi ini; UUID tidak valid → 404.
        $other = User::factory()->withBillingRole(Permissions::CASHIER)->create();
        $this->as($other)->getJson('/api/v1/cashier/payments/'.$uuid)->assertNotFound();
        $this->as($this->kasir)->getJson('/api/v1/cashier/payments/bukan-uuid')->assertNotFound();
    }

    public function test_cashier_validation_and_partial_payment(): void
    {
        [$customer, $oct, $nov] = $this->customerWithTwoBills();
        $this->as($this->kasir)->postJson('/api/v1/cashier/payments', ['customer_id' => $customer->id, 'cash_received' => 1000])
            ->assertStatus(422)->assertJsonValidationErrors('client_uuid');
        $this->as($this->kasir)->postJson('/api/v1/cashier/payments', ['client_uuid' => (string) Str::uuid(), 'customer_id' => $customer->id, 'billing_ids' => [$oct->id], 'cash_received' => 0])
            ->assertStatus(422)->assertJsonValidationErrors('cash_received');

        // Bayar sebagian: 100.000 untuk Oktober.
        $this->as($this->kasir)->postJson('/api/v1/cashier/payments', ['client_uuid' => (string) Str::uuid(), 'customer_id' => $customer->id, 'billing_ids' => [$oct->id], 'cash_received' => 100000])
            ->assertCreated()->assertJsonPath('data.paid_off', false)->assertJsonPath('data.items.0.outstanding_after', 50000)
            ->assertJsonPath('data.unpaid_after.total', 200000);
        $this->assertSame(Billing::STATUS_UNPAID, $oct->fresh()->status);
    }

    public function test_receipt_print_follows_web_reprint_rules(): void
    {
        [$customer, $oct] = $this->customerWithTwoBills();
        $id = $this->as($this->kasir)->postJson('/api/v1/cashier/payments', ['client_uuid' => (string) Str::uuid(), 'customer_id' => $customer->id, 'billing_ids' => [$oct->id], 'cash_received' => 150000])
            ->json('data.id');

        $print = fn () => $this->as($this->kasir)->postJson('/api/v1/receipts/print', ['type' => 'kasir', 'id' => $id]);
        $print()->assertOk()->assertJsonPath('data.allowed', true)->assertJsonPath('data.kind', 'original');
        $print()->assertJsonPath('data.allowed', true)->assertJsonPath('data.kind', 'reprint')->assertJsonPath('data.reprint_no', 1);
        $print()->assertJsonPath('data.allowed', true);
        $print()->assertJsonPath('data.allowed', true)->assertJsonPath('data.remaining', 0);
        $print()->assertJsonPath('data.allowed', false)->assertJsonPath('data.reason', 'limit');
        $this->assertSame(4, ReceiptPrint::count());

        // Minta persetujuan admin → disetujui → satu cetak lagi.
        $this->as($this->kasir)->postJson('/api/v1/receipts/reprint-requests', ['type' => 'kasir', 'id' => $id, 'reason' => 'Printer macet di tengah'])
            ->assertCreated()->assertJsonPath('data.status', 'pending');
        $admin = User::factory()->withBillingRole(Permissions::ADMIN)->create();
        $request = \App\Models\ReceiptReprintRequest::sole();
        app(\App\Services\Receipts\ReceiptPrintGuard::class)->decide($request, $admin, true);
        $print()->assertJsonPath('data.allowed', true);
        $print()->assertJsonPath('data.allowed', false);

        // Kasir lain tidak boleh mencetak kwitansi ini.
        $other = User::factory()->withBillingRole(Permissions::CASHIER)->create();
        $this->as($other)->postJson('/api/v1/receipts/print', ['type' => 'kasir', 'id' => $id])->assertForbidden();
    }
}
