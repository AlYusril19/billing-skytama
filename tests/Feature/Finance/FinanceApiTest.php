<?php

namespace Tests\Feature\Finance;

use App\Models\Billing;
use App\Models\Configuration;
use App\Models\CustomerCompensation;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Support\Permissions;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

/**
 * API v1 & permission: deposit, kompensasi, target penagihan, pratinjau tagihan awal.
 */
class FinanceApiTest extends FinanceTestCase
{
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

    public function test_default_roles_get_finance_permissions_without_excess_for_operator(): void
    {
        $admin = Role::findByName(Permissions::ADMIN);
        $operator = Role::findByName(Permissions::OPERATOR);

        foreach (['collection-target.view', 'collection-target.manage', 'deposits.refund', 'deposits.allocate', 'compensations.approve', 'billing.prorate'] as $permission) {
            $this->assertTrue($admin->hasPermissionTo($permission), "admin: {$permission}");
            $this->assertFalse($operator->hasPermissionTo($permission), "operator tidak boleh: {$permission}");
        }

        foreach (['deposits.view', 'deposits.create', 'compensations.create', 'services.first-billing'] as $permission) {
            $this->assertTrue($operator->hasPermissionTo($permission), "operator: {$permission}");
        }
    }

    public function test_deposit_compensation_and_target_endpoints(): void
    {
        $this->travelTo('2026-11-03 10:00');
        $service = $this->activeService('2026-06-01');
        $period = $this->period(2026, 11);
        $admin = User::factory()->withBillingRole('admin')->create();
        $headers = $this->bearerFor($admin);

        // Deposit sebelum tagihan dibuat (tidak ada tunggakan).
        $deposit = $this->withHeaders($headers)->postJson(route('api.v1.deposits.store'), [
            'customer_id' => $service->customer_id, 'amount' => 200000, 'received_date' => '2026-11-03',
            'payment_method' => 'transfer', 'reference_number' => 'TRF-1', 'idempotency_key' => 'abc-1',
        ])->assertCreated()->assertJsonPath('data.remaining_amount', '200000.00')->json('data');

        // Kirim ulang dengan kunci yang sama → deposit yang sama (200).
        $this->withHeaders($headers)->postJson(route('api.v1.deposits.store'), [
            'customer_id' => $service->customer_id, 'amount' => 200000, 'received_date' => '2026-11-03',
            'payment_method' => 'transfer', 'idempotency_key' => 'abc-1',
        ])->assertOk()->assertJsonPath('data.id', $deposit['id']);

        // Generate: tagihan November otomatis dibayar dari saldo.
        app(BillingService::class)->generate($period);
        $billing = Billing::where('customer_service_id', $service->id)->sole();
        $this->assertSame(Billing::STATUS_PAID, $billing->status);
        $this->withHeaders($headers)->postJson(route('api.v1.billings.allocate-deposit', $billing))->assertStatus(422);

        $this->withHeaders($headers)->getJson(route('api.v1.customers.balance', $service->customer_id))
            ->assertOk()->assertJsonPath('data.total', '50000.00');

        $this->withHeaders($headers)->postJson(route('api.v1.deposits.refund', $deposit['id']), [
            'amount' => 20000, 'refund_date' => '2026-11-03', 'reason' => 'Permintaan pelanggan',
        ])->assertOk()->assertJsonPath('data.remaining_amount', '30000.00');

        // Customer lain yang punya tunggakan: deposit ditolak.
        $other = $this->activeService('2026-06-01');
        app(BillingService::class)->generate($period);
        $this->withHeaders($headers)->postJson(route('api.v1.deposits.store'), [
            'customer_id' => $other->customer_id, 'amount' => 100000, 'received_date' => '2026-11-03', 'payment_method' => 'cash',
        ])->assertUnprocessable()->assertJsonValidationErrors('amount');

        // Detail billing menandai pembayaran dari deposit & rincian prorata.
        $this->withHeaders($headers)->getJson(route('api.v1.billings.show', $billing->invoice_number))
            ->assertOk()
            ->assertJsonPath('data.payments.0.is_from_deposit', true)
            ->assertJsonPath('data.billed_days', 30)
            ->assertJsonPath('data.billing_type', 'regular');

        // Kompensasi: pratinjau, ajukan, setujui.
        $payload = ['customer_service_id' => $service->id, 'method' => 'percentage', 'percentage' => 10, 'billing_period_id' => $period->id, 'reason' => 'Promo'];
        $this->withHeaders($headers)->postJson(route('api.v1.compensations.preview'), $payload)->assertOk()->assertJsonPath('data.0.amount', 15000);
        $id = $this->withHeaders($headers)->postJson(route('api.v1.compensations.store'), $payload)->assertCreated()->json('data.0.id');
        // Tagihan sudah lunas (dari deposit) → potongan menunggu tagihan berikutnya.
        $this->withHeaders($headers)->postJson(route('api.v1.compensations.approve', $id))->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertEquals(150000, $billing->fresh()->total_amount);
        $this->withHeaders($headers)->getJson(route('api.v1.compensations.index'))->assertOk()->assertJsonPath('meta.summary.amount', 15000);

        // Target penagihan.
        $this->withHeaders($headers)->getJson(route('api.v1.collection-targets.index', ['billing_period_id' => $period->id]))
            ->assertOk()->assertJsonPath('data.target_1.percentage', 95);
        $this->withHeaders($headers)->putJson(route('api.v1.collection-targets.defaults'), ['target_1' => 90, 'target_2' => 100])
            ->assertOk()->assertJsonPath('data.target_1', 90);

        // Pratinjau tagihan awal.
        $this->withHeaders($headers)->postJson(route('api.v1.first-billing.preview'), [
            'activation_date' => '2026-10-29', 'monthly_price' => 150000, 'first_billing_policy' => 'prorate_next',
        ])->assertOk()->assertJsonPath('data.components.prorata.days', 7)->assertJsonPath('data.total', 183871);
    }

