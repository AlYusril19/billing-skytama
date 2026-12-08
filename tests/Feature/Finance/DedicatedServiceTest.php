<?php

namespace Tests\Feature\Finance;

use App\Models\Billing;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\RevenueShare;
use App\Models\ServiceCatalog;
use App\Models\ServicePackage;
use App\Models\ServicePackageChange;
use App\Services\Billing\BillingService;
use App\Services\Billing\BillingStatsService;
use App\Services\CustomerService\DedicatedPricing;
use App\Services\RevenueShare\RevenueShareService;

/**
 * Layanan dedicated: harga kesepakatan per pelanggan (pokok + biaya admin % + BHP USO %),
 * upgrade dengan harga baru, dan dikecualikan dari Review Suspend. Mitra reseller: MitraResellerTest. Tanggal tagih 5: siklus November = 5 Nov – 4 Des (30 hari).
 */
class DedicatedServiceTest extends FinanceTestCase
{
    private const COMPONENTS = [
        ['name' => 'Biaya admin', 'type' => 'percent', 'value' => 10, 'basis' => 'base'],
        ['name' => 'BHP USO', 'type' => 'percent', 'value' => 1.75, 'basis' => 'base'],
    ];

    private function dedicatedPackage(string $type = ServiceCatalog::TYPE_DEDICATED, string $name = 'Dedicated 200 Mbps'): ServicePackage
    {
        $catalog = ServiceCatalog::create(['code' => 'DED'.uniqid(), 'name' => 'Dedicated', 'service_type' => $type]);

        return ServicePackage::create([
            'service_catalog_id' => $catalog->id, 'package_code' => 'D'.uniqid(), 'name' => $name,
            'download_speed' => 200, 'upload_speed' => 200, 'monthly_price' => 0, 'is_active' => true,
        ]);
    }

    /** Buat layanan lewat form web (sama seperti admin). */
    private function createService(Customer $customer, ServicePackage $package, array $overrides = []): CustomerService
    {
        $this->post(route('services.store'), array_merge([
            'customer_id' => $customer->id,
            'service_package_id' => $package->id,
            'activation_date' => '2026-06-01',
            'billing_start_date' => '2026-06-01',
            'billing_day' => 5,
            'status' => 'active',
            'base_price' => 5000000,
            'price_components' => self::COMPONENTS,
        ], $overrides))->assertSessionHasNoErrors();

        return CustomerService::where('customer_id', $customer->id)->sole();
    }

    private function api(string $permissions = ''): static
    {
        config(['services.billing_api.key' => 'test-key', 'services.billing_api.permissions' => $permissions]);

        return $this->withHeaders(['X-API-Key' => 'test-key']);
    }

    public function test_pricing_formula_supports_base_subtotal_and_component_basis(): void
    {
        $pricing = app(DedicatedPricing::class);

        // Rumus bawaan pengguna: admin & BHP USO sama-sama dari harga pokok.
        $result = $pricing->compute(5000000, $pricing->normalize(self::COMPONENTS));
        $this->assertSame([500000.0, 87500.0], array_column($result['components'], 'amount'));
        $this->assertEquals(5587500, $result['total']);

        // Rumus custom: BHP USO dari biaya admin, lalu nominal tetap & persen dari subtotal.
        $custom = $pricing->compute(5000000, $pricing->normalize([
            ['name' => 'Biaya admin', 'type' => 'percent', 'value' => 10, 'basis' => 'base'],
            ['name' => 'BHP USO', 'type' => 'percent', 'value' => 1.75, 'basis' => 'biaya_admin'],
            ['name' => 'Materai', 'type' => 'fixed', 'value' => 10000],
            ['name' => 'Fee', 'type' => 'percent', 'value' => 1, 'basis' => 'subtotal'],
            ['name' => '', 'type' => 'percent', 'value' => 50], // baris kosong diabaikan
        ]));
        $this->assertSame([500000.0, 8750.0, 10000.0, 55188.0], array_column($custom['components'], 'amount'));
        $this->assertEquals(5573938, $custom['total']);

        // Default dari konfigurasi (admin 0%, BHP USO 1,75%) bila komponen tidak dikirim.
        $this->assertEquals(5087500, $pricing->fromInput(5000000, null)['total']);
    }

