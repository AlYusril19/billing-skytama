<?php

namespace Tests\Feature\Finance;

use App\Http\Middleware\EnsureGudangSessionValid;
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

/** Kasir magang: hanya APK di dalam radius kantor aktif, web ditolak. Kasir lain bebas. */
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
        $this->kasir = User::factory()->withBillingRole(Permissions::CASHIER_INTERN)->create(['name' => 'Magang Ratna']);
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

    public function test_intern_cannot_serve_before_an_office_is_set(): void
    {
        $this->office(['is_active' => false]);
        [$customer, $bill] = $this->customerWithBill();

        $this->as($this->kasir)->getJson('/api/v1/mobile/profile')->assertOk()->assertJsonPath('data.mode', 'cashier')->assertJsonPath('data.cashier_location_required', true);
        $this->as($this->kasir)->postJson('/api/v1/cashier/location', self::IN)->assertOk()->assertJsonPath('data.reason', 'no_office');
        $this->as($this->kasir)->postJson('/api/v1/cashier/payments', $this->payload($customer, $bill, self::IN))->assertStatus(422)->assertJsonValidationErrors('location');
        $this->assertSame(0, CashierReceipt::count());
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

    public function test_other_cashiers_are_free_on_apk_and_web(): void
    {
        $this->office();
        [$customer, $bill] = $this->customerWithBill();
        $staff = User::factory()->withBillingRole(Permissions::CASHIER)->create();

        $this->as($staff)->getJson('/api/v1/mobile/profile')->assertOk()->assertJsonPath('data.cashier_location_required', false);
        $this->as($staff)->postJson('/api/v1/cashier/payments', $this->payload($customer, $bill, self::OUT))->assertCreated();
        $this->actingAs($staff)->get(route('cashier.index', ['pelanggan' => $customer->id]))->assertOk()->assertSee('Cari pelanggan');
        $this->assertSame(0, AuditLog::where('event', 'like', 'cashier.location%')->count());
    }

    public function test_intern_cannot_open_the_web(): void
    {
        $this->office();
        [$customer, $bill] = $this->customerWithBill();

        foreach (['cashier.index', 'cashier.report', 'dashboard', 'profile.edit'] as $name) {
            $this->actingAs($this->kasir)->get(route($name))->assertRedirect(route('login'))->assertSessionHas('status', EnsureGudangSessionValid::MOBILE_ONLY_MESSAGE);
            $this->assertGuest('web');
        }
        $this->actingAs($this->kasir)->post(route('cashier.store'), ['customer_id' => $customer->id, 'billing_ids' => [$bill->id], 'cash_received' => 150000])->assertRedirect(route('login'));
        $this->assertSame(0, CashierReceipt::count());

        // Role tambahan tidak membuka kunci; begitu role magang dilepas, web terbuka lagi.
        $this->kasir->assignRole(Permissions::CASHIER);
        $this->actingAs($this->kasir->fresh())->get(route('cashier.index'))->assertRedirect(route('login'));
        $this->kasir->removeRole(Permissions::CASHIER_INTERN);
        $this->actingAs($this->kasir->fresh())->get(route('cashier.index'))->assertOk();
    }

    public function test_admin_manages_offices(): void
    {
        $admin = User::factory()->withBillingRole(Permissions::ADMIN)->create();
        $this->actingAs($admin);

        $this->get(route('configurations.cashier-offices'))->assertOk()->assertSee('belum bisa melayani');
        $this->post(route('configurations.cashier-offices.store'), ['name' => 'Kantor Pusat', 'latitude' => -7.6, 'longitude' => 111.9, 'radius_m' => 5])
            ->assertSessionHasErrors('radius_m');
        $this->post(route('configurations.cashier-offices.store'), ['name' => 'Kantor Pusat', 'latitude' => -7.6, 'longitude' => 111.9, 'radius_m' => 60, 'is_active' => 1])
            ->assertRedirect(route('configurations.cashier-offices'));
        $office = CashierOffice::sole();
        $this->assertCount(1, app(CashierGeofenceService::class)->activeOffices());

        $this->put(route('configurations.cashier-offices.update', $office), ['name' => 'Kantor Pusat', 'latitude' => -7.6, 'longitude' => 111.9, 'radius_m' => 80, 'is_active' => 0])
            ->assertRedirect();
        $this->assertSame(80, $office->fresh()->radius_m);
        $this->assertCount(0, app(CashierGeofenceService::class)->activeOffices());

        $this->delete(route('configurations.cashier-offices.destroy', $office))->assertRedirect();
        $this->assertSame(0, CashierOffice::count());
        $this->assertSame(3, AuditLog::where('event', 'like', 'cashier_office.%')->count());

        // Kasir tidak boleh mengatur kantor.
        $this->actingAs(User::factory()->withBillingRole(Permissions::CASHIER)->create())->get(route('configurations.cashier-offices'))->assertForbidden();
    }
}
