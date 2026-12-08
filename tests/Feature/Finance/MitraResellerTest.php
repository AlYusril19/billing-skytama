<?php

namespace Tests\Feature\Finance;

use App\Models\Billing;
use App\Models\CustomerService;
use App\Models\NetworkMonitorEvent;
use App\Models\RevenueShare;
use App\Models\ServiceCatalog;
use App\Models\ServicePackage;
use App\Models\User;
use App\Services\Auth\ApiAuthService;
use App\Services\Billing\BillingService;

/**
 * Mitra reseller (menu sendiri): satu paket sistem "Mitra Reseller", tidak ikut generate bulanan.
 * Tiap bulan admin mengisi harga pokok (penjualan mitra) → invoice = pokok + biaya admin % + BHP USO %
 * sesuai tarif mitra itu. Cashback = invoice − (harga/Mbps × bandwidth prorata upgrade & SLA + komponen invoice),
 * dihitung per invoice; revenue share dibuat saat invoice lunas, terpisah dari invoice.
 */
class MitraResellerTest extends FinanceTestCase
{
    private const COMPONENTS = [
        ['name' => 'Biaya admin', 'type' => 'percent', 'value' => 10, 'basis' => 'base'],
        ['name' => 'BHP USO', 'type' => 'percent', 'value' => 1.75, 'basis' => 'base'],
    ];

    private function api(string $permissions = 'mitras.view,mitras.manage'): static
    {
        config(['services.billing_api.key' => 'test-key', 'services.billing_api.permissions' => $permissions]);

        return $this->withHeaders(['X-API-Key' => 'test-key']);
    }

    private function registerMitra(array $overrides = []): CustomerService
    {
        $name = $overrides['name'] ?? 'Mitra '.uniqid();
        $this->post(route('mitras.store'), array_merge([
            'name' => $name,
            'pic' => 'Budi',
            'phone' => '081234567890',
            'bandwidth_down' => 300,
            'price_components' => self::COMPONENTS,
            'price_per_mbps' => 10000,
            'cashback_payout_day' => 10,
        ], $overrides))->assertSessionHasNoErrors()->assertRedirect();

        return CustomerService::whereHas('customer', fn ($q) => $q->where('name', $name))->sole();
    }

