<?php

namespace Tests\Feature\Finance;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\CashierOffice;
use App\Models\CashierReceipt;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Cashier\CashierGeofenceService;
use App\Support\Permissions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Kunci lokasi kasir: pembayaran tunai hanya dari dalam radius kantor aktif (APK & web). */
class CashierGeofenceTest extends FinanceTestCase
{
    private User $kasir;

    /** @var array<string, User> */
    private array $tokens = [];

    private const IN = ['latitude' => -7.6002, 'longitude' => 111.9, 'accuracy' => 15];   // ±22 m dari kantor

    private const OUT = ['latitude' => -7.61, 'longitude' => 111.9, 'accuracy' => 10];    // ±1,1 km

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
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

    private function office(array $attrs = []): CashierOffice
    {
        $office = CashierOffice::create($attrs + ['name' => 'Kantor Pusat', 'latitude' => -7.6, 'longitude' => 111.9, 'radius_m' => 50, 'is_active' => true]);
        app(CashierGeofenceService::class)->flush();

        return $office;
    }

    private function customerWithBill(): array
    {
        $this->travelTo('2026-10-01');
        $service = $this->activeService('2026-06-01', customer: $this->makeCustomer(['name' => 'Siti Aisyah']));
        app(BillingService::class)->generate($this->period(2026, 10));
        $this->travelTo('2026-10-05 09:00');

        return [$service->customer, Billing::where('customer_service_id', $service->id)->sole()];
    }

    private function payload($customer, $bill, array $loc = []): array
    {
        return ['client_uuid' => (string) Str::uuid(), 'customer_id' => $customer->id, 'billing_ids' => [$bill->id], 'cash_received' => 150000] + $loc;
    }

    public function test_without_active_office_the_lock_does_not_apply(): void
    {
        $this->office(['is_active' => false]);
        [$customer, $bill] = $this->customerWithBill();

        $this->as($this->kasir)->getJson('/api/v1/mobile/profile')->assertOk()->assertJsonPath('data.cashier_location_required', false);
        $this->as($this->kasir)->postJson('/api/v1/cashier/payments', $this->payload($customer, $bill))->assertCreated();
        $this->assertSame(0, AuditLog::where('event', 'like', 'cashier.location%')->count());
    }

    public function test_apk_cashier_must_be_inside_office_radius(): void
    {
        $this->office();
        [$customer, $bill] = $this->customerWithBill();

        $this->as($this->kasir)->getJson('/api/v1/mobile/profile')->assertOk()->assertJsonPath('data.cashier_location_required', true);

        // Cek awal (layar APK).
        $this->as($this->kasir)->postJson('/api/v1/cashier/location', self::OUT)->assertOk()
            ->assertJsonPath('data.required', true)->assertJsonPath('data.allowed', false)
            ->assertJsonPath('data.reason', 'outside')->assertJsonPath('data.office.name', 'Kantor Pusat');
        $this->as($this->kasir)->postJson('/api/v1/cashier/location', self::IN)->assertOk()
            ->assertJsonPath('data.allowed', true)->assertJsonPath('data.distance_m', 22);

        // Tanpa lokasi, di luar radius, GPS tidak akurat, lokasi palsu → ditolak dan diaudit.
        foreach ([[], self::OUT, ['accuracy' => 250] + self::IN, ['mocked' => true] + self::IN] as $loc) {
            $this->as($this->kasir)->postJson('/api/v1/cashier/payments', $this->payload($customer, $bill, $loc))
                ->assertStatus(422)->assertJsonValidationErrors('location');
        }
        $this->assertSame(0, CashierReceipt::count());
        $this->assertSame(Billing::STATUS_UNPAID, $bill->fresh()->status);
        $this->assertSame(['no_location', 'outside', 'low_accuracy', 'mocked'],
            AuditLog::where('event', 'cashier.location_rejected')->orderBy('id')->get()->map(fn ($a) => $a->new_values['reason'])->all());

        // Di dalam radius → tersimpan, lokasi dicatat bersama kwitansi.
        $this->as($this->kasir)->postJson('/api/v1/cashier/payments', $this->payload($customer, $bill, self::IN))->assertCreated();
        $receipt = CashierReceipt::sole();
        $log = AuditLog::where('event', 'cashier.location_verified')->sole();
        $this->assertSame($receipt->id, (int) $log->auditable_id);
        $this->assertSame('Kantor Pusat', $log->new_values['office']);
        $this->assertSame('apk', $log->new_values['channel']);
    }

    public function test_superadmin_is_exempt(): void
    {
        $this->office();
        [$customer, $bill] = $this->customerWithBill();
        $super = User::factory()->withBillingRole(Permissions::SUPERADMIN)->create();

        $this->as($super)->getJson('/api/v1/mobile/profile')->assertOk()->assertJsonPath('data.cashier_location_required', false);
        $this->as($super)->postJson('/api/v1/cashier/payments', $this->payload($customer, $bill, self::OUT))->assertCreated();
    }

    public function test_web_cashier_is_locked_too(): void
    {
        $this->office();
        [$customer, $bill] = $this->customerWithBill();
        $this->actingAs($this->kasir);

        $this->get(route('cashier.index', ['pelanggan' => $customer->id]))->assertOk()->assertSee('Memeriksa lokasi');
        $this->postJson(route('cashier.location'), self::OUT)->assertOk()->assertJsonPath('data.allowed', false);

        $form = ['customer_id' => $customer->id, 'billing_ids' => [$bill->id], 'cash_received' => 150000];
        $this->from(route('cashier.index'))->post(route('cashier.store'), $form + self::OUT)->assertSessionHasErrors('location');
        $this->assertSame(0, CashierReceipt::count());

        $this->post(route('cashier.store'), $form + self::IN)->assertRedirect();
        $this->assertSame(1, CashierReceipt::count());
        $this->assertSame('web', AuditLog::where('event', 'cashier.location_verified')->sole()->new_values['channel']);
    }

    public function test_admin_manages_offices(): void
    {
        $admin = User::factory()->withBillingRole(Permissions::ADMIN)->create();
        $this->actingAs($admin);

        $this->get(route('configurations.cashier-offices'))->assertOk()->assertSee('belum berlaku');
        $this->post(route('configurations.cashier-offices.store'), ['name' => 'Kantor Pusat', 'latitude' => -7.6, 'longitude' => 111.9, 'radius_m' => 5])
            ->assertSessionHasErrors('radius_m');
        $this->post(route('configurations.cashier-offices.store'), ['name' => 'Kantor Pusat', 'latitude' => -7.6, 'longitude' => 111.9, 'radius_m' => 60, 'is_active' => 1])
            ->assertRedirect(route('configurations.cashier-offices'));
        $office = CashierOffice::sole();
        $this->assertTrue(app(CashierGeofenceService::class)->appliesTo($this->kasir));

        $this->put(route('configurations.cashier-offices.update', $office), ['name' => 'Kantor Pusat', 'latitude' => -7.6, 'longitude' => 111.9, 'radius_m' => 80, 'is_active' => 0])
            ->assertRedirect();
        $this->assertSame(80, $office->fresh()->radius_m);
        $this->assertFalse(app(CashierGeofenceService::class)->appliesTo($this->kasir));

        $this->delete(route('configurations.cashier-offices.destroy', $office))->assertRedirect();
        $this->assertSame(0, CashierOffice::count());
        $this->assertSame(3, AuditLog::where('event', 'like', 'cashier_office.%')->count());

        // Kasir tidak boleh mengatur kantor.
        $this->actingAs($this->kasir)->get(route('configurations.cashier-offices'))->assertForbidden();
    }
}
