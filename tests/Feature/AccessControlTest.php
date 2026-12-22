<?php

namespace Tests\Feature;

use App\Models\Billing;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Support\Permissions;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/**
 * Phase 10 — role & permission (web, API, menu).
 */
class AccessControlTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ConfigurationSeeder::class);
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

    public function test_default_roles_are_seeded_with_expected_permissions(): void
    {
        $this->assertEqualsCanonicalizing(['superadmin', 'admin', 'operator', 'kolektif', 'kasir', 'kasir-magang'], Role::pluck('name')->all());
        $this->assertCount(count(Permissions::all()), Role::findByName('superadmin')->permissions);

        $admin = Role::findByName('admin');
        $this->assertTrue($admin->hasPermissionTo('billing-periods.manage'));
        $this->assertFalse($admin->hasPermissionTo('access.roles'));

        $operator = Role::findByName('operator');
        $this->assertTrue($operator->hasPermissionTo('payments.create'));
        $this->assertFalse($operator->hasPermissionTo('billing-periods.manage'));
        $this->assertFalse($operator->hasPermissionTo('billings.suspension'));
    }

    public function test_user_without_billing_role_sees_no_access_page_but_can_open_profile(): void
    {
        $this->actingAs(User::factory()->withoutAccess()->create());

        $this->get(route('billings.dashboard'))
            ->assertForbidden()
            ->assertSee('belum diberi akses Billing');

        $this->get(route('customers.index'))->assertForbidden();
        $this->get(route('profile.edit'))->assertOk();
    }

    public function test_operator_can_do_daily_work_but_not_admin_actions(): void
    {
        $admin = $this->makeUser();
        $customer = $this->makeCustomer();
        $this->makeService($customer, $admin);
        app(BillingService::class)->generate($this->makePeriod($admin), $admin->id);
        $billing = Billing::sole();

        $this->actingAs(User::factory()->withBillingRole('operator')->create());

        $this->get(route('customers.index'))->assertOk()
            ->assertDontSee(route('customers.archived'))
            ->assertSee(route('customers.create'));
        $this->get(route('billings.show', $billing))->assertOk()
            ->assertSee(route('billings.payments.create', $billing));
        $this->post(route('billings.payments.store', $billing), [
            'amount' => 50000,
            'payment_date' => today()->toDateString(),
            'payment_method' => 'cash',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->get(route('billing-periods.create'))->assertForbidden();
        $this->post(route('billing-periods.generate', $billing->billing_period_id))->assertForbidden();
        $this->get(route('billings.suspension-review'))->assertForbidden();
        $this->get(route('configurations.index'))->assertForbidden();
        $this->delete(route('customers.destroy', $customer))->assertForbidden();
        $this->get(route('roles.index'))->assertForbidden();
        $this->get(route('audit-logs.index'))->assertForbidden();
        $this->assertNotSoftDeleted($customer);

        // Menu yang tidak boleh diakses tidak tampil.
        $this->get(route('billings.dashboard'))->assertOk()
            ->assertDontSee('Review Suspend')
            ->assertDontSee('Role &amp; Permission', false)
            ->assertSee('Daftar Billing');
    }

    public function test_admin_manages_operations_but_not_access(): void
    {
        $this->actingAs(User::factory()->withBillingRole('admin')->create());

        $this->get(route('configurations.index'))->assertOk();
        $this->get(route('billings.suspension-review'))->assertOk();
        $this->get(route('audit-logs.index'))->assertOk();
        $this->get(route('roles.index'))->assertForbidden();
        $this->get(route('users.index'))->assertForbidden();
    }

    public function test_gudang_superadmin_has_full_access_without_billing_role(): void
    {
        $user = User::factory()->create(['role' => 'superadmin']);
        $this->assertTrue($user->roles->isEmpty());

        $this->actingAs($user);
        $this->get(route('roles.index'))->assertOk()->assertSee('operator');
        $this->get(route('users.index'))->assertOk();
    }

    public function test_custom_role_can_be_created_assigned_and_used(): void
    {
        $this->actingAs(User::factory()->create()); // superadmin

        $this->post(route('roles.store'), [
            'name' => '  Kasir ',
            'permissions' => ['billings.view', 'payments.create', 'tidak.ada'],
        ])->assertSessionHasErrors('permissions.2');

        $this->post(route('roles.store'), [
            'name' => 'Pencatat',
            'permissions' => ['billings.view', 'payments.create'],
        ])->assertRedirect(route('roles.index'));

        $role = Role::findByName('pencatat');
        $this->assertEqualsCanonicalizing(['billings.view', 'payments.create'], $role->permissions->pluck('name')->all());

        $cashier = User::factory()->withoutAccess()->create();
        $this->put(route('users.roles.update', $cashier), ['roles' => ['pencatat']])
            ->assertRedirect(route('users.index'));
        $this->assertTrue($cashier->fresh()->hasRole('pencatat'));

        $this->actingAs($cashier->fresh());
        $this->get(route('billings.index'))->assertOk();
        $this->get(route('customers.index'))->assertForbidden();
    }

    public function test_system_roles_are_protected(): void
    {
        $this->actingAs(User::factory()->create());

        $superadmin = Role::findByName('superadmin');
        $admin = Role::findByName('admin');

        $this->get(route('roles.edit', $superadmin))->assertRedirect(route('roles.index'));
        $this->put(route('roles.update', $superadmin), ['permissions' => []])->assertSessionHas('error');
        $this->assertCount(count(Permissions::all()), $superadmin->fresh()->permissions);

        $this->delete(route('roles.destroy', $admin))->assertSessionHas('error');
        $this->put(route('roles.update', $admin), ['name' => 'boss', 'permissions' => ['billings.view']])
            ->assertSessionHas('error');
        $this->assertNotNull(Role::where('name', 'admin')->first());

        // Permission role bawaan boleh diubah.
        $this->put(route('roles.update', $admin), ['permissions' => ['billings.view']])
            ->assertRedirect(route('roles.index'));
        $this->assertSame(['billings.view'], $admin->fresh()->permissions->pluck('name')->all());
    }

    public function test_role_in_use_cannot_be_deleted(): void
    {
        $this->actingAs(User::factory()->create());
        Role::create(['name' => 'teknisi', 'guard_name' => 'web']);
        User::factory()->withBillingRole('teknisi')->create();

        $this->delete(route('roles.destroy', Role::findByName('teknisi')))->assertSessionHas('error');
        $this->assertNotNull(Role::where('name', 'teknisi')->first());
    }

    public function test_user_cannot_change_own_roles_and_only_superadmin_grants_superadmin(): void
    {
        $manager = Role::create(['name' => 'manajer akses', 'guard_name' => 'web']);
        $manager->syncPermissions(['access.users']);
        $actor = User::factory()->withBillingRole('manajer akses')->create();
        $target = User::factory()->withoutAccess()->create();

        $this->actingAs($actor);

        $this->put(route('users.roles.update', $actor), ['roles' => ['admin']])->assertSessionHas('error');
        $this->assertFalse($actor->fresh()->hasRole('admin'));

        $this->put(route('users.roles.update', $target), ['roles' => ['superadmin']])->assertSessionHas('error');
        $this->assertFalse($target->fresh()->hasRole('superadmin'));

        $this->put(route('users.roles.update', $target), ['roles' => ['operator']])->assertRedirect(route('users.index'));
        $this->assertTrue($target->fresh()->hasRole('operator'));
    }

    public function test_api_respects_permissions_for_users_and_api_key(): void
    {
        config(['services.billing_api.key' => 'key-123', 'services.billing_api.permissions' => null]);
        $operator = User::factory()->withBillingRole('operator')->create();

        // API key default: hanya baca.
        $key = ['X-API-Key' => 'key-123'];
        $this->getJson('/api/v1/customers', $key)->assertOk();
        $this->postJson('/api/v1/customers', ['name' => 'X'], $key)->assertForbidden();
        $this->getJson('/api/v1/audit-logs', $key)->assertForbidden();
        $this->getJson('/api/v1/roles', $key)->assertForbidden();

        // User Bearer: sama dengan web (Auth::setUser di middleware api.auth).
        $bearer = $this->bearerFor($operator);
        $this->getJson('/api/v1/customers', $bearer)->assertOk();
        $this->postJson('/api/v1/billing-periods', ['year' => 2026, 'month' => 12], $bearer)->assertForbidden();
        $this->getJson('/api/v1/roles', $bearer)->assertForbidden();
    }

    public function test_api_access_management_and_me_permissions(): void
    {
        $this->withHeaders($this->bearerFor(User::factory()->create())); // superadmin

        $this->getJson('/api/v1/permissions')->assertOk()->assertJsonPath('data.0.module', 'customers');
        $this->getJson('/api/v1/roles')->assertOk()->assertJsonFragment(['name' => 'operator', 'deletable' => false]);

        $this->postJson('/api/v1/roles', ['name' => 'pencatat', 'permissions' => ['payments.create']])
            ->assertCreated()
            ->assertJsonPath('data.permissions', ['payments.create']);

        $role = Role::findByName('pencatat');
        $this->putJson("/api/v1/roles/{$role->id}", ['permissions' => ['payments.create', 'billings.view']])
            ->assertOk()
            ->assertJsonPath('data.permissions', ['billings.view', 'payments.create']);
        $this->deleteJson('/api/v1/roles/'.Role::findByName('admin')->id)->assertStatus(422);

        $user = User::factory()->withoutAccess()->create();
        $this->putJson("/api/v1/users/{$user->id}/roles", ['roles' => ['pencatat']])
            ->assertOk()
            ->assertJsonPath('data.billing_roles', ['pencatat'])
            ->assertJsonPath('data.permissions', ['billings.view', 'payments.create']);

        $this->deleteJson("/api/v1/roles/{$role->id}")->assertStatus(422); // masih dipakai
    }
}