    public function test_mitra_has_own_menu_and_single_hidden_package(): void
    {
        $this->travelTo('2026-11-06');
        $this->get(route('mitras.create'))->assertOk()->assertSee('Simulasi Harga Pokok')->assertSee('BHP USO');

        $mitra = $this->registerMitra();
        \App\Models\Configuration::where('key', 'mitra_price_per_mbps')->update(['value' => '7500']);
        $other = $this->registerMitra(['bandwidth_down' => 100, 'price_components' => null, 'price_per_mbps' => null]);

        $this->assertTrue($mitra->isMitra());
        $this->assertEquals(0, $mitra->monthly_price, 'harga tidak tetap: dihitung per bulan');
        $this->assertSame('300/300 Mbps', $mitra->bandwidthLabel());
        $this->assertSame($mitra->service_package_id, $other->service_package_id, 'satu paket untuk semua mitra');
        $this->assertSame(1, ServiceCatalog::where('service_type', 'mitra')->count());
        // Tanpa isian komponen → tarif bawaan (admin 0%, BHP USO 1,75%).
        $this->assertEquals([0, 1.75], array_column($other->price_components, 'value'));
        // Harga per Mbps per mitra; kosong = bawaan Konfigurasi. Bandwidth awal tercatat di riwayat.
        $this->assertEquals(10000, $mitra->price_per_mbps);
        $this->assertEquals(7500, $other->price_per_mbps);
        $this->assertSame(['2026-11-06', 300, 10000.0], [
            $mitra->bandwidthChanges->sole()->effective_date->toDateString(),
            $mitra->bandwidthChanges->sole()->bandwidth_down,
            (float) $mitra->bandwidthChanges->sole()->price_per_mbps,
        ]);

        $this->get(route('mitras.index'))->assertOk()->assertSee($mitra->customer->name)->assertSee($other->customer->name);
        $this->get(route('mitras.show', $mitra))->assertOk()->assertSee('Buat invoice bulanan')->assertSee('BHP USO')->assertSee('300/300 Mbps');
        $this->get(route('mitras.edit', $mitra))->assertOk()->assertSee('Harga Internet per Mbps')->assertSee('Berlaku Mulai')->assertDontSee('Cashback per Bulan');

        // Tidak memenuhi halaman layanan / paket / katalog / form layanan biasa.
        $this->get(route('services.index'))->assertOk()->assertDontSee($mitra->service_number);
        // (sidebar memuat menu "Mitra Reseller", jadi yang dicek kode paket / katalog / opsi paketnya)
        $this->assertSame('MITRA', $mitra->package->package_code);
        $this->get(route('service-packages.index'))->assertOk()->assertDontSee('MITRA');
        $this->get(route('service-catalogs.index'))->assertOk()->assertDontSee('MITRA');
        $this->get(route('services.create'))->assertOk()->assertDontSee('value="'.$mitra->service_package_id.'"', false);
        // Data mitra diisi langsung & tidak tercampur dengan pelanggan SKYTAMA.
        $this->assertTrue($mitra->customer->is_mitra);
        $this->assertSame('MTR00001', $mitra->customer->customer_code);
        $this->assertSame('MTR00002', $other->customer->customer_code);
        $regular = $this->makeCustomer(['name' => 'Pelanggan Biasa']);
        $this->get(route('customers.index'))->assertOk()->assertSee('Pelanggan Biasa')->assertDontSee($mitra->customer->name);
        $this->get(route('services.create'))->assertOk()->assertSee('Pelanggan Biasa')->assertDontSee($mitra->customer->name);
        $this->get(route('customers.show', $mitra->customer))->assertRedirect(route('mitras.show', $mitra));
        $this->get(route('customers.edit', $mitra->customer))->assertRedirect(route('mitras.show', $mitra));
        $this->get(route('mitras.show', $mitra))->assertSee('Budi')->assertSee('081234567890');
        $this->get(route('customers.services.edit', [$mitra->customer, $mitra]))->assertRedirect(route('mitras.show', $mitra));
        $this->get(route('customers.services.change-package', [$mitra->customer, $mitra]))->assertRedirect(route('mitras.show', $mitra));

        // Paket mitra tidak bisa dipilih di form layanan biasa / katalog jenis mitra tidak bisa dibuat.
        $this->post(route('services.store'), [
            'customer_id' => $regular->id, 'service_package_id' => $mitra->service_package_id,
            'activation_date' => '2026-11-06', 'billing_start_date' => '2026-11-06', 'billing_day' => 5, 'status' => 'active', 'monthly_price' => 0,
        ])->assertSessionHasErrors('service_package_id');
        $this->post(route('service-catalogs.store'), ['name' => 'Mitra lain', 'service_type' => 'mitra', 'is_active' => 1])
            ->assertSessionHasErrors('service_type');
        $this->post(route('mitras.store'), ['bandwidth_down' => 50])->assertSessionHasErrors('name');

        // Ubah data mitra.
        $this->put(route('mitras.update', $mitra), ['name' => 'CV Net Baru', 'pic' => 'Sari', 'bandwidth_down' => 300, 'price_components' => self::COMPONENTS])
            ->assertSessionHasNoErrors();
        $this->assertSame('CV Net Baru', $mitra->customer->fresh()->name);
        $this->assertSame('Sari', $mitra->customer->fresh()->pic);
    }