    public function test_operator_and_api_key_limits(): void
    {
        $this->travelTo('2026-11-15');
        $service = $this->activeService('2026-06-01');
        $operator = User::factory()->withBillingRole('operator')->create();
        $headers = $this->bearerFor($operator);

        $id = $this->withHeaders($headers)->postJson(route('api.v1.compensations.store'), [
            'customer_service_id' => $service->id, 'method' => 'downtime',
            'downtime_start' => '2026-11-10 08:00', 'downtime_end' => '2026-11-10 20:00', 'reason' => 'Gangguan',
        ])->assertCreated()->json('data.0.id');

        $this->withHeaders($headers)->postJson(route('api.v1.compensations.approve', $id))->assertForbidden();
        $this->withHeaders($headers)->getJson(route('api.v1.collection-targets.index'))->assertForbidden();
        $this->assertSame(CustomerCompensation::STATUS_PENDING, CustomerCompensation::sole()->status);

        // Web: operator tidak bisa menyetujui / refund / ubah prorata.
        $this->actingAs($operator)->post(route('compensations.approve', $id))->assertForbidden();
        $this->actingAs($operator)->put(route('configurations.update'), ['configurations' => ['prorate_enabled' => '1']])->assertForbidden();

        // API key (hanya baca secara default) bisa melihat, tidak bisa mengubah.
        config(['services.billing_api.key' => 'k', 'services.billing_api.permissions' => '']);
        $this->withHeaders(['X-API-Key' => 'k'])->getJson(route('api.v1.compensations.index'))->assertOk();
        $this->withHeaders(['X-API-Key' => 'k'])->postJson(route('api.v1.compensations.approve', $id))->assertForbidden();
    }

    public function test_admin_without_prorate_permission_cannot_toggle_prorate_but_with_it_can(): void
    {
        $role = Role::create(['name' => 'pencatat', 'guard_name' => 'web']);
        $role->givePermissionTo('configurations.manage');
        $kasir = User::factory()->withBillingRole('pencatat')->create();

        $this->actingAs($kasir)->put(route('configurations.update'), ['configurations' => ['prorate_enabled' => '1']])->assertForbidden();
        $this->actingAs($kasir)->put(route('configurations.update'), ['configurations' => ['billing_day' => '5']])->assertRedirect();

        $admin = User::factory()->withBillingRole('admin')->create();
        $this->actingAs($admin)->put(route('configurations.update'), ['configurations' => ['prorate_enabled' => '1']])->assertRedirect();
        $this->assertSame('1', Configuration::where('key', 'prorate_enabled')->value('value'));
    }
}
