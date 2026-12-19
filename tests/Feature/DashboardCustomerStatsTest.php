<?php

namespace Tests\Feature;

use App\Models\CustomerService;
use App\Models\User;
use App\Services\Customer\CustomerStatsService;
use Spatie\Permission\Models\Role;
use Tests\Feature\Finance\FinanceTestCase;

/**
 * Dashboard: jumlah pelanggan aktif (termasuk isolir), nonaktif di tombol tersendiri,
 * prospek terpisah, filter per desa. Arsip & mitra reseller tidak dihitung.
 */
class DashboardCustomerStatsTest extends FinanceTestCase
{
    private const KEY = 'test-api-key-0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-11 09:00');

        // Sukamaju (ejaan berbeda-beda tetap satu desa): 2 aktif (1 isolir), 1 nonaktif, 1 prospek.
        $this->makeCustomer(['village' => 'Sukamaju', 'name' => 'Aktif Sukamaju', 'installation_date' => '2026-12-05']);
        $isolir = $this->makeCustomer(['village' => ' sukamaju ', 'name' => 'Isolir Sukamaju']);
        $this->makeService($isolir, $this->user, CustomerService::STATUS_SUSPENDED);
        $this->makeCustomer(['village' => 'SUKAMAJU', 'status' => 'inactive', 'name' => 'Putus Sukamaju']);
        $this->makeCustomer(['village' => 'Sukamaju', 'status' => 'prospect']);

        // Bangsri: 1 aktif, 2 nonaktif.
        $this->makeCustomer(['village' => 'Bangsri', 'name' => 'Aktif Bangsri', 'installation_date' => '2026-11-20']);
        $this->makeCustomer(['village' => 'Bangsri', 'status' => 'inactive']);
        $this->makeCustomer(['village' => 'Bangsri', 'status' => 'inactive']);

        // Tanpa desa: 1 aktif.
        $this->makeCustomer(['village' => null, 'name' => 'Tanpa Desa']);

        // Tidak dihitung: diarsipkan (aktif & isolir) dan mitra reseller.
        $archived = $this->makeCustomer(['village' => 'Sukamaju']);
        $this->makeService($archived, $this->user, CustomerService::STATUS_SUSPENDED);
        $archived->delete();
        $this->makeCustomer(['village' => 'Sukamaju', 'is_mitra' => true]);
    }

    public function test_counts_per_village_exclude_archived_and_mitra(): void
    {
        $stats = app(CustomerStatsService::class);

        $this->assertSame(['active' => 4, 'isolir' => 1, 'inactive' => 3, 'prospect' => 1, 'new_this_month' => 1, 'total' => 8], $stats->summary());
        $this->assertSame(['active' => 2, 'isolir' => 1, 'inactive' => 1, 'prospect' => 1, 'new_this_month' => 1, 'total' => 4], $stats->summary('sukamaju'));
        $this->assertSame(['active' => 1, 'isolir' => 0, 'inactive' => 2, 'prospect' => 0, 'new_this_month' => 0, 'total' => 3], $stats->summary('bangsri'));
        $this->assertSame(1, $stats->summary(CustomerStatsService::NO_VILLAGE)['active']);
        $this->assertSame(0, $stats->summary('tidak-ada')['total']);

        // Urut nama, "Tanpa desa" paling akhir; nama = ejaan yang paling sering dipakai.
        $this->assertSame(['Bangsri', 'Sukamaju', '(Tanpa desa)'], $stats->byVillage()->pluck('name')->all());
    }

    public function test_dashboard_shows_active_main_number_and_inactive_in_separate_button(): void
    {
        $response = $this->get(route('billings.dashboard'))->assertOk();

        $response->assertSee('Pelanggan aktif')
            ->assertSee('data-testid="customers-active">4<', false)
            ->assertSee('3 normal')
            ->assertSee('1 isolir')
            ->assertSee('+1 baru')
            ->assertSee('data-bs-target="#dash-inactive"', false)
            ->assertSee('Lihat daftar nonaktif (3)')
            ->assertSee('Aktif per desa')
            ->assertSee('data-village-search', false)
            // Tautan ke daftar pelanggan terfilter desa + status.
            ->assertSee(e(route('customers.index', ['status' => 'inactive', 'village' => 'bangsri'])), false)
            ->assertSee(e(route('customers.index', ['status' => 'active', 'village' => 'sukamaju'])), false);
    }

    public function test_dashboard_village_filter(): void
    {
        $response = $this->get(route('billings.dashboard', ['village' => 'bangsri']))->assertOk();

        $response->assertSee('Desa Bangsri')
            ->assertSee('data-testid="customers-active">1<', false)
            ->assertSee('Lihat daftar nonaktif (2)')
            ->assertSee('<option value="bangsri" selected', false)
            ->assertSee('peringkat')
            ->assertSee('class="dash-village is-current"', false);
    }

    public function test_customer_list_filters_by_village_key(): void
    {
        $this->get(route('customers.index', ['village' => 'sukamaju', 'status' => 'active']))->assertOk()
            ->assertSee('Aktif Sukamaju')
            ->assertSee('Isolir Sukamaju')
            ->assertDontSee('Putus Sukamaju')
            ->assertDontSee('Aktif Bangsri');

        $this->get(route('customers.index', ['village' => '-']))->assertOk()
            ->assertSee('Tanpa Desa')
            ->assertDontSee('Aktif Sukamaju');
    }

    public function test_customer_stats_hidden_without_customer_permission(): void
    {
        $role = Role::create(['name' => 'keuangan', 'guard_name' => 'web']);
        $role->givePermissionTo('billings.view');
        $finance = User::factory()->withBillingRole('keuangan')->create();

        $this->actingAs($finance)->get(route('billings.dashboard'))->assertOk()
            ->assertDontSee('Pelanggan aktif')
            ->assertDontSee('dash-inactive');
    }

    public function test_api_customer_stats_and_village_filter(): void
    {
        config(['services.billing_api.key' => self::KEY, 'services.billing_api.permissions' => 'customers.view']);
        $api = $this->withHeaders(['X-API-Key' => self::KEY]);

        $api->getJson('/api/v1/customers/stats')->assertOk()
            ->assertJsonPath('data.summary', ['active' => 4, 'isolir' => 1, 'inactive' => 3, 'prospect' => 1, 'new_this_month' => 1, 'total' => 8])
            ->assertJsonPath('data.villages.0', ['key' => 'bangsri', 'name' => 'Bangsri', 'active' => 1, 'isolir' => 0, 'inactive' => 2, 'prospect' => 0, 'new_this_month' => 0]);

        $api->getJson('/api/v1/customers/stats?village=sukamaju')->assertOk()
            ->assertJsonPath('data.village', 'sukamaju')
            ->assertJsonPath('data.summary.active', 2);

        $api->getJson('/api/v1/customers?village=bangsri&status=inactive')->assertOk()
            ->assertJsonCount(2, 'data');

        config(['services.billing_api.permissions' => 'billings.view']);
        $this->withHeaders(['X-API-Key' => self::KEY])->getJson('/api/v1/customers/stats')->assertForbidden();
    }
}