    public function test_monthly_invoice_from_base_price_and_cashback_after_paid(): void
    {
        $this->travelTo('2026-11-06');
        // 300 Mbps × Rp 10.000 = biaya internet Rp 3.000.000 sebulan penuh.
        $mitra = $this->registerMitra(['activation_date' => '2026-11-01']);

        // Generate bulanan melewati mitra (tagihan mitra dibuat manual per bulan).
        app(BillingService::class)->generate($this->period(2026, 11));
        $this->assertSame(0, Billing::where('customer_service_id', $mitra->id)->count());

        $this->post(route('mitras.invoices.store', $mitra), ['period' => '2026-11', 'base_price' => 5000000, 'notes' => 'Penjualan Nov'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $billing = Billing::where('customer_service_id', $mitra->id)->sole();
        $this->assertEquals(5587500, $billing->total_amount, '5 jt + admin 10% (500.000) + BHP USO 1,75% (87.500)');
        $this->assertEquals(5000000, $billing->price_breakdown['base_price']);
        $this->assertSame([500000.0, 87500.0], array_map('floatval', array_column($billing->price_breakdown['components'], 'amount')));
        $this->assertSame('2026-11-01', $billing->period_start->toDateString());
        $this->assertSame('2026-11-30', $billing->period_end->toDateString());
        $this->assertSame('Mitra Reseller', $billing->package_name);
        // Cashback = 5.587.500 − (3.000.000 internet + 587.500 admin & BHP USO) = 2.000.000.
        $cashback = $billing->price_breakdown['cashback'];
        $this->assertEquals(3000000, $cashback['internet_cost']);
        $this->assertEquals(587500, $cashback['components_total']);
        $this->assertEquals(2000000, $cashback['amount']);
        $this->get(route('billings.show', $billing))->assertOk()->assertSee('BHP USO');
        $this->get(route('billings.invoice', $billing))->assertOk()->assertDontSee('Cashback');

        // Satu invoice per bulan; salah input → ubah nominal selama belum dibayar (cashback ikut dihitung ulang).
        $this->post(route('mitras.invoices.store', $mitra), ['period' => '2026-11', 'base_price' => 1])->assertSessionHas('error');
        $this->put(route('mitras.invoices.update', [$mitra, $billing]), ['base_price' => 6000000])->assertSessionHasNoErrors();
        $this->assertEquals(6705000, $billing->fresh()->total_amount);
        $this->assertEquals(3000000, $billing->fresh()->price_breakdown['cashback']['amount']);

        // Upgrade 300 → 500 Mbps berlaku 16 Des: biaya internet Desember prorata hari (15 hari 300 + 16 hari 500).
        $this->put(route('mitras.update', $mitra), [
            'name' => $mitra->customer->name, 'bandwidth_down' => 500, 'price_components' => self::COMPONENTS,
            'effective_date' => '2026-12-16', 'bandwidth_notes' => 'Upgrade 500 Mbps', 'cashback_payout_day' => 10,
        ])->assertSessionHasNoErrors();
        $this->assertSame(['2026-11-01', '2026-12-16'], $mitra->bandwidthChanges()->get()->map(fn ($h) => $h->effective_date->toDateString())->all());

        // Gangguan 2 Des 10:00–12:30 (2,5 jam) tercatat monitoring IP → disarankan di form invoice.
        NetworkMonitorEvent::create([
            'kind' => 'client', 'customer_service_id' => $mitra->id, 'label' => 'mitra',
            'started_at' => '2026-12-02 10:00:00', 'ended_at' => '2026-12-02 12:30:00', 'duration_seconds' => 9000,
        ]);
        $this->getJson(route('mitras.invoices.preview', [$mitra, 'period' => '2026-12', 'base_price' => 5000000]))->assertOk()
            ->assertJsonPath('data.suggested_downtime_hours', 2.5)
            ->assertJsonPath('data.cashback.sla_downtime_hours', 2.5)
            ->assertJsonCount(2, 'data.cashback.segments');
        $this->get(route('mitras.show', $mitra))->assertOk()->assertSee('Upgrade 500 Mbps')->assertSee('Riwayat bandwidth');

        // Admin mengisi 7,44 jam (1% dari 744 jam Desember): internet 4.032.258,06 × 99% = 3.991.935,48.
        $this->post(route('mitras.invoices.store', $mitra), ['period' => '2026-12', 'base_price' => 5000000, 'sla_downtime_hours' => 7.44])
            ->assertSessionHasNoErrors();
        $dec = Billing::where('customer_service_id', $mitra->id)->where('id', '!=', $billing->id)->sole();
        $this->assertEquals(5587500, $dec->total_amount, 'SLA & upgrade tidak mengubah invoice');
        $this->assertEquals(4032258.06, $dec->price_breakdown['cashback']['internet_cost_before_sla']);
        $this->assertEquals(3991935.48, $dec->price_breakdown['cashback']['internet_cost']);
        $this->assertEquals(1008064.52, $dec->price_breakdown['cashback']['amount']);
        $this->assertSame([15, 16], array_column($dec->price_breakdown['cashback']['segments'], 'days'));
        $this->get(route('mitras.show', $mitra))->assertOk()->assertSee($billing->invoice_number)->assertSee('6.705.000')->assertSee('1.008.065');

        $this->assertSame(0, RevenueShare::count(), 'belum lunas');
        $this->travelTo('2026-11-12');
        $this->post(route('billings.payments.store', $billing), [
            'amount' => 6705000, 'payment_date' => '2026-11-12', 'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();

        $share = RevenueShare::sole();
        $this->assertSame('pending', $share->status);
        $this->assertEquals(3000000, $share->amount, 'cashback hasil hitung invoice, di luar invoice');
        $this->assertSame('2026-12-10', $share->payout_date->toDateString());
        $this->assertEquals(6705000, $billing->fresh()->total_amount, 'cashback tidak mengurangi invoice');

        // Invoice lunas tidak bisa diubah nominalnya.
        $this->put(route('mitras.invoices.update', [$mitra, $billing]), ['base_price' => 1])->assertSessionHas('error');

        $this->get(route('mitras.show', $mitra))->assertOk()->assertSee($share->number);
        $this->get(route('revenue-shares.document', $share))->assertOk()->assertSee('REVENUE SHARE MITRA');
        $this->post(route('revenue-shares.pay', $share), ['payout_method' => 'transfer', 'payout_reference' => 'TRF-1'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $share->fresh()->status);

        // Lunas dibatalkan → revenue share dibatalkan (contoh invoice Desember).
        $dec->update(['status' => Billing::STATUS_PAID, 'paid_at' => now()]);
        $decShare = RevenueShare::where('billing_id', $dec->id)->sole();
        $this->assertEquals(1008064.52, $decShare->amount);
        $dec->update(['status' => Billing::STATUS_UNPAID, 'paid_at' => null]);
        $this->assertSame('cancelled', $decShare->fresh()->status);

        // Penjualan di bawah biaya internet → cashback 0, tidak ada revenue share.
        $this->post(route('mitras.invoices.store', $mitra), ['period' => '2027-01', 'base_price' => 1000000])->assertSessionHasNoErrors();
        $jan = Billing::where('customer_service_id', $mitra->id)->latest('id')->first();
        $this->assertEquals(0, $jan->price_breakdown['cashback']['amount']);
        $jan->update(['status' => Billing::STATUS_PAID, 'paid_at' => now()]);
        $this->assertSame(0, RevenueShare::where('billing_id', $jan->id)->count());
    }

    public function test_mitra_rates_change_and_status_do_not_touch_existing_invoices(): void
    {
        $this->travelTo('2026-11-06');
        $mitra = $this->registerMitra();
        $this->post(route('mitras.invoices.store', $mitra), ['period' => '2026-11', 'base_price' => 5000000])->assertSessionHasNoErrors();
        $billing = Billing::where('customer_service_id', $mitra->id)->sole();

        $this->put(route('mitras.update', $mitra), [
            'name' => $mitra->customer->name,
            'bandwidth_down' => 500, 'bandwidth_up' => 250, 'status' => 'suspended',
            'price_components' => [['name' => 'BHP USO', 'type' => 'percent', 'value' => 2, 'basis' => 'base']],
        ])->assertSessionHasNoErrors();

        $mitra->refresh();
        $this->assertSame('500/250 Mbps', $mitra->bandwidthLabel());
        $this->assertSame('suspended', $mitra->status);
        $this->assertEquals(5587500, $billing->fresh()->total_amount, 'suspend mitra tidak memotong invoice (tanpa prorata)');
        $this->assertSame('unpaid', $billing->fresh()->status);

        $this->post(route('mitras.invoices.store', $mitra), ['period' => '2026-12', 'base_price' => 5000000])->assertSessionHasNoErrors();
        $this->assertEquals(5100000, Billing::where('customer_service_id', $mitra->id)->latest('id')->first()->total_amount, 'tarif baru: BHP USO 2% saja');

        // Ubah paket biasa ditolak untuk mitra.
        $package = ServicePackage::create(['service_catalog_id' => ServiceCatalog::create(['code' => 'HOME', 'name' => 'Home'])->id, 'package_code' => 'P1', 'name' => 'Home 20', 'monthly_price' => 150000, 'is_active' => true]);
        $this->post(route('customers.services.change-package.store', [$mitra->customer, $mitra]), ['service_package_id' => $package->id])
            ->assertSessionHasErrors('service_package_id');
    }

    public function test_mitra_api(): void
    {
        $this->travelTo('2026-11-06');
        $id = $this->api()->postJson('/api/v1/mitras', ['name' => 'CV Net API', 'phone' => '0811', 'bandwidth_down' => 200, 'price_per_mbps' => 1000, 'activation_date' => '2026-11-01'])
            ->assertCreated()
            ->assertJsonPath('data.mitra.name', 'CV Net API')
            ->assertJsonPath('data.mitra.code', 'MTR00001')
            ->assertJsonPath('data.bandwidth.label', '200/200 Mbps')
            ->assertJsonPath('data.ip_monitoring.priority', 'high')
            ->assertJsonPath('data.price_components.1.name', 'BHP USO')
            ->assertJsonPath('data.price_per_mbps', 1000)
            ->assertJsonPath('data.bandwidth_history.0.bandwidth_down', 200)
            ->json('data.id');

        // admin bawaan 0% + BHP USO 1,75%; cashback = 1.000.000 − 200 Mbps × 1.000 = 800.000.
        $this->api()->postJson("/api/v1/mitras/{$id}/invoices/preview", ['base_price' => 1000000, 'period' => '2026-11'])->assertOk()
            ->assertJsonPath('data.total', 1017500)
            ->assertJsonPath('data.cashback.internet_cost', 200000)
            ->assertJsonPath('data.cashback.amount', 800000)
            ->assertJsonPath('data.suggested_downtime_hours', 0);

        $invoice = $this->api()->postJson("/api/v1/mitras/{$id}/invoices", ['period' => '2026-11', 'base_price' => 1000000])->assertCreated()
            ->assertJsonPath('data.total_amount', 1017500)
            ->assertJsonPath('data.base_price', 1000000)
            ->assertJsonPath('data.period', '2026-11')
            ->assertJsonPath('data.cashback', 800000)
            ->json('data.id');
        $this->api()->postJson("/api/v1/mitras/{$id}/invoices", ['period' => '2026-11', 'base_price' => 5])->assertUnprocessable();
        $this->api()->putJson("/api/v1/mitras/{$id}/invoices/{$invoice}", ['base_price' => 2000000])->assertOk()
            ->assertJsonPath('data.total_amount', 2035000);

        $this->api()->getJson('/api/v1/mitras')->assertOk()
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('meta.summary.unpaid_invoices', 1);
        $this->api()->getJson("/api/v1/mitras/{$id}")->assertOk()->assertJsonCount(1, 'data.invoices');
        $this->api()->putJson("/api/v1/mitras/{$id}", ['name' => 'CV Net API', 'bandwidth_down' => 250])->assertOk()->assertJsonPath('data.bandwidth.down', 250);
        $this->api('customers.view')->getJson('/api/v1/customers')->assertOk()->assertJsonMissing(['name' => 'CV Net API']);

        // Layanan biasa bukan mitra → 404; tanpa permission manage → 403.
        $regular = $this->makeService($this->makeCustomer(), $this->user);
        $this->api()->getJson("/api/v1/mitras/{$regular->id}")->assertNotFound();
        $this->api('mitras.view')->postJson("/api/v1/mitras/{$id}/invoices", ['period' => '2026-12', 'base_price' => 1])->assertForbidden();
    }

    public function test_gudang_mitra_account_is_linked_as_mitra_not_staff(): void
    {
        $this->travelTo('2026-11-06');
        $account = User::factory()->create(['name' => 'Akun Mitra Gudang', 'role' => 'mitra', 'nohp' => '0819999', 'alamat' => 'Jl. Mitra 1']);
        $staff = User::factory()->create(['name' => 'Staf Baru', 'role' => 'staff']);

        // Akses User: akun mitra tidak ditawari role staf, tetapi didaftarkan sebagai mitra.
        $this->get(route('users.index'))->assertOk()->assertSee('Daftarkan sebagai Mitra')->assertSee('Belum ditautkan ke mitra');
        $this->get(route('users.index', ['role' => '_none']))->assertOk()->assertSee('Staf Baru')->assertDontSee('Akun Mitra Gudang');
        $this->get(route('users.edit', $account))->assertRedirect(route('users.index'));
        $this->put(route('users.roles.update', $account), ['roles' => ['operator']])->assertSessionHas('error');
        $this->assertFalse($account->fresh()->hasBillingAccess());

        $this->get(route('mitras.create', ['mitra_user_id' => $account->id]))->assertOk()->assertSee('Akun Mitra Gudang')->assertDontSee('Staf Baru');
        $this->post(route('mitras.store'), ['name' => 'Mitra Staf', 'mitra_user_id' => $staff->id, 'bandwidth_down' => 10])
            ->assertSessionHasErrors('mitra_user_id');
        $mitra = $this->registerMitra(['name' => 'CV Mitra Gudang', 'mitra_user_id' => $account->id]);
        $this->assertSame($account->id, $mitra->customer->mitra_user_id);
        $this->post(route('mitras.store'), ['name' => 'Mitra Kedua', 'mitra_user_id' => $account->id, 'bandwidth_down' => 10])
            ->assertSessionHasErrors('mitra_user_id');
        $this->get(route('users.index'))->assertOk()->assertSee('CV Mitra Gudang');

        $this->post(route('mitras.invoices.store', $mitra), ['period' => '2026-11', 'base_price' => 5000000])->assertSessionHasNoErrors();
        $billing = Billing::where('customer_service_id', $mitra->id)->sole();
        $other = $this->registerMitra(['name' => 'Mitra Lain']);
        $this->post(route('mitras.invoices.store', $other), ['period' => '2026-11', 'base_price' => 1000000])->assertSessionHasNoErrors();
        $otherBilling = Billing::where('customer_service_id', $other->id)->sole();

        // Login sebagai akun mitra: hanya halaman mitranya sendiri.
        $this->actingAs($account);
        $this->get(route('billings.dashboard'))->assertRedirect(route('mitra-portal.index'));
        $this->get(route('mitras.index'))->assertRedirect(route('mitra-portal.index'));
        $this->get(route('mitra-portal.index'))->assertOk()
            ->assertSee('CV Mitra Gudang')->assertSee($billing->invoice_number)->assertSee('5.587.500')->assertSee('BHP USO')
            ->assertDontSee($otherBilling->invoice_number)->assertDontSee('Daftar Mitra');
        $this->get(route('mitra-portal.invoice', $billing))->assertOk()->assertSee($billing->invoice_number);
        $this->get(route('mitra-portal.invoice', $otherBilling))->assertNotFound();

        $this->mock(ApiAuthService::class)->shouldReceive('userFromToken')->andReturn($account);
        $this->withHeaders(['Authorization' => 'Bearer mitra-token'])->getJson('/api/v1/mitra/me')->assertOk()
            ->assertJsonPath('data.mitra.name', 'CV Mitra Gudang')
            ->assertJsonPath('data.mitra.user_id', $account->id)
            ->assertJsonPath('data.invoices.0.total_amount', 5587500)
            ->assertJsonCount(1, 'data.invoices');
        $this->withHeaders(['Authorization' => 'Bearer mitra-token'])->getJson('/api/v1/mitras')->assertForbidden();

        // Akun staf biasa tidak bisa memakai /mitra/me; akun mitra yang belum ditautkan melihat pesan.
        $unlinked = User::factory()->create(['role' => 'mitra']);
        $this->actingAs($unlinked)->get(route('mitra-portal.index'))->assertOk()->assertSee('Akun mitra belum ditautkan');
        $this->actingAs($staff)->get(route('mitra-portal.index'))->assertForbidden();
    }
}
