<?php

namespace Tests\Feature\Finance;

use App\Models\Billing;
use App\Models\Configuration;
use App\Models\CustomerService;
use App\Models\MitraInvoiceTakedown;
use App\Models\NetworkMonitorEvent;
use App\Models\RevenueShare;
use App\Models\ServiceCatalog;
use App\Models\ServicePackage;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Auth\ApiAuthService;
use App\Services\Billing\BillingService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Mitra reseller (menu sendiri): satu paket sistem "Mitra Reseller", tidak ikut generate bulanan.
 * Bayar di akhir: tiap bulan pemakaian admin mengisi pokok tagihan → SATU tagihan ke mitra (pokok + admin + BHP USO);
 * rincian tagihan internet (bandwidth prorata per hari − SLA + admin & BHP USO) hanya informasi.
 * Cashback = tagihan − rincian internet; revenue share dibuat saat tagihan lunas.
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
        $this->get(route('mitras.create'))->assertOk()->assertSee('Simulasi Pokok Tagihan')->assertSee('BHP USO');

        $mitra = $this->registerMitra();
        Configuration::where('key', 'mitra_price_per_mbps')->update(['value' => '7500']);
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

    public function test_user_example_november_invoice_internet_breakdown_and_cashback(): void
    {
        // Contoh pengguna (2026-12-09): pokok 10.000.000, admin 11% + BHP USO 1,75% + admin 3% = 1.575.000;
        // internet 200 Mbps 1–2 Nov 280.000 + 350 Mbps 3–30 Nov 6.860.000 = 7.140.000.
        $this->travelTo('2026-11-01');
        $mitra = $this->registerMitra(['bandwidth_down' => 200, 'price_per_mbps' => 21000, 'activation_date' => '2026-11-01', 'price_components' => [
            ['name' => 'Biaya admin', 'type' => 'percent', 'value' => 11, 'basis' => 'base'],
            ['name' => 'BHP USO', 'type' => 'percent', 'value' => 1.75, 'basis' => 'base'],
            ['name' => 'admin', 'type' => 'percent', 'value' => 3, 'basis' => 'base'],
        ]]);
        $this->post(route('mitras.bandwidth.store', $mitra), ['effective_date' => '2026-11-03', 'bandwidth_down' => 350, 'price_per_mbps' => 21000])
            ->assertSessionHasNoErrors();

        $this->travelTo('2026-12-01');
        $this->post(route('mitras.invoices.store', $mitra), ['period' => '2026-11', 'base_price' => 10000000])->assertSessionHasNoErrors();
        $invoice = Billing::where('customer_service_id', $mitra->id)->sole();

        // Invoice 1 (dibayar mitra) = pokok + admin + BHP USO.
        $this->assertEquals(11575000, $invoice->total_amount);
        $this->assertEquals([10000000, 1100000, 175000, 300000], array_column($invoice->mitraInvoiceRows(), 'amount'));
        // Invoice 2 (informasi) = internet + admin + BHP USO yang sama.
        $this->assertEquals([280000, 6860000, 1100000, 175000, 300000], array_column($invoice->mitraInternetRows(), 'amount'));
        $this->assertEquals(8715000, $invoice->mitraInternetTotal());
        // Cashback = invoice 1 − invoice 2.
        $this->assertEquals(2860000, $invoice->mitraCashback());

        $this->get(route('billings.invoice', $invoice))->assertOk()
            ->assertSee('Pokok tagihan mitra, pemakaian November 2026')->assertSee('11.575.000')
            ->assertSee('Rincian Tagihan Internet')->assertSee('Internet Dedicated 350Mbps 3 November - 30 November 2026')
            ->assertSee('8.715.000')->assertSee('2.860.000');
        $this->get(route('mitras.show', $mitra))->assertOk()->assertSee($invoice->invoice_number)->assertSee('2.860.000');

        // Lunas → revenue share 2.860.000.
        $this->post(route('billings.payments.store', $invoice), ['amount' => 11575000, 'payment_date' => '2026-12-01', 'payment_method' => 'cash'])
            ->assertSessionHasNoErrors();
        $this->assertEquals(2860000, RevenueShare::sole()->amount);
    }

    public function test_monthly_invoice_and_cashback_after_paid(): void
    {
        // Kasus Oktober: 275 Mbps @ Rp 26.000 → 350 Mbps @ Rp 21.000 (24 Okt) → 200 Mbps @ Rp 21.000 (30 Okt).
        $this->travelTo('2026-10-01');
        $mitra = $this->registerMitra(['bandwidth_down' => 275, 'price_per_mbps' => 26000, 'activation_date' => '2026-10-01']);
        $this->travelTo('2026-11-05');
        foreach ([['2026-10-24', 350], ['2026-10-30', 200]] as [$date, $mbps]) {
            $this->put(route('mitras.update', $mitra), [
                'name' => $mitra->customer->name, 'bandwidth_down' => $mbps, 'price_per_mbps' => 21000, 'price_components' => self::COMPONENTS,
                'effective_date' => $date, 'bandwidth_notes' => "Ubah ke {$mbps} Mbps", 'cashback_payout_day' => 10,
            ])->assertSessionHasNoErrors();
        }

        // Generate bulanan melewati mitra (invoice mitra dibuat manual per bulan).
        app(BillingService::class)->generate($this->period(2026, 10));
        $this->assertSame(0, Billing::where('customer_service_id', $mitra->id)->count());

        // Bayar di akhir: pemakaian November belum selesai → belum bisa ditagih.
        $this->post(route('mitras.invoices.store', $mitra), ['period' => '2026-11', 'base_price' => 1])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'belum selesai'));
        // Pokok wajib > 0 (itulah yang ditagih).
        $this->post(route('mitras.invoices.store', $mitra), ['period' => '2026-10', 'base_price' => 0])->assertSessionHas('error');

        $this->post(route('mitras.invoices.store', $mitra), ['period' => '2026-10', 'base_price' => 10000000, 'notes' => 'Oktober'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $invoice = Billing::where('customer_service_id', $mitra->id)->sole();
        // Pemakaian Oktober ditagih di periode November, jatuh tempo November; period_start/end = Oktober.
        $this->assertSame([2026, 11], [$invoice->billingPeriod->year, $invoice->billingPeriod->month]);
        $this->assertSame('2026-11', $invoice->due_date->format('Y-m'));
        $this->assertSame(['2026-10-01', '2026-10-31'], [$invoice->period_start->toDateString(), $invoice->period_end->toDateString()]);

        // Invoice 1: pokok 10.000.000 + admin 10% & BHP USO 1,75% = 11.175.000.
        $this->assertEquals(11175000, $invoice->total_amount);
        // Invoice 2 (informasi): baris bandwidth prorata (harga bulanan / 30 per hari) + admin & BHP USO yang sama.
        $lines = $invoice->price_breakdown['internet']['lines'];
        $this->assertSame([
            'Internet Dedicated 275Mbps 1 Oktober - 23 Oktober 2026',
            'Internet Dedicated 350Mbps 24 Oktober - 29 Oktober 2026',
            'Internet Dedicated 200Mbps 30 Oktober - 31 Oktober 2026',
        ], array_column($lines, 'description'));
        $this->assertEquals([5481667, 1470000, 280000], array_column($lines, 'amount'));
        $this->assertEquals(7231667 + 1175000, $invoice->mitraInternetTotal());
        // Cashback = 11.175.000 − 8.406.667.
        $this->assertEquals(2768333, $invoice->mitraCashback());

        $this->get(route('billings.show', $invoice))->assertOk()->assertSee('Internet Dedicated 350Mbps 24 Oktober - 29 Oktober 2026')->assertSee('tidak ditagih');
        $this->get(route('mitras.show', $mitra))->assertOk()->assertSee($invoice->invoice_number)->assertSee('2.768.333')->assertSee('Ubah ke 350 Mbps');

        // Satu invoice per bulan pemakaian.
        $this->post(route('mitras.invoices.store', $mitra), ['period' => '2026-10', 'base_price' => 1])->assertSessionHas('error');

        // Gangguan 2 Okt 10:00–12:30 tercatat monitoring IP → disarankan (tidak otomatis dipakai).
        NetworkMonitorEvent::create([
            'kind' => 'client', 'customer_service_id' => $mitra->id, 'label' => 'mitra',
            'started_at' => '2026-10-02 10:00:00', 'ended_at' => '2026-10-02 12:30:00', 'duration_seconds' => 9000,
        ]);
        $this->getJson(route('mitras.invoices.preview', [$mitra, 'period' => '2026-10', 'base_price' => 10000000]))->assertOk()
            ->assertJsonPath('data.suggested_downtime_hours', 2.5)
            ->assertJsonPath('data.invoice.total', 11175000)
            ->assertJsonPath('data.internet.sla.deduction', 0)
            ->assertJsonCount(3, 'data.internet.lines');

        // Jam gangguan 7,2 jam dari 31 hari: potongan 7.231.667 × 7,2 / 744 = 69.984 (hanya rincian internet → cashback naik).
        $this->put(route('mitras.invoices.update', [$mitra, $invoice]), ['base_price' => 10000000, 'sla_downtime_hours' => 7.2])->assertSessionHasNoErrors();
        $this->assertEquals(11175000, $invoice->fresh()->total_amount, 'tagihan tidak kena prorata / SLA');
        $this->assertEquals(8406667 - 69984, $invoice->fresh()->mitraInternetTotal());
        $this->assertEquals(11175000 - 8336683, $invoice->fresh()->mitraCashback());
        $this->get(route('billings.invoice', $invoice))->assertOk()->assertSee('Potongan SLA (gangguan 7,2 jam)')->assertSee('69.984');

        // Revenue share dibuat setelah invoice lunas.
        $this->travelTo('2026-11-12');
        $this->post(route('billings.payments.store', $invoice), [
            'amount' => 11175000, 'payment_date' => '2026-11-12', 'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();
        $this->put(route('mitras.invoices.update', [$mitra, $invoice]), ['base_price' => 1])->assertSessionHas('error');
        $share = RevenueShare::sole();
        $this->assertSame($invoice->id, $share->billing_id);
        $this->assertSame('pending', $share->status);
        $this->assertEquals(2838317, $share->amount);
        $this->assertSame('2026-12-10', $share->payout_date->toDateString());

        $this->get(route('mitras.show', $mitra))->assertOk()->assertSee($share->number);
        $this->get(route('revenue-shares.document', $share))->assertOk()->assertSee('REVENUE SHARE MITRA');

        // Batal lunas → revenue share yang belum cair dibatalkan; lunas lagi → aktif lagi.
        $invoice->refresh()->update(['status' => Billing::STATUS_UNPAID, 'paid_at' => null]);
        $this->assertSame('cancelled', $share->fresh()->status);
        $invoice->refresh()->update(['status' => Billing::STATUS_PAID, 'paid_at' => now()]);
        $this->assertSame('pending', $share->fresh()->status);
        Storage::fake('local');
        $this->post(route('revenue-shares.pay', $share), ['payout_method' => 'transfer', 'payout_reference' => 'TRF-1', 'proof' => UploadedFile::fake()->create('bukti.pdf', 10, 'application/pdf')])->assertSessionHasNoErrors();
        $this->assertSame('paid', $share->fresh()->status);

        // Tagihan internet lebih besar dari tagihan → cashback 0, tidak ada revenue share baru.
        $this->travelTo('2026-12-01');
        $this->post(route('mitras.invoices.store', $mitra), ['period' => '2026-11', 'base_price' => 1000000])->assertSessionHasNoErrors();
        $nov = Billing::where('customer_service_id', $mitra->id)->whereDate('period_start', '2026-11-01')->sole();
        $this->assertEquals(1117500, $nov->total_amount);
        $this->assertEquals(200 * 21000 + 117500, $nov->mitraInternetTotal(), '200 Mbps × 21.000 × 30/30 + admin & BHP USO');
        $this->assertEquals(0, $nov->mitraCashback());
    }

    public function test_bandwidth_history_correction_next_month_and_takedown_with_approval(): void
    {
        $this->travelTo('2026-10-01');
        $mitra = $this->registerMitra(['bandwidth_down' => 275, 'price_per_mbps' => 26000, 'activation_date' => '2026-10-01']);

        // Sebelum invoice dibuat: riwayat bandwidth bisa ditambah, diperbaiki, dihapus.
        $this->travelTo('2026-10-20');
        $this->post(route('mitras.bandwidth.store', $mitra), ['effective_date' => '2026-10-24', 'bandwidth_down' => 530, 'price_per_mbps' => 21000])
            ->assertSessionHasNoErrors();
        $wrong = $mitra->bandwidthChanges()->whereDate('effective_date', '2026-10-24')->sole();
        $this->put(route('mitras.bandwidth.update', [$mitra, $wrong]), [
            'effective_date' => '2026-10-24', 'bandwidth_down' => 350, 'price_per_mbps' => 21000, 'notes' => 'Salah ketik 530',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(350, $wrong->fresh()->bandwidth_down);
        $this->post(route('mitras.bandwidth.store', $mitra), ['effective_date' => '2026-10-28', 'bandwidth_down' => 100, 'price_per_mbps' => 21000]);
        $this->post(route('mitras.bandwidth.store', $mitra), ['effective_date' => '2026-10-30', 'bandwidth_down' => 200, 'price_per_mbps' => 21000]);
        $this->post(route('mitras.bandwidth.store', $mitra), ['effective_date' => '2026-10-30', 'bandwidth_down' => 1, 'price_per_mbps' => 1])
            ->assertSessionHasErrors('effective_date');
        $extra = $mitra->bandwidthChanges()->whereDate('effective_date', '2026-10-28')->sole();
        $this->delete(route('mitras.bandwidth.destroy', [$mitra, $extra]))->assertSessionHas('success');
        $this->assertSame(3, $mitra->bandwidthChanges()->count());
        $this->assertSame(275, $mitra->fresh()->bandwidth_down, 'bandwidth saat ini = riwayat yang sudah berlaku (1 Okt)');
        $this->get(route('mitras.show', $mitra))->assertOk()->assertSee('Bandwidth Oktober 2026')->assertSee('Salah ketik 530');

        // Invoice Oktober dibuat → riwayat Oktober terkunci.
        $this->travelTo('2026-11-05');
        $this->post(route('mitras.invoices.store', $mitra), ['period' => '2026-10', 'base_price' => 10000000])->assertSessionHasNoErrors();
        $invoice = Billing::where('customer_service_id', $mitra->id)->sole();
        $this->assertEquals(8406667, $invoice->mitraInternetTotal());
        $this->put(route('mitras.bandwidth.update', [$mitra, $wrong]), [
            'effective_date' => '2026-10-24', 'bandwidth_down' => 400, 'price_per_mbps' => 21000,
        ])->assertSessionHas('error');
        $this->assertSame(350, $wrong->fresh()->bandwidth_down);
        $this->delete(route('mitras.bandwidth.destroy', [$mitra, $wrong]))->assertSessionHas('error');
        $this->put(route('mitras.update', $mitra), [
            'name' => $mitra->customer->name, 'bandwidth_down' => 999, 'price_components' => self::COMPONENTS, 'effective_date' => '2026-10-15',
        ])->assertSessionHasErrors('effective_date');
        $this->get(route('mitras.show', $mitra))->assertOk()->assertSee('Terkunci');

        // Bulan berikutnya: pakai hitungan sebelumnya, lalu catat upgrade & harga baru.
        $this->get(route('mitras.show', $mitra))->assertOk()->assertSee('Bandwidth November 2026')->assertSee('Pakai hitungan sebelumnya (200 Mbps');
        $this->post(route('mitras.bandwidth.carry-over', $mitra))->assertSessionHas('success');
        $carried = $mitra->bandwidthChanges()->whereDate('effective_date', '2026-11-01')->sole();
        $this->assertSame([200, 21000.0], [$carried->bandwidth_down, (float) $carried->price_per_mbps]);
        $this->post(route('mitras.bandwidth.store', $mitra), [
            'effective_date' => '2026-11-16', 'bandwidth_down' => 300, 'price_per_mbps' => 20000, 'notes' => 'Upgrade 300 Mbps',
        ])->assertSessionHasNoErrors();
        $this->getJson(route('mitras.invoices.preview', [$mitra, 'period' => '2026-11', 'base_price' => 0]))->assertOk()
            ->assertJsonPath('data.internet.lines.0.amount', 200 * 21000 * 15 / 30)
            ->assertJsonPath('data.internet.lines.1.amount', 300 * 20000 * 15 / 30);
        $this->get(route('mitras.show', $mitra))->assertOk()->assertSee('Bandwidth bulan ini sudah dicatat');

        // Take down: admin mengajukan, superadmin / owner menyetujui.
        $admin = User::factory()->create(['role' => 'staff']);
        $admin->assignRole('admin');
        $this->actingAs($admin);
        $this->post(route('mitras.invoices.takedown', [$mitra, $invoice]), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post(route('mitras.invoices.takedown', [$mitra, $invoice]), ['reason' => 'Riwayat bandwidth salah'])
            ->assertSessionHas('success');
        $takedown = MitraInvoiceTakedown::sole();
        $this->assertSame('pending', $takedown->status);
        $this->assertSame('unpaid', $invoice->fresh()->status, 'belum disetujui');
        $this->post(route('mitras.invoices.takedown', [$mitra, $invoice]), ['reason' => 'Dobel ajukan'])->assertSessionHas('error');
        $this->post(route('mitras.takedowns.approve', $takedown))->assertForbidden();
        $this->get(route('mitras.index'))->assertOk()->assertSee('Permintaan take down invoice')->assertDontSee('Setujui</button>', false);

        $this->actingAs($this->user); // superadmin
        $this->get(route('mitras.show', $mitra))->assertOk()->assertSee('Setujui take down');
        $this->post(route('mitras.takedowns.approve', $takedown), ['decision_note' => 'OK'])->assertSessionHas('success');
        $this->assertSame('approved', $takedown->fresh()->status);
        $this->assertSame('cancelled', $invoice->fresh()->status);

        // Setelah di-take down, riwayat Oktober bisa diperbaiki lagi dan invoice dibuat ulang (nomor sama).
        $this->put(route('mitras.bandwidth.update', [$mitra, $wrong]), [
            'effective_date' => '2026-10-25', 'bandwidth_down' => 350, 'price_per_mbps' => 21000,
        ])->assertSessionHas('success');
        $this->post(route('mitras.invoices.store', $mitra), ['period' => '2026-10', 'base_price' => 10000000])->assertSessionHasNoErrors();
        $this->assertSame('unpaid', $invoice->fresh()->status);
        $this->assertSame(24, $invoice->fresh()->price_breakdown['internet']['lines'][0]['days'], '275 Mbps kini 1–24 Okt');

        // Sudah ada pembayaran → tidak bisa di-take down; permintaan lain bisa ditolak.
        $this->post(route('billings.payments.store', $invoice), ['amount' => 100000, 'payment_date' => '2026-11-05', 'payment_method' => 'cash'])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin);
        $this->post(route('mitras.invoices.takedown', [$mitra, $invoice]), ['reason' => 'Coba take down'])->assertSessionHas('error');
        $this->actingAs($this->user);
        $this->travelTo('2026-12-01');
        $this->post(route('mitras.invoices.store', $mitra), ['period' => '2026-11', 'base_price' => 5000000])->assertSessionHasNoErrors();
        $nov = Billing::where('customer_service_id', $mitra->id)->whereDate('period_start', '2026-11-01')->sole();
        $this->actingAs($admin);
        $this->post(route('mitras.invoices.takedown', [$mitra, $nov]), ['reason' => 'Coba lagi'])->assertSessionHas('success');
        $this->actingAs($this->user);
        $this->post(route('mitras.takedowns.reject', MitraInvoiceTakedown::latest('id')->first()))->assertSessionHas('success');
        $this->assertSame('unpaid', $nov->fresh()->status);

        // Superadmin yang mengajukan langsung dijalankan.
        $this->post(route('mitras.invoices.takedown', [$mitra, $nov]), ['reason' => 'Langsung'])->assertSessionHas('success');
        $this->assertSame('cancelled', $nov->fresh()->status);
    }

    public function test_mitra_rates_change_and_status_do_not_touch_existing_invoices(): void
    {
        $this->travelTo('2026-11-06');
        $mitra = $this->registerMitra();
        $this->travelTo('2026-12-01');
        $this->post(route('mitras.invoices.store', $mitra), ['period' => '2026-11', 'base_price' => 5000000])->assertSessionHasNoErrors();
        $billing = Billing::where('customer_service_id', $mitra->id)->sole();
        // Tagihan = pokok 5.000.000 + admin 500.000 + BHP USO 87.500; rincian internet mulai 6 Nov:
        // 300 Mbps × 10.000 × 25/30 = 2.500.000 + 587.500.
        $this->assertEquals(5587500, $billing->total_amount);
        $this->assertEquals(3087500, $billing->mitraInternetTotal());

        $this->put(route('mitras.update', $mitra), [
            'name' => $mitra->customer->name,
            'bandwidth_down' => 500, 'bandwidth_up' => 250, 'status' => 'suspended', 'effective_date' => '2026-12-01',
            'price_components' => [['name' => 'BHP USO', 'type' => 'percent', 'value' => 2, 'basis' => 'base']],
        ])->assertSessionHasNoErrors();

        $mitra->refresh();
        $this->assertSame('500/250 Mbps', $mitra->bandwidthLabel());
        $this->assertSame('suspended', $mitra->status);
        $this->assertEquals(5587500, $billing->fresh()->total_amount, 'invoice yang sudah ada tidak berubah');
        $this->assertSame('unpaid', $billing->fresh()->status);

        $this->travelTo('2027-01-02');
        $this->post(route('mitras.invoices.store', $mitra), ['period' => '2026-12', 'base_price' => 5000000])->assertSessionHasNoErrors();
        $dec = Billing::where('customer_service_id', $mitra->id)->latest('id')->first();
        $this->assertEquals(5000000 + 100000, $dec->total_amount, 'pokok + tarif baru BHP USO 2% dari pokok');
        $this->assertEquals(5166667 + 100000, $dec->mitraInternetTotal(), '500 Mbps × 10.000 × 31/30 + BHP USO 2%');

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

        // Internet 200 Mbps × 1.000 × 30/30 = 200.000 + BHP USO 1,75% dari pokok (admin bawaan 0%) = 217.500;
        // tagihan = pokok 1.000.000 + BHP USO 17.500 = 1.017.500; cashback = 1.017.500 − 217.500.
        $this->api()->postJson("/api/v1/mitras/{$id}/invoices/preview", ['base_price' => 1000000, 'period' => '2026-11'])->assertOk()
            ->assertJsonPath('data.internet.lines.0.amount', 200000)
            ->assertJsonPath('data.internet.total', 217500)
            ->assertJsonPath('data.invoice.total', 1017500)
            ->assertJsonPath('data.cashback.amount', 800000)
            ->assertJsonPath('data.suggested_downtime_hours', 0);

        $this->travelTo('2026-12-01');
        $invoice = $this->api()->postJson("/api/v1/mitras/{$id}/invoices", ['period' => '2026-11', 'base_price' => 1000000])->assertCreated()
            ->assertJsonPath('data.period', '2026-11')
            ->assertJsonPath('data.billing_period', '2026-12')
            ->assertJsonPath('data.total_amount', 1017500)
            ->assertJsonPath('data.internet.total', 217500)
            ->assertJsonPath('data.cashback', 800000)
            ->json('data.id');
        $this->api()->postJson("/api/v1/mitras/{$id}/invoices", ['period' => '2026-11', 'base_price' => 5])->assertUnprocessable();
        $this->api()->putJson("/api/v1/mitras/{$id}/invoices/{$invoice}", ['base_price' => 2000000])->assertOk()
            ->assertJsonPath('data.total_amount', 2035000)
            ->assertJsonPath('data.internet.total', 235000)
            ->assertJsonPath('data.cashback', 1800000);

        $this->api()->getJson('/api/v1/mitras')->assertOk()
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('meta.summary.unpaid_invoices', 1);
        $this->api()->getJson("/api/v1/mitras/{$id}")->assertOk()->assertJsonCount(1, 'data.invoices');
        $this->api()->putJson("/api/v1/mitras/{$id}", ['name' => 'CV Net API', 'bandwidth_down' => 250, 'effective_date' => '2026-12-01'])->assertOk()->assertJsonPath('data.bandwidth.down', 250);
        $this->api('customers.view')->getJson('/api/v1/customers')->assertOk()->assertJsonMissing(['name' => 'CV Net API']);

        // Riwayat bandwidth & bulan berikutnya lewat API; daftar take down.
        $this->api()->getJson("/api/v1/mitras/{$id}")->assertOk()
            ->assertJsonPath('data.invoiced_until', '2026-11-30')
            ->assertJsonPath('data.next_month.period', '2026-12')
            ->assertJsonPath('data.bandwidth_history.0.editable', false);
        $this->api()->postJson("/api/v1/mitras/{$id}/bandwidth", ['effective_date' => '2026-11-20', 'bandwidth_down' => 300, 'price_per_mbps' => 900])
            ->assertUnprocessable();
        $this->api()->postJson("/api/v1/mitras/{$id}/bandwidth", ['effective_date' => '2026-12-15', 'bandwidth_down' => 300, 'price_per_mbps' => 900])
            ->assertCreated()->assertJsonPath('data.bandwidth_down', 300);
        $this->api()->getJson('/api/v1/mitras/take-downs')->assertOk()->assertJsonCount(0, 'data');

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

        // Akun login tertaut terkunci (halaman ubah tidak menawarkan akun lain); email kontak tetap bisa diubah.
        $spare = User::factory()->create(['name' => 'Akun Mitra Cadangan', 'role' => 'mitra']);
        $this->get(route('mitras.edit', $mitra))->assertOk()->assertSee('terkunci')
            ->assertDontSee('Akun Mitra Cadangan')->assertDontSee('name="mitra_user_id"', false);
        $edit = ['name' => 'CV Mitra Gudang', 'email' => 'lain@contoh.test', 'bandwidth_down' => 300, 'price_components' => self::COMPONENTS,
            'cashback_payout_day' => 10, 'effective_date' => '2026-11-06'];
        $this->put(route('mitras.update', $mitra), $edit)->assertSessionHasNoErrors();
        $this->assertSame([$account->id, 'lain@contoh.test'], [$mitra->customer->fresh()->mitra_user_id, $mitra->customer->fresh()->email]);
        $this->put(route('mitras.update', $mitra), $edit + ['mitra_user_id' => $spare->id])->assertSessionHasErrors('mitra_user_id');
        $this->assertSame($account->id, $mitra->customer->fresh()->mitra_user_id);

        $this->travelTo('2026-12-01');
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
            ->assertSee('CV Mitra Gudang')->assertSee($billing->invoice_number)->assertSee('5.587.500')
            ->assertDontSee($otherBilling->invoice_number)->assertDontSee('Daftar Mitra');
        $this->get(route('mitra-portal.invoice', $billing))->assertOk()->assertSee($billing->invoice_number);
        $this->get(route('mitra-portal.invoice', $otherBilling))->assertNotFound();

        $this->mock(ApiAuthService::class)->shouldReceive('userFromToken')->andReturn($account);
        $this->withHeaders(['Authorization' => 'Bearer mitra-token'])->getJson('/api/v1/mitra/me')->assertOk()
            ->assertJsonPath('data.mitra.name', 'CV Mitra Gudang')
            ->assertJsonPath('data.mitra.user_id', $account->id)
            ->assertJsonPath('data.invoices.0.total_amount', 5587500)
            ->assertJsonPath('data.invoices.0.cashback', 2500000)
            ->assertJsonCount(1, 'data.invoices');
        $this->withHeaders(['Authorization' => 'Bearer mitra-token'])->getJson('/api/v1/mitras')->assertForbidden();

        // Akun staf biasa tidak bisa memakai /mitra/me; akun mitra yang belum ditautkan melihat pesan.
        $unlinked = User::factory()->create(['role' => 'mitra']);
        $this->actingAs($unlinked)->get(route('mitra-portal.index'))->assertOk()->assertSee('Akun mitra belum ditautkan');
        $this->actingAs($staff)->get(route('mitra-portal.index'))->assertForbidden();
    }

    public function test_takedown_request_notifies_approvers_and_decision_reaches_requester(): void
    {
        $this->travelTo('2026-10-01');
        $mitra = $this->registerMitra(['activation_date' => '2026-10-01']);
        $this->travelTo('2026-11-05');
        $this->post(route('mitras.invoices.store', $mitra), ['period' => '2026-10', 'base_price' => 1000000])->assertSessionHasNoErrors();
        $invoice = Billing::where('customer_service_id', $mitra->id)->sole();

        $admin = User::factory()->create(['role' => 'staff']);
        $admin->assignRole('admin');
        $this->actingAs($admin)->post(route('mitras.invoices.takedown', [$mitra, $invoice]), ['reason' => 'Bandwidth salah input'])
            ->assertSessionHas('success');
        $takedown = MitraInvoiceTakedown::sole();

        // Superadmin (pemegang mitras.invoices.takedown) mendapat tugas approval; pengaju tidak.
        $task = UserNotification::where('user_id', $this->user->id)->where('subject_type', $takedown->getMorphClass())->sole();
        $this->assertSame(['approval', 'pending', 'billing'], [$task->category, $task->approval_status, $task->module]);
        $this->assertStringContainsString($invoice->invoice_number, $task->title);
        $this->assertStringContainsString('Bandwidth salah input', (string) $task->body);
        $this->assertSame(route('mitras.show', $mitra, false), $task->url);
        $this->assertSame(0, UserNotification::where('user_id', $admin->id)->count());

        $this->actingAs($this->user)->getJson(route('live.summary'))->assertOk()->assertJsonPath('items.mitra_takedowns.count', 1);
        $this->get(route('inbox.dropdown'))->assertOk()->assertSee('Take down invoice mitra');
        $this->actingAs($admin)->getJson(route('live.summary'))->assertOk()->assertJsonMissingPath('items.mitra_takedowns');

        // Ditolak → tugas ikut berstatus ditolak, pengaju dikabari.
        $this->actingAs($this->user)->post(route('mitras.takedowns.reject', $takedown), ['decision_note' => 'Cek ulang dulu'])->assertSessionHas('success');
        $this->assertSame('rejected', $task->fresh()->approval_status);
        $info = UserNotification::where('user_id', $admin->id)->sole();
        $this->assertSame(['activity', 'rejected'], [$info->category, $info->approval_status]);
        $this->assertStringContainsString('ditolak', $info->title);
        $this->assertStringContainsString('Cek ulang dulu', (string) $info->body);
        $this->getJson(route('live.summary'))->assertJsonPath('items.mitra_takedowns.count', 0);

        // Diajukan lagi lalu disetujui → kabar "disetujui" ke pengaju.
        $this->actingAs($admin)->post(route('mitras.invoices.takedown', [$mitra, $invoice]), ['reason' => 'Bandwidth salah input lagi']);
        $second = MitraInvoiceTakedown::where('status', 'pending')->sole();
        $this->actingAs($this->user)->post(route('mitras.takedowns.approve', $second))->assertSessionHas('success');
        $this->assertSame('approved', UserNotification::where('user_id', $this->user->id)->where('subject_id', $second->id)
            ->where('subject_type', $second->getMorphClass())->sole()->approval_status);
        $this->assertStringContainsString('disetujui', UserNotification::where('user_id', $admin->id)->where('subject_id', $second->id)->sole()->title);

        // Superadmin yang mengajukan sendiri langsung dijalankan: tanpa tugas approval.
        $this->post(route('mitras.invoices.store', $mitra), ['period' => '2026-10', 'base_price' => 1000000])->assertSessionHasNoErrors();
        $this->post(route('mitras.invoices.takedown', [$mitra, $invoice->fresh()]), ['reason' => 'Langsung dibatalkan']);
        $own = MitraInvoiceTakedown::latest('id')->first();
        $this->assertSame('approved', $own->status);
        $this->assertSame(0, UserNotification::where('subject_type', $own->getMorphClass())->where('subject_id', $own->id)->count());
    }
}
