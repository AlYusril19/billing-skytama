<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Services\Customer\CustomerCodeGenerator;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/** Format kode pelanggan diatur admin di Konfigurasi → Kode Pelanggan. */
class CustomerCodeFormatTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConfigurationSeeder::class);
        $this->actingAs($this->makeUser());
    }

    private function storeCustomer(string $nik): Customer
    {
        $this->post(route('customers.store'), [
            'name' => 'Pelanggan '.$nik, 'nik' => $nik, 'address' => 'Jl. Mawar 1', 'status' => 'prospect',
            'google_maps_url' => 'https://maps.google.com/?q=-7.55,112.47',
        ])->assertSessionHasNoErrors();

        return Customer::where('nik', $nik)->sole();
    }

    private function configure(array $values)
    {
        return $this->put(route('configurations.update'), ['configurations' => $values]);
    }

    public function test_default_format_keeps_the_old_cus_numbering(): void
    {
        $this->assertSame('CUS000001', $this->storeCustomer('3507000000000001')->customer_code);
        $this->assertSame('CUS000002', $this->storeCustomer('3507000000000002')->customer_code);
    }

    public function test_admin_sets_prefix_pattern_digits_and_start_number(): void
    {
        $this->travelTo('2026-12-06 10:00');
        $this->storeCustomer('3507000000000001'); // CUS000001 tetap

        $this->configure([
            'customer_code_prefix' => 'sky', 'customer_code_format' => '{PREFIX}-{TH}{BULAN}-{NOMOR}',
            'customer_code_digits' => '4', 'customer_code_start' => '1001', 'customer_code_reset' => 'never',
        ])->assertSessionHasNoErrors();

        $this->get(route('configurations.index'))->assertOk()->assertSee('Kode Pelanggan')->assertSee('SKY-2612-1001');

        $this->assertSame('SKY-2612-1001', $this->storeCustomer('3507000000000002')->customer_code);
        $this->assertSame('SKY-2612-1002', $this->storeCustomer('3507000000000003')->customer_code);
        $this->assertSame('CUS000001', Customer::where('nik', '3507000000000001')->value('customer_code'), 'kode lama tidak berubah');
    }

    public function test_monthly_reset_restarts_from_start_number(): void
    {
        $this->configure([
            'customer_code_prefix' => 'NET', 'customer_code_format' => '{PREFIX}{TAHUN}{BULAN}{NOMOR}',
            'customer_code_digits' => '3', 'customer_code_start' => '1', 'customer_code_reset' => 'monthly',
        ])->assertSessionHasNoErrors();

        $this->travelTo('2026-12-20 10:00');
        $this->assertSame('NET202612001', $this->storeCustomer('3507000000000001')->customer_code);
        $this->assertSame('NET202612002', $this->storeCustomer('3507000000000002')->customer_code);
        $this->travelTo('2027-01-02 10:00');
        $this->assertSame('NET202701001', $this->storeCustomer('3507000000000003')->customer_code);
    }

    public function test_existing_codes_are_never_reused(): void
    {
        $this->makeCustomer(['customer_code' => 'CUS000001']);

        $this->assertSame('CUS000002', $this->storeCustomer('3507000000000002')->customer_code);
    }

    public function test_invalid_settings_are_rejected(): void
    {
        $this->configure(['customer_code_format' => '{PREFIX}-ABC'])->assertSessionHasErrors('configurations.customer_code_format');
        $this->configure(['customer_code_format' => '{PREFIX} {NOMOR}'])->assertSessionHasErrors('configurations.customer_code_format');
        $this->configure(['customer_code_format' => '{NOMOR}{NOMOR}'])->assertSessionHasErrors('configurations.customer_code_format');
        $this->configure(['customer_code_prefix' => 'SKY NET'])->assertSessionHasErrors('configurations.customer_code_prefix');
        $this->configure(['customer_code_prefix' => '', 'customer_code_format' => '{PREFIX}{NOMOR}'])
            ->assertSessionHasErrors('configurations.customer_code_format');
        $this->configure(['customer_code_digits' => '2'])->assertSessionHasErrors('configurations.customer_code_digits');
        $this->configure(['customer_code_prefix' => 'ABCDEFGHIJ', 'customer_code_format' => '{PREFIX}-{TAHUN}-{BULAN}-{PREFIX}-{NOMOR}', 'customer_code_digits' => '10'])
            ->assertSessionHasErrors('configurations.customer_code_format');

        // Tanpa prefix boleh, asal pola tidak memakai {PREFIX}.
        $this->configure(['customer_code_prefix' => '', 'customer_code_format' => 'P{TH}{NOMOR}'])->assertSessionHasNoErrors();
        $this->assertSame(CustomerCodeGenerator::DEFAULTS['customer_code_digits'], (string) app(CustomerCodeGenerator::class)->settings()['digits']);
    }
}
