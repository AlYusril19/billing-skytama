<?php

namespace Tests\Feature;

use App\Models\CustomerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/**
 * Dua pintu tambah layanan:
 * - menu Layanan Pelanggan → pilih customer di form,
 * - tombol di customer → customer terkunci.
 */
class CustomerServiceFlowTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->makeUser());
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'service_package_id' => $this->makePackage()->id,
            'activation_date' => '2026-11-01',
            'billing_start_date' => '2026-11-01',
            'billing_day' => 5,
            'monthly_price' => 150000,
            'installation_fee' => 0,
            'status' => 'active',
        ], $overrides);
    }

    public function test_service_can_be_saved_with_empty_installation_fee_and_notes(): void
    {
        $customer = $this->makeCustomer();

        $this->post(route('customers.services.store', $customer), $this->payload(['installation_fee' => '', 'notes' => '']))
            ->assertSessionHasNoErrors();

        $service = CustomerService::sole();
        $this->assertEquals(0, $service->installation_fee);

        $this->put(route('customers.services.update', [$customer, $service]), $this->payload([
            'service_package_id' => $service->service_package_id, 'installation_fee' => '',
        ]))->assertSessionHasNoErrors();

        $this->assertEquals(0, $service->fresh()->installation_fee);
    }

    public function test_menu_create_form_lets_user_pick_customer(): void
    {
        $andi = $this->makeCustomer(['name' => 'Andi']);
        $archived = $this->makeCustomer(['name' => 'Arsip Lama']);
        $archived->delete();

        $this->get(route('services.create'))
            ->assertOk()
            ->assertSee('name="customer_id"', false)
            ->assertSee('Andi')
            ->assertDontSee('Arsip Lama');

        // Pelanggan dari URL langsung terpilih; data untuk tampilan & pencarian Select2 ikut dikirim.
        $andi->update(['alias' => 'Pak Andi toko']);
        $html = $this->get(route('services.create', ['customer_id' => $andi->id]))->assertOk()
            ->assertSee('js-customer-select', false)
            ->assertSee('data-alias="Pak Andi toko"', false)
            ->assertDontSee('id="customer-filter"', false)
            ->getContent();
        $this->assertMatchesRegularExpression('/<option value="'.$andi->id.'"[^>]*\sselected/s', $html);
    }

    public function test_menu_store_requires_customer_and_saves_for_chosen_customer(): void
    {
        $customer = $this->makeCustomer();

        $this->post(route('services.store'), $this->payload())
            ->assertSessionHasErrors('customer_id');

        $archived = $this->makeCustomer();
        $archived->delete();
        $this->post(route('services.store'), $this->payload(['customer_id' => $archived->id]))
            ->assertSessionHasErrors('customer_id');

        $this->post(route('services.store'), $this->payload(['customer_id' => $customer->id]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('customers.show', $customer));

        $this->assertSame($customer->id, CustomerService::sole()->customer_id);
    }

    public function test_customer_create_form_locks_customer(): void
    {
        $customer = $this->makeCustomer(['name' => 'Budi Terkunci']);
        $other = $this->makeCustomer();

        $this->get(route('customers.services.create', $customer))
            ->assertOk()
            ->assertSee('Budi Terkunci')
            ->assertDontSee('name="customer_id"', false);

        // customer_id yang diselipkan diabaikan; tetap customer dari URL.
        $this->post(route('customers.services.store', $customer), $this->payload(['customer_id' => $other->id]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('customers.show', $customer));

        $this->assertSame($customer->id, CustomerService::sole()->customer_id);
    }

    public function test_customer_list_links_directly_to_locked_add_service_form(): void
    {
        $customer = $this->makeCustomer();

        $this->get(route('customers.index'))
            ->assertSee(route('customers.services.create', $customer), false);
    }

    public function test_service_list_filters(): void
    {
        $user = auth()->user();
        $this->makeService($this->makeCustomer(['name' => 'Andi']), $user);
        $this->makeService($this->makeCustomer(['name' => 'Siti']), $user, 'suspended');

        $this->get(route('services.index'))->assertOk()->assertSee('Andi')->assertSee('Siti');
        $this->get(route('services.index', ['search' => 'Andi']))->assertSee('Andi')->assertDontSee('Siti');
        $this->get(route('services.index', ['status' => 'suspended']))->assertSee('Siti')->assertDontSee('Andi');
    }

    public function test_edit_service_keeps_values_and_saves(): void
    {
        $user = auth()->user();
        $customer = $this->makeCustomer();
        $service = $this->makeService($customer, $user);

        $this->get(route('customers.services.edit', [$customer, $service]))
            ->assertOk()
            ->assertSee('value="150000"', false);

        // Layanan berjalan: paket & harga diubah lewat Ubah Paket, bukan form edit.
        $this->put(route('customers.services.update', [$customer, $service]), $this->payload(['monthly_price' => 175000]))
            ->assertSessionHasErrors('monthly_price');
        $this->assertSame('150000.00', $service->fresh()->monthly_price);

        $this->put(route('customers.services.update', [$customer, $service]), $this->payload([
            'service_package_id' => $service->service_package_id, 'monthly_price' => 150000, 'notes' => 'Catatan baru',
        ]))->assertSessionHasNoErrors()->assertRedirect(route('customers.show', $customer));

        $this->assertSame('Catatan baru', $service->fresh()->notes);
    }

    public function test_customer_can_only_have_one_service(): void
    {
        $user = auth()->user();
        $customer = $this->makeCustomer();
        $service = $this->makeService($customer, $user);

        // Halaman & simpan dari customer: diarahkan kembali dengan pesan.
        $this->get(route('customers.services.create', $customer))
            ->assertRedirect(route('customers.show', $customer))
            ->assertSessionHas('error', fn ($m) => str_contains($m, $service->service_number));
        $this->post(route('customers.services.store', $customer), $this->payload())
            ->assertRedirect(route('customers.show', $customer));

        // Menu Layanan (pilih customer): ditolak di validasi, customer tidak muncul di pilihan.
        $this->get(route('services.create'))->assertOk()->assertDontSee($customer->customer_code.')', false);
        $this->post(route('services.store'), $this->payload(['customer_id' => $customer->id]))
            ->assertSessionHasErrors('customer_id');

        $this->assertSame(1, $customer->services()->count());

        // Model menolak layanan kedua dari jalur mana pun.
        $this->expectException(\DomainException::class);
        $this->makeService($customer, $user);
    }

    public function test_terminated_service_is_reactivated_instead_of_adding_a_new_one(): void
    {
        $user = auth()->user();
        $customer = $this->makeCustomer();
        $service = $this->makeService($customer, $user, 'terminated');

        $this->get(route('customers.show', $customer))->assertOk()
            ->assertDontSee(route('customers.services.create', $customer), false);

        $this->put(route('customers.services.update', [$customer, $service]), $this->payload([
            'service_package_id' => $service->service_package_id, 'monthly_price' => 150000, 'status' => 'active',
        ]))->assertSessionHasNoErrors();

        $this->assertSame('active', $service->fresh()->status);
        $this->assertSame($service->service_number, $customer->service()->first()->service_number);
    }
}
