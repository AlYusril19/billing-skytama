<?php

namespace Tests\Feature\Finance;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Cashier\CashierService;
use App\Services\Receipts\ReceiptDesignService;
use App\Support\Permissions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** Konfigurasi → Desain Struk 58mm: dipakai struk web 58mm & dikirim ke APK. */
class ReceiptDesignTest extends FinanceTestCase
{
    private function form(array $over = []): array
    {
        return array_replace([
            'logo_width' => 'medium', 'shop_name' => 'SKYTAMA NET', 'shop_name_style' => 'large',
            'header_lines' => "Jl. Raya Kalikatir 1\nWA 0812-0000-1111", 'title' => 'BUKTI BAYAR INTERNET',
            'title_style' => 'inverted', 'separator' => '=', 'total_style' => 'large',
            'labels' => ['total' => 'JUMLAH', 'cash' => 'Uang', 'change' => 'Kembalian'],
            'footer_lines' => "Terima kasih atas pembayarannya\nCS 0812-0000-2222",
            'footer_provisional' => 'Sementara, menunggu pengesahan.',
        ], $over);
    }

    public function test_only_configuration_managers_can_edit_design(): void
    {
        $admin = User::factory()->withBillingRole(Permissions::ADMIN)->create();
        $kasir = User::factory()->withBillingRole(Permissions::CASHIER)->create();

        $this->actingAs($admin)->get(route('configurations.receipt'))->assertOk()->assertSee('Desain Struk 58mm')->assertSee('escpos.js', false);
        $this->actingAs($kasir)->get(route('configurations.receipt'))->assertForbidden();
        $this->actingAs($kasir)->put(route('configurations.receipt.update'), $this->form())->assertForbidden();
    }

    public function test_saved_design_is_used_by_web_thermal_receipt_and_audited(): void
    {
        $admin = User::factory()->withBillingRole(Permissions::ADMIN)->create();
        $this->actingAs($admin)->put(route('configurations.receipt.update'), $this->form())
            ->assertRedirect(route('configurations.receipt'))->assertSessionHas('success');

        $design = app(ReceiptDesignService::class)->get();
        $this->assertSame('BUKTI BAYAR INTERNET', $design['title']);
        $this->assertSame('JUMLAH', $design['labels']['total']);
        $this->assertSame('Tanggal', $design['labels']['date'], 'Label kosong kembali ke bawaan.');
        $this->assertNotNull($design['version']);
        $this->assertTrue(AuditLog::where('event', 'configuration.receipt_design_updated')->exists());

        // Struk loket kasir di web memakai desain.
        $this->travelTo('2026-10-01');
        $service = $this->activeService('2026-06-01', customer: $this->makeCustomer(['name' => 'Siti']));
        app(BillingService::class)->generate($this->period(2026, 10));
        $bill = Billing::where('customer_service_id', $service->id)->sole();
        $kasir = User::factory()->withBillingRole(Permissions::CASHIER)->create();
        $receipt = app(CashierService::class)->pay($service->customer, [$bill->id], 200000, false, $kasir);

        $this->actingAs($kasir)->get(route('cashier.receipt', $receipt))->assertOk()
            ->assertSee('SKYTAMA NET')->assertSee('WA 0812-0000-1111')->assertSee('BUKTI BAYAR INTERNET')
            ->assertSee('JUMLAH')->assertSee('Kembalian')->assertSee('Terima kasih atas pembayarannya')
            ->assertDontSee('KWITANSI PEMBAYARAN');
    }

    public function test_logo_is_converted_to_printer_raster_and_can_be_removed(): void
    {
        Storage::fake('public');
        $admin = User::factory()->withBillingRole(Permissions::ADMIN)->create();
        $this->actingAs($admin)->put(route('configurations.receipt.update'), $this->form([
            'logo' => UploadedFile::fake()->image('logo.png', 600, 300), 'logo_enabled' => 1, 'logo_width' => 'large',
        ]))->assertRedirect();

        $d = app(ReceiptDesignService::class)->get();
        $this->assertTrue($d['logo_enabled']);
        Storage::disk('public')->assertExists($d['logo_path']);
        $this->assertSame(0, $d['logo_raster']['width'] % 8);
        $this->assertLessThanOrEqual(ReceiptDesignService::PAPER_DOTS, $d['logo_raster']['width']);
        $this->assertSame(352, $d['logo_raster']['width']);
        $this->assertSame(176, $d['logo_raster']['height']);
        $this->assertSame($d['logo_raster']['bytes_per_row'] * $d['logo_raster']['height'], strlen(base64_decode($d['logo_raster']['data'])));
        $this->assertStringStartsWith('data:image/png;base64,', $d['logo_preview']);

        // Ganti lebar → dikonversi ulang tanpa unggah ulang.
        $this->actingAs($admin)->put(route('configurations.receipt.update'), $this->form(['logo_enabled' => 1, 'logo_width' => 'small']));
        $this->assertSame(160, app(ReceiptDesignService::class)->get()['logo_raster']['width']);

        $this->actingAs($admin)->put(route('configurations.receipt.update'), $this->form(['remove_logo' => 1]));
        $d = app(ReceiptDesignService::class)->get();
        $this->assertNull($d['logo_raster']);
        $this->assertFalse($d['logo_enabled']);
        $this->assertSame([], Storage::disk('public')->allFiles('receipts'));
    }

    public function test_design_is_sent_to_apk_without_server_paths(): void
    {
        $admin = User::factory()->withBillingRole(Permissions::ADMIN)->create();
        $this->actingAs($admin)->put(route('configurations.receipt.update'), $this->form());
        $kasir = User::factory()->withBillingRole(Permissions::CASHIER)->create();

        config(['services.gudang.url' => 'http://gudang.test']);
        Http::fake(['http://gudang.test/api/auth/me' => Http::response(['data' => ['id' => $kasir->master_user_id, 'status' => 'aktif', 'role' => $kasir->role]])]);
        $res = $this->withToken('tok')->getJson('/api/v1/mobile/profile')->assertOk()
            ->assertJsonPath('data.receipt_design.title', 'BUKTI BAYAR INTERNET')
            ->assertJsonPath('data.receipt_design.labels.total', 'JUMLAH');
        $this->assertArrayNotHasKey('logo_path', $res->json('data.receipt_design'));
        $this->assertArrayNotHasKey('logo_preview', $res->json('data.receipt_design'));
    }
}
