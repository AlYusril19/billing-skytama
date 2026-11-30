<?php

namespace Tests\Feature\Finance;

use App\Models\Billing;
use App\Models\ServicePackage;
use App\Models\ServicePackageChange;
use App\Services\Billing\BillingService;
use App\Services\CustomerService\PackageChangeService;

/**
 * Ubah paket (1 customer = 1 layanan). Tanggal tagih 5, harga awal 150.000:
 * siklus November = 5 Nov – 4 Des (30 hari).
 */
class PackageChangeTest extends FinanceTestCase
{
    private function package(string $name, int $price): ServicePackage
    {
        $package = $this->makePackage();
        $package->update(['name' => $name, 'monthly_price' => $price, 'is_active' => true]);

        return $package;
    }

    private function novemberBilling($service, bool $paid = false): Billing
    {
        app(BillingService::class)->generate($this->period(2026, 11));
        $billing = Billing::where('customer_service_id', $service->id)->sole();

        if ($paid) {
            $this->post(route('billings.payments.store', $billing), [
                'amount' => 150000, 'payment_date' => today()->toDateString(), 'payment_method' => 'cash',
            ])->assertSessionHasNoErrors();
        }

        return $billing->fresh();
    }

    public function test_upgrade_mid_cycle_bills_prorated_price_difference(): void
    {
        $this->enableProrate();
        $this->travelTo('2026-11-20');
        $service = $this->activeService('2026-06-01');
        $billing = $this->novemberBilling($service, paid: true);
        $smart = $this->package('Smart 30 Mbps', 210000);

        // Pratinjau = hasil simpan.
        $this->postJson(route('customers.services.change-package.preview', [$service->customer, $service]), [
            'service_package_id' => $smart->id, 'effective_date' => '2026-11-20',
        ])->assertOk()
            ->assertJsonPath('data.direction', 'upgrade')
            ->assertJsonPath('data.immediate', true)
            ->assertJsonPath('data.billings.0.subscription_after', 180000)
            ->assertJsonPath('data.billings.0.difference', 30000);

        $this->post(route('customers.services.change-package.store', [$service->customer, $service]), [
            'service_package_id' => $smart->id, 'effective_date' => '2026-11-20',
        ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, $billing->invoice_number));

        // 5–19 Nov (15 hari) × 150.000 + 20 Nov–4 Des (15 hari) × 210.000, dibagi 30 hari.
        $billing->refresh();
        $this->assertEquals(180000, $billing->total_amount);
        $this->assertSame(Billing::STATUS_UNPAID, $billing->status, 'sudah lunas harga lama → sisa selisih');
        $this->assertEquals(30000, $billing->outstandingAmount());
        $this->assertSame('Smart 30 Mbps', $billing->package_name);
        $this->assertCount(2, $billing->priceChangePieces());

        $service->refresh();
        $this->assertSame($smart->id, $service->service_package_id);
        $this->assertEquals(210000, $service->monthly_price);
        $this->assertSame(ServicePackageChange::STATUS_APPLIED, ServicePackageChange::sole()->status);

        // Rincian tampil di detail & invoice; bulan berikutnya penuh harga baru.
        $this->get(route('billings.show', $billing))->assertOk()->assertSee('ubah paket');
        $this->get(route('billings.invoice', $billing))->assertOk()->assertSee('15 dari 30 hari');
        app(BillingService::class)->generate($this->period(2026, 12));
        $this->assertEquals(210000, Billing::where('customer_service_id', $service->id)->latest('id')->first()->total_amount);

        // Suspend setelah upgrade tetap memakai rincian harga per tanggal.
        $this->travelTo('2026-11-25');
        $service->update(['status' => 'suspended']);
        // 15 hari × 150.000 + 5 hari (20–24 Nov) × 210.000 = 3.300.000 / 30 = 110.000
        $this->assertEquals(110000, $billing->fresh()->subscription_amount);
    }

    public function test_downgrade_is_scheduled_for_next_cycle_and_new_billings_use_new_price(): void
    {
        $this->enableProrate();
        $this->travelTo('2026-11-20');
        $service = $this->activeService('2026-06-01');
        $billing = $this->novemberBilling($service, paid: true);
        $basic = $this->package('Basic 10 Mbps', 120000);

        $this->post(route('customers.services.change-package.store', [$service->customer, $service]), [
            'service_package_id' => $basic->id,
        ])->assertSessionHasNoErrors();

        $change = ServicePackageChange::sole();
        $this->assertSame(ServicePackageChange::STATUS_SCHEDULED, $change->status);
        $this->assertSame('2026-12-05', $change->effective_date->toDateString());
        $this->assertEquals(150000, $service->fresh()->monthly_price, 'siklus berjalan tetap harga lama');
        $this->assertEquals(150000, $billing->fresh()->total_amount);
        $this->assertSame(Billing::STATUS_PAID, $billing->fresh()->status);

        // Generate Desember sebelum tanggal efektif sudah memakai harga baru.
        app(BillingService::class)->generate($this->period(2026, 12));
        $december = Billing::where('customer_service_id', $service->id)->latest('id')->first();
        $this->assertEquals(120000, $december->total_amount);
        $this->assertSame('Basic 10 Mbps', $december->package_name);

        // Perubahan kedua ditolak selama masih ada jadwal.
        $this->post(route('customers.services.change-package.store', [$service->customer, $service]), [
            'service_package_id' => $this->package('Ultra', 300000)->id,
        ])->assertSessionHasErrors('service_package_id');

        // Tanggal efektif tiba: scheduler menerapkan ke layanan.
        $this->travelTo('2026-12-05');
        $this->artisan('services:apply-package-changes')->assertSuccessful();
        $this->assertSame(ServicePackageChange::STATUS_APPLIED, $change->fresh()->status);
        $this->assertEquals(120000, $service->fresh()->monthly_price);
        $this->assertSame($basic->id, $service->fresh()->service_package_id);
        $this->assertEquals(120000, $december->fresh()->total_amount);
    }

