<?php

namespace Tests\Feature\Search;

use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\CollectionAssignment;
use App\Models\Collector;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\NetworkRouter;
use App\Models\Payment;
use App\Models\ServiceCatalog;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Finance\FinanceTestCase;

/** Pencarian menyeluruh di bar atas: isi tiap kelompok dan penyaringan per hak akses. */
class GlobalSearchTest extends FinanceTestCase
{
    private Customer $customer;

    private CustomerService $service;

    private Billing $billing;

    private BillingPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = $this->makeCustomer(['name' => 'Zulaikha Rahma', 'alias' => 'Bu Zul', 'phone' => '081299887766']);
        $this->service = $this->makeService($this->customer, $this->user);
        $this->period = $this->makePeriod($this->user);
        $this->billing = $this->bill($this->service, 'INVZ0001');
    }

    private function bill(CustomerService $service, string $number): Billing
    {
        return Billing::create([
            'billing_period_id' => $this->period->id, 'customer_id' => $service->customer_id, 'customer_service_id' => $service->id,
            'invoice_number' => $number, 'customer_name' => $service->customer->name, 'service_number' => $service->service_number,
            'package_name' => 'Paket 20 Mbps', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'monthly_price' => 150000, 'total_amount' => 150000, 'due_date' => '2026-11-20', 'status' => 'unpaid',
        ]);
    }

    private function find(string $term): TestResponse
    {
        return $this->getJson(route('search', ['q' => $term]))->assertOk();
    }

    /** @return array<string, array> */
    private function results(string $term): array
    {
        return collect($this->find($term)->json('groups'))->keyBy('key')->all();
    }

    public function test_one_name_finds_customer_service_invoice_and_payment(): void
    {
        Payment::create(['billing_id' => $this->billing->id, 'amount' => 50000, 'payment_date' => '2026-11-12', 'payment_method' => 'cash', 'created_by' => $this->user->id]);

        $groups = $this->results('zulaikha');

        $this->assertSame(route('customers.show', $this->customer), $groups['customers']['items'][0]['url']);
        $this->assertSame('Zulaikha Rahma (Bu Zul)', $groups['customers']['items'][0]['title']);
        $this->assertSame($this->service->service_number, $groups['services']['items'][0]['title']);
        $this->assertSame('INVZ0001', $groups['billings']['items'][0]['title']);
        $this->assertStringContainsString('Belum lunas', $groups['billings']['items'][0]['subtitle']);
        $this->assertSame('Rp 50.000 dari Zulaikha Rahma', $groups['payments']['items'][0]['title']);
    }

    public function test_finds_network_users_and_guides(): void
    {
        $this->service->connection()->updateOrCreate([], ['pppoe_username' => 'dlm14-zul', 'ip_address' => '10.9.8.7']);
        NetworkRouter::create(['name' => 'Router Dlanggu', 'host' => '10.0.0.77', 'port' => 443, 'username' => 'api', 'password' => 'x']);
        $staff = User::factory()->withBillingRole('operator')->create(['name' => 'Wiranto Staf']);

        $this->assertSame('dlm14-zul', $this->results('dlm14')['connections']['items'][0]['title']);
        $this->assertSame('dlm14-zul', $this->results('10.9.8')['connections']['items'][0]['title']);
        $this->assertSame('Router Dlanggu', $this->results('dlanggu')['routers']['items'][0]['title']);
        $this->assertSame(route('users.edit', $staff), $this->results('wiranto')['users']['items'][0]['url']);
        $this->assertStringContainsString('/panduan/', $this->results('jatuh tempo')['guides']['items'][0]['url']);
    }

    /** Semua kelompok ikut dicari untuk superadmin; tautan setiap hasil bisa dibuka. */
    public function test_result_links_open(): void
    {
        foreach ($this->results('zul') as $group) {
            foreach ($group['items'] as $item) {
                $this->get($item['url'])->assertOk();
            }
        }
    }

    public function test_more_link_only_when_results_are_cut(): void
    {
        $this->assertNull($this->results('zulaikha')['customers']['more']);

        foreach (range(1, 6) as $i) {
            $this->makeCustomer(['name' => "Pelanggan Zulaikha $i"]);
        }
        $group = $this->results('zulaikha')['customers'];
        $this->assertCount(4, $group['items']);
        $this->assertSame(7, $group['total']);
        $this->assertSame(route('customers.index', ['search' => 'zulaikha']), $group['more']);
        $this->assertSame('Zulaikha Rahma (Bu Zul)', $group['items'][0]['title'], 'nama yang berawalan kata itu lebih dulu');
    }

    public function test_cashier_only_gets_the_counter(): void
    {
        $this->actingAs(User::factory()->withBillingRole('kasir')->create());

        $groups = $this->results('zulaikha');
        $this->assertSame(['cashier'], array_keys($groups));
        $this->assertSame(route('cashier.index', ['pelanggan' => $this->customer->id]), $groups['cashier']['items'][0]['url']);
        $this->assertArrayNotHasKey('billings', $this->results('INVZ0001'));
    }

    public function test_collector_only_finds_own_tasks(): void
    {
        $field = User::factory()->withBillingRole('kolektif')->create();
        Collector::create(['user_id' => $field->id, 'is_active' => true]);
        $other = $this->makeCustomer(['name' => 'Zulaikha Lain']);
        $this->makeService($other, $this->user);
        $task = CollectionAssignment::create([
            'billing_period_id' => $this->period->id, 'customer_id' => $this->customer->id, 'customer_service_id' => $this->service->id,
            'collector_user_id' => $field->id, 'source' => 'manual', 'responsibility_amount' => 150000, 'assigned_at' => now(),
        ]);

        $groups = $this->actingAs($field)->results('zulaikha');
        $this->assertSame(['tasks'], array_keys($groups));
        $this->assertCount(1, $groups['tasks']['items']);
        $this->assertSame(route('collection.my.show', $task), $groups['tasks']['items'][0]['url']);
    }

    public function test_mitra_account_only_finds_own_invoices(): void
    {
        $account = User::factory()->withoutAccess()->create(['role' => 'mitra']);
        $mitra = $this->makeCustomer(['name' => 'CV Mitra Zul', 'is_mitra' => true, 'mitra_user_id' => $account->id]);
        $service = $this->makeService($mitra, $this->user);
        $service->package->catalog->forceFill(['service_type' => ServiceCatalog::TYPE_MITRA])->save();
        $this->bill($service, 'INVZ0002');

        $groups = $this->actingAs($account->fresh())->results('INVZ');
        $this->assertSame(['billings'], array_keys($groups));
        $this->assertSame(['INVZ0002'], array_column($groups['billings']['items'], 'title'));
        $this->assertSame([], $this->results('zulaikha'));
    }

    public function test_short_query_guest_and_length_limit(): void
    {
        $this->assertSame([], $this->results('z'));
        $this->getJson(route('search', ['q' => str_repeat('a', 101)]))->assertStatus(422);

        auth()->logout();
        $this->getJson(route('search', ['q' => 'zulaikha']))->assertUnauthorized();
    }

    public function test_results_page_escapes_input_and_lists_groups(): void
    {
        $this->get(route('search', ['q' => 'zulaikha']))->assertOk()
            ->assertSee('<mark>Zulaikha</mark> Rahma', false)->assertSee('INVZ0001')->assertSee('data-search-page="zulaikha"', false);
        $this->get(route('search', ['q' => '<script>alert(1)</script>']))->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)->assertSee('Tidak ada hasil');
        $this->get(route('search'))->assertOk();
    }

    public function test_every_page_has_the_search_box_and_floating_theme_button(): void
    {
        $this->get(route('billings.dashboard'))->assertOk()
            ->assertSee('data-global-search', false)->assertSee('class="theme-fab d-print-none"', false);
        $this->actingAs(User::factory()->withBillingRole('kasir')->create())
            ->get(route('cashier.index'))->assertOk()->assertSee('data-global-search', false);
    }
}