    public function test_dedicated_price_is_per_customer_and_billed_with_breakdown(): void
    {
        $this->travelTo('2026-11-06');
        $package = $this->dedicatedPackage();

        $a = $this->createService($this->makeCustomer(), $package);
        $b = $this->createService($this->makeCustomer(), $package, ['base_price' => 4000000, 'bandwidth_down' => 200, 'bandwidth_up' => 100]);

        // Bandwidth sama (200 Mbps), harga berbeda sesuai kesepakatan.
        $this->assertEquals(5587500, $a->monthly_price);
        $this->assertEquals(4470000, $b->monthly_price);
        $this->assertSame('200/100 Mbps', $b->bandwidthLabel());
        $this->assertTrue($a->isDedicated());

        app(BillingService::class)->generate($this->period(2026, 11));
        $billing = Billing::where('customer_service_id', $a->id)->sole();
        $this->assertEquals(5587500, $billing->total_amount);
        $this->assertEquals(0, $billing->tax, 'tanpa PPN');
        $this->assertEquals(5000000, $billing->price_breakdown['base_price']);
        $this->assertSame('BHP USO', $billing->price_breakdown['components'][1]['name']);

        $this->get(route('billings.invoice', $billing))->assertOk()->assertSee('BHP USO')->assertSee('87.500');
        $this->get(route('billings.show', $billing))->assertOk()->assertSee('Harga pokok kesepakatan');
        $this->api()->getJson(route('api.v1.billings.show', $billing))->assertOk()
            ->assertJsonPath('data.price_breakdown.total', 5587500);
    }

    public function test_dedicated_requires_base_price_and_regular_service_ignores_it(): void
    {
        $this->post(route('services.store'), [
            'customer_id' => $this->makeCustomer()->id, 'service_package_id' => $this->dedicatedPackage()->id,
            'activation_date' => '2026-06-01', 'billing_start_date' => '2026-06-01', 'billing_day' => 5, 'status' => 'pending',
            'monthly_price' => 150000,
        ])->assertSessionHasErrors('base_price');

        $regular = $this->makePackage();
        $service = $this->createService($this->makeCustomer(), $regular, ['status' => 'pending', 'monthly_price' => 150000, 'cashback_amount' => 50000]);
        $this->assertEquals(150000, $service->monthly_price);
        $this->assertNull($service->base_price);
        $this->assertNull($service->cashback_amount, 'cashback hanya untuk mitra');
    }

    public function test_dedicated_upgrade_records_new_price_and_bandwidth_with_prorata(): void
    {
        $this->enableProrate();
        $this->travelTo('2026-11-20');
        $service = $this->createService($this->makeCustomer(), $this->dedicatedPackage(), [
            'price_components' => [['name' => 'BHP USO', 'type' => 'percent', 'value' => 2, 'basis' => 'base']],
            'base_price' => 3000000, 'bandwidth_down' => 200,
            'activation_date' => '2026-11-05', 'billing_start_date' => '2026-11-05',
        ]);
        $this->assertEquals(3060000, $service->monthly_price);
        app(BillingService::class)->generate($this->period(2026, 11));
        $billing = Billing::where('customer_service_id', $service->id)->sole();
        $this->assertEquals(3060000, $billing->total_amount);

        $bigger = $this->dedicatedPackage(name: 'Dedicated 300 Mbps');
        $this->post(route('customers.services.change-package.store', [$service->customer, $service]), [
            'service_package_id' => $bigger->id, 'effective_date' => '2026-11-20',
            'base_price' => 4500000, 'bandwidth_down' => 300, 'bandwidth_up' => 300,
        ])->assertSessionHasNoErrors();

        $service->refresh();
        $this->assertEquals(4590000, $service->monthly_price, 'harga pokok baru + komponen lama (BHP USO 2%)');
        $this->assertEquals(4500000, $service->base_price);
        $this->assertSame(300, $service->bandwidth_down);

        $change = ServicePackageChange::sole();
        $this->assertSame('upgrade', $change->direction);
        $this->assertSame('200/200 Mbps', $change->from_speed);
        $this->assertSame('300/300 Mbps', $change->to_speed);
        $this->assertEquals(3000000, $change->from_breakdown['base_price']);
        $this->assertEquals(4500000, $change->to_breakdown['base_price']);

        // 15 hari × 3.060.000 + 15 hari × 4.590.000, dibagi 30 hari.
        $this->assertEquals(3825000, $billing->fresh()->total_amount);

        // Siklus berikutnya penuh harga baru + rincian baru.
        app(BillingService::class)->generate($this->period(2026, 12));
        $december = Billing::where('customer_service_id', $service->id)->latest('id')->first();
        $this->assertEquals(4590000, $december->total_amount);
        $this->assertEquals(4500000, $december->price_breakdown['base_price']);
        $this->assertSame(300, $december->price_breakdown['bandwidth_down']);

        $this->api()->getJson(route('api.v1.services.package-changes.index', $service))->assertOk()
            ->assertJsonPath('data.0.to_speed', '300/300 Mbps')
            ->assertJsonPath('data.0.to_breakdown.base_price', 4500000);
    }

