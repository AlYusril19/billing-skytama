<?php

namespace Tests\Feature;

use App\Services\Customer\CustomerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesBillingData;
use Tests\TestCase;

/** Filter "Layanan" di tabel Customer: per paket, per katalog, atau belum punya layanan. */
class CustomerPackageFilterTest extends TestCase
{
    use CreatesBillingData, RefreshDatabase;

    public function test_customers_are_filtered_by_package_catalog_or_without_service(): void
    {
        $this->actingAs($user = $this->makeUser());
        $a = $this->makeService($this->makeCustomer(['name' => 'Andi Paket A']), $user)->package;
        $b = $this->makeService($this->makeCustomer(['name' => 'Budi Paket B']), $user)->package;
        $b->update(['service_catalog_id' => $a->service_catalog_id, 'name' => 'Paket B', 'is_active' => false]);
        $other = $this->makeService($this->makeCustomer(['name' => 'Citra Katalog Lain']), $user)->package;
        $this->makeCustomer(['name' => 'Dedi Tanpa Layanan']);

        $names = fn (string $package, array $extra = []) => app(CustomerService::class)
            ->filter(['package' => $package] + $extra)->pluck('name')->sort()->values()->all();

        $this->assertSame(['Andi Paket A'], $names((string) $a->id));
        $this->assertSame(['Andi Paket A', 'Budi Paket B'], $names('catalog-'.$a->service_catalog_id));
        $this->assertSame(['Citra Katalog Lain'], $names((string) $other->id));
        $this->assertSame(['Dedi Tanpa Layanan'], $names('none'));
        $this->assertSame([], $names((string) $a->id, ['search' => 'Budi']));
        $this->assertCount(4, $names(''));

        $this->get(route('customers.index', ['package' => $b->id]))->assertOk()
            ->assertSee('Budi Paket B')->assertDontSee('Andi Paket A')
            ->assertSee('Paket B (nonaktif)') // masih dipakai, tetap bisa dipilih
            ->assertSee('<option value="'.$b->id.'" selected', false);
        $this->get(route('customers.index', ['package' => 'abc']))->assertSessionHasErrors('package');
    }
}