    public function test_cancelling_scheduled_downgrade_restores_already_issued_billing(): void
    {
        $this->enableProrate();
        $this->travelTo('2026-11-20');
        $service = $this->activeService('2026-06-01');
        $this->novemberBilling($service);
        app(BillingService::class)->generate($this->period(2026, 12));
        $december = Billing::where('customer_service_id', $service->id)->latest('id')->first();

        $change = app(PackageChangeService::class)->change($service, ['service_package_id' => $this->package('Basic', 120000)->id]);
        $this->assertEquals(120000, $december->fresh()->total_amount);

        $this->post(route('customers.services.package-changes.cancel', [$service->customer, $service, $change]))
            ->assertSessionHasNoErrors();

        $this->assertSame(ServicePackageChange::STATUS_CANCELLED, $change->fresh()->status);
        $this->assertEquals(150000, $december->fresh()->total_amount);
        $this->assertEquals(150000, $service->fresh()->monthly_price);
    }

    public function test_upgrade_without_prorate_is_scheduled_for_next_cycle(): void
    {
        $this->enableProrate(false);
        $this->travelTo('2026-11-20');
        $service = $this->activeService('2026-06-01');
        $billing = $this->novemberBilling($service);

        $change = app(PackageChangeService::class)->change($service, ['service_package_id' => $this->package('Smart', 210000)->id]);

        $this->assertSame(ServicePackageChange::STATUS_SCHEDULED, $change->status);
        $this->assertEquals(150000, $billing->fresh()->total_amount);
    }

    public function test_package_change_rules(): void
    {
        $this->enableProrate();
        $this->travelTo('2026-11-20');
        $service = $this->activeService('2026-06-01');
        $this->novemberBilling($service);
        $smart = $this->package('Smart', 210000);
        $url = route('customers.services.change-package.store', [$service->customer, $service]);

        $this->post($url, ['service_package_id' => $smart->id, 'effective_date' => '2026-11-21'])
            ->assertSessionHasErrors('effective_date'); // masa depan
        $this->post($url, ['service_package_id' => $smart->id, 'effective_date' => '2026-11-04'])
            ->assertSessionHasErrors('effective_date'); // sebelum siklus berjalan
        $this->post($url, ['service_package_id' => $service->service_package_id, 'monthly_price' => 150000])
            ->assertSessionHasErrors('service_package_id'); // tidak ada perubahan

        // Harga khusus lebih tinggi pada paket yang sama = upgrade.
        $this->post($url, ['service_package_id' => $service->service_package_id, 'monthly_price' => 165000, 'effective_date' => '2026-11-05'])
            ->assertSessionHasNoErrors();
        $this->assertEquals(165000, Billing::sole()->total_amount);

        // Layanan suspend tidak bisa ubah paket.
        $service->update(['status' => 'suspended']);
        $this->post($url, ['service_package_id' => $smart->id])->assertSessionHasErrors('service_package_id');

        $this->get(route('customers.services.change-package', [$service->customer, $service]))->assertOk()
            ->assertSee('Riwayat Ubah Paket')->assertSee('hanya bisa diubah untuk layanan berstatus');
    }

    public function test_package_change_api(): void
    {
        $this->enableProrate();
        $this->travelTo('2026-11-20');
        $service = $this->activeService('2026-06-01');
        $this->novemberBilling($service);
        $smart = $this->package('Smart', 210000);
        config(['services.billing_api.key' => 'k', 'services.billing_api.permissions' => 'services.view,services.change-package']);
        $headers = ['X-API-Key' => 'k'];

        $this->postJson("/api/v1/services/{$service->id}/package-changes/preview", ['service_package_id' => $smart->id], $headers)
            ->assertOk()->assertJsonPath('data.direction', 'upgrade');
        $this->postJson("/api/v1/services/{$service->id}/package-changes", ['service_package_id' => $smart->id], $headers)
            ->assertCreated()->assertJsonPath('data.status', 'applied')->assertJsonPath('data.to_price', 210000);
        $this->getJson("/api/v1/services/{$service->id}/package-changes", $headers)
            ->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/services/{$service->id}/package-changes", ['service_package_id' => 99999], $headers)
            ->assertUnprocessable();
    }
}