    public function test_dedicated_is_excluded_from_suspension_review(): void
    {
        $this->travelTo('2026-11-06');
        $dedicated = $this->createService($this->makeCustomer(), $this->dedicatedPackage());
        $regular = $this->makeService($this->makeCustomer(), $this->user);
        $regular->updateQuietly(['activation_date' => '2026-06-01', 'billing_start_date' => '2026-06-01']);
        app(BillingService::class)->generate($this->period(2026, 11));

        $this->travelTo('2026-12-01');
        $candidates = app(BillingStatsService::class)->suspensionCandidates(15)->pluck('id');
        $this->assertTrue($candidates->contains($regular->id));
        $this->assertFalse($candidates->contains($dedicated->id));

        $result = app(BillingService::class)->processSuspensionReview([$dedicated->id, $regular->id], 'suspend');
        $this->assertSame(1, $result['processed']);
        $this->assertStringContainsString('dedicated', $result['skipped'][0]);
        $this->assertSame('active', $dedicated->fresh()->status);
        $this->assertSame('suspended', $regular->fresh()->status);
    }

    public function test_catalog_type_cannot_change_once_used(): void
    {
        $package = $this->dedicatedPackage();
        $this->createService($this->makeCustomer(), $package, ['status' => 'pending']);

        $this->put(route('service-catalogs.update', $package->catalog), [
            'name' => 'Dedicated', 'service_type' => 'broadband', 'is_active' => 1,
        ])->assertSessionHasErrors('service_type');
        $this->assertSame('dedicated', $package->catalog->fresh()->service_type);
    }

    public function test_dedicated_pages_show_breakdown(): void
    {
        $this->travelTo('2026-11-06');
        $service = $this->createService($this->makeCustomer(), $this->dedicatedPackage(), ['bandwidth_down' => 300]);

        $this->get(route('services.create'))->assertOk()->assertSee('Harga Pokok Kesepakatan');
        $this->get(route('customers.show', $service->customer))->assertOk()->assertSee('Dedicated')->assertSee('300/300 Mbps');
        $this->get(route('customers.services.edit', [$service->customer, $service]))->assertOk()->assertSee('Rincian harga kesepakatan')->assertDontSee('Cashback per Bulan');
        $this->get(route('customers.services.change-package', [$service->customer, $service]))->assertOk()->assertSee('BHP USO');
        $this->get(route('service-catalogs.create'))->assertOk()->assertSee('Jenis Layanan')->assertDontSee('Mitra / Reseller');
        $this->get(route('configurations.index'))->assertOk()->assertSee('BHP USO');

        // Dedicated biasa (bukan mitra) tidak pernah mendapat revenue share.
        app(BillingService::class)->generate($this->period(2026, 11));
        $billing = Billing::where('customer_service_id', $service->id)->sole();
        $billing->update(['status' => Billing::STATUS_PAID, 'paid_at' => now()]);
        $this->assertNull(app(RevenueShareService::class)->accrue($billing));
        $this->assertSame(0, RevenueShare::count());
    }
}
