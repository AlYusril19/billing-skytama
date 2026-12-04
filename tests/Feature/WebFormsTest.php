<?php

namespace Tests\Feature;

use App\Models\Configuration;
use App\Models\Customer;
use App\Models\ServiceCatalog;
use App\Models\ServicePackage;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/**
 * Alur form web yang dipakai operator sehari-hari.
 */
class WebFormsTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ConfigurationSeeder::class);
        $this->actingAs($this->makeUser());
    }

    private function customerPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
            'nik' => '3507000000000001',
            'google_maps_url' => 'https://maps.google.com/?q=-7.55,112.47',
            'address' => 'Jl. Mawar 1',
            'status' => 'prospect',
            'village' => 'Kalikatir',
            'latitude' => '-7.55',
            'longitude' => '112.47',
            'installation_date' => '2026-11-01',
        ], $overrides);
    }

    public function test_nik_must_be_unique_including_archived_customers(): void
    {
        $existing = $this->makeCustomer(['nik' => '3507000000000099']);
        $archived = $this->makeCustomer(['nik' => '3507000000000098']);
        $archived->delete();

        foreach (['3507000000000099', '3507000000000098'] as $nik) {
            $this->post(route('customers.store'), $this->customerPayload(['nik' => $nik]))
                ->assertSessionHasErrors(['nik' => 'NIK sudah dipakai customer lain (termasuk arsip).']);
        }

        // Ubah customer dengan NIK miliknya sendiri tetap boleh; NIK customer lain ditolak.
        $this->put(route('customers.update', $existing), $this->customerPayload(['nik' => '3507000000000099']))
            ->assertSessionHasNoErrors();
        $other = $this->makeCustomer(['nik' => '3507000000000097']);
        $this->put(route('customers.update', $other), $this->customerPayload(['nik' => '3507000000000099']))
            ->assertSessionHasErrors('nik');
    }

    public function test_npwp_must_be_unique_but_phone_may_be_empty_or_shared(): void
    {
        $this->makeCustomer(['phone' => '0857-1234-5678', 'npwp' => '01.234.567.8-901.000']);

        // No. HP boleh sama (format apa pun) dan boleh kosong.
        $this->post(route('customers.store'), $this->customerPayload(['nik' => '3507000000000201', 'phone' => '+62 857 1234 5678']))
            ->assertSessionHasNoErrors();
        $this->post(route('customers.store'), $this->customerPayload(['nik' => '3507000000000205', 'phone' => '']))
            ->assertSessionHasNoErrors();
        $this->assertNull(Customer::where('nik', '3507000000000205')->value('phone'));

        $this->post(route('customers.store'), $this->customerPayload(['nik' => '3507000000000202', 'npwp' => '012345678901000']))
            ->assertSessionHasErrors(['npwp' => 'NPWP sudah dipakai customer lain (termasuk arsip).']);

        // NPWP "-" berarti kosong: boleh dipakai banyak customer.
        foreach (['3507000000000203', '3507000000000204'] as $i => $nik) {
            $this->post(route('customers.store'), $this->customerPayload(['nik' => $nik, 'phone' => '08130000000'.$i, 'npwp' => '-']))
                ->assertSessionHasNoErrors();
        }
        $this->assertSame(2, Customer::whereIn('nik', ['3507000000000203', '3507000000000204'])->whereNull('npwp')->count());
    }

    public function test_customer_table_shows_package_and_service_page_puts_customer_detail_in_actions(): void
    {
        $customer = $this->makeCustomer();
        $service = $this->makeService($customer, auth()->user());

        $this->get(route('customers.index'))
            ->assertOk()
            ->assertSee($service->package->name)
            ->assertDontSee(route('customers.services.create', $customer), false);

        $this->get(route('customers.services.index', $customer))
            ->assertOk()
            ->assertSee('Kembali')
            ->assertSee('Detail customer')
            ->assertSee(route('customers.show', $customer), false);
    }

    public function test_customer_action_pages_go_back_to_the_customer_table_with_its_filters(): void
    {
        $customer = $this->makeCustomer();
        $this->makeService($customer, auth()->user());
        $listUrl = route('customers.index', ['page' => 1, 'search' => 'Customer']);

        $this->get($listUrl)->assertOk();

        foreach ([
            route('customers.show', $customer),
            route('customers.edit', $customer),
            route('customers.services.index', $customer),
            route('customers.billing-history', $customer),
            route('customers.outstanding', $customer),
        ] as $page) {
            $this->get($page)->assertOk()->assertSee('href="'.e($listUrl).'"', false);
        }

        // Tanpa riwayat tabel: kembali ke tabel customer biasa (bukan halaman detail).
        $this->flushSession();
        $this->get(route('customers.edit', $customer))->assertOk()
            ->assertSee('href="'.route('customers.index').'"', false);
    }

    public function test_customer_can_be_created_from_web_form_with_every_status(): void
    {
        foreach (array_keys(Customer::STATUSES) as $i => $status) {
            $this->post(route('customers.store'), $this->customerPayload([
                'name' => "Customer {$status}",
                'nik' => sprintf('35070000000001%02d', $i),
                'phone' => sprintf('0812345678%02d', $i),
                'status' => $status,
            ]))->assertSessionHasNoErrors();
        }

        $this->assertSame(3, Customer::count());
    }

    public function test_customer_can_be_edited_from_web_form(): void
    {
        $customer = $this->makeCustomer(['address' => 'Jl. Lama & Co']);

        $this->get(route('customers.edit', $customer))
            ->assertOk()
            ->assertSee('Jl. Lama &amp; Co', false)       // tidak di-escape ganda
            ->assertDontSee('&amp;amp;', false);

        $this->put(route('customers.update', $customer), $this->customerPayload(['status' => 'inactive']))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame('inactive', $customer->fresh()->status);
        $this->assertSame('Jl. Mawar 1', $customer->fresh()->address);
    }

    /** Browser mengirim kolom opsional yang kosong sebagai '' (→ null). */
    private function emptyOptionalFields(): array
    {
        return array_merge(array_fill_keys([
            'company', 'pic', 'npwp', 'email', 'village', 'latitude', 'longitude',
            'installation_location', 'installation_date', 'notes',
        ], ''), [
            // Wajib diisi (bukan kolom opsional).
            'nik' => '3507000000000002',
            'google_maps_url' => 'https://maps.google.com/?q=-7.55,112.47',
        ]);
    }

    public function test_customer_nik_and_google_maps_url_are_required_but_phone_is_optional(): void
    {
        $this->post(route('customers.store'), $this->customerPayload([
            'nik' => '', 'phone' => '', 'google_maps_url' => '',
        ]))->assertSessionHasErrors(['nik', 'google_maps_url'])->assertSessionDoesntHaveErrors('phone');

        $customer = $this->makeCustomer();
        $this->put(route('customers.update', $customer), $this->customerPayload(['nik' => '', 'google_maps_url' => '']))
            ->assertSessionHasErrors(['nik', 'google_maps_url']);

        $this->assertSame(1, Customer::count());
    }

    public function test_customer_can_be_saved_with_every_optional_field_empty(): void
    {
        $this->post(route('customers.store'), array_merge($this->emptyOptionalFields(), [
            'name' => 'Hanya Wajib', 'phone' => '0811', 'address' => 'Jl. A', 'status' => 'prospect',
        ]))->assertSessionHasNoErrors()->assertRedirect(route('customers.index'));

        $customer = Customer::sole();
        $this->assertNull($customer->installation_location);
        $this->get(route('customers.show', $customer))->assertOk();
        $this->get(route('customers.edit', $customer))->assertOk();

        // Edit: kolom opsional yang sebelumnya terisi dikosongkan lagi.
        $filled = $this->makeCustomer(['installation_location' => 'Rumah', 'installation_date' => '2026-11-01', 'email' => 'a@b.test']);
        $this->put(route('customers.update', $filled), array_merge($this->emptyOptionalFields(), [
            'nik' => $filled->nik, 'name' => $filled->name, 'phone' => $filled->phone, 'address' => 'Jl. B', 'status' => 'active',
        ]))->assertSessionHasNoErrors();

        $this->assertNull($filled->fresh()->installation_location);
        $this->assertNull($filled->fresh()->installation_date);
    }

    public function test_customer_values_too_large_for_the_columns_are_rejected_by_validation(): void
    {
        $this->post(route('customers.store'), $this->customerPayload([
            'npwp' => str_repeat('1', 26),
            'email' => str_repeat('a', 250).'@b.test',
            'latitude' => '1000',
            'longitude' => '-200',
            'installation_location' => str_repeat('x', 256),
        ]))->assertSessionHasErrors(['npwp', 'email', 'latitude', 'longitude', 'installation_location']);

        $this->assertSame(0, Customer::count());
    }

    public function test_invalid_customer_status_shows_error_on_field(): void
    {
        $this->from(route('customers.create'))
            ->post(route('customers.store'), $this->customerPayload(['status' => 'pending']))
            ->assertSessionHasErrors('status');

        $this->get(route('customers.create'))
            ->assertSee('aria-invalid="true"', false);
    }

    public function test_customer_list_search_and_status_filter_work(): void
    {
        $this->makeCustomer(['name' => 'Andi Wijaya', 'status' => 'active']);
        $this->makeCustomer(['name' => 'Siti Aminah', 'status' => 'prospect']);

        $this->get(route('customers.index', ['search' => 'Andi']))
            ->assertSee('Andi Wijaya')
            ->assertDontSee('Siti Aminah');

        $this->get(route('customers.index', ['status' => 'prospect']))
            ->assertSee('Siti Aminah')
            ->assertDontSee('Andi Wijaya');
    }

    public function test_customer_list_has_working_actions_and_no_dead_links(): void
    {
        $customer = $this->makeCustomer();

        $this->get(route('customers.index'))
            ->assertSee(route('customers.show', $customer), false)
            ->assertSee(route('customers.services.index', $customer), false)
            ->assertSee(route('customers.edit', $customer), false)
            ->assertDontSee('href="#"', false);
    }

    public function test_configuration_can_be_saved_and_rejects_invalid_values(): void
    {
        $this->put(route('configurations.update'), ['configurations' => [
            'billing_mode' => 'per_service',
            'billing_day' => '10',
            'auto_generate_enabled' => '1',
            'auto_generate_day' => '2',
        ]])->assertSessionHasNoErrors();

        $this->assertSame('per_service', Configuration::where('key', 'billing_mode')->value('value'));
        $this->assertSame('1', Configuration::where('key', 'auto_generate_enabled')->value('value'));

        $this->from(route('configurations.index'))
            ->put(route('configurations.update'), ['configurations' => [
                'billing_mode' => 'ngawur',
                'billing_day' => '31',
            ]])
            ->assertSessionHasErrors(['configurations.billing_mode', 'configurations.billing_day']);

        $this->get(route('configurations.index'))
            ->assertOk()
            ->assertSee('Per layanan');
    }

    public function test_catalog_and_package_can_be_managed_from_web_forms(): void
    {
        $this->get(route('service-catalogs.create'))
            ->assertOk()
            ->assertSee('Nama Katalog')
            ->assertDontSee('Kecepatan Unduh');

        $this->post(route('service-catalogs.store'), [
            'name' => 'Broadband Rumah',
            'is_active' => 1,
        ])->assertRedirect(route('service-catalogs.index'));

        $catalog = ServiceCatalog::where('name', 'Broadband Rumah')->sole();

        $this->get(route('service-catalogs.index'))
            ->assertOk()
            ->assertSee('Broadband Rumah')
            ->assertSee('<th scope="col">Katalog</th>', false);

        $this->get(route('service-packages.create'))->assertOk()->assertSee('Kecepatan Unduh');

        $this->post(route('service-packages.store'), [
            'service_catalog_id' => $catalog->id,
            'name' => 'Home 30',
            'download_speed' => 30,
            'upload_speed' => 10,
            'monthly_price' => 200000,
            'installation_fee' => '',
            'is_active' => 0,
        ])->assertSessionHasNoErrors()->assertRedirect(route('service-packages.index'));

        $package = ServicePackage::where('name', 'Home 30')->sole();
        $this->assertFalse($package->is_active);
        $this->assertEquals(0, $package->installation_fee);

        $this->get(route('service-packages.index'))
            ->assertOk()
            ->assertSee('Home 30')
            ->assertSee('Rp 200.000')
            ->assertSee('Gratis');

        $this->get(route('service-packages.edit', $package))
            ->assertOk()
            ->assertSee($package->package_code);
    }
}
