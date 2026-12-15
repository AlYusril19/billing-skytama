<?php

namespace Tests\Feature\Finance;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * Server yang menjalankan migration mitra reseller versi v0.1.12 tidak punya tabel mitra_invoice_takedowns
 * (ditambah ke migration lama di v0.1.13) → /mitras error 500. Migration 2026_12_20_100000 melengkapinya.
 */
class MitraTakedownMigrationTest extends FinanceTestCase
{
    private function jalankan(): void
    {
        (require database_path('migrations/2026_12_20_100000_lengkapi_mitra_reseller_takedown.php'))->up();
    }

    public function test_melengkapi_server_yang_menjalankan_versi_lama(): void
    {
        // keadaan server produksi: tambahan v0.1.13 tidak ada
        Schema::drop('mitra_invoice_takedowns');
        DB::table('configurations')->where('key', 'mitra_prorate_days')->delete();
        Permission::where('name', 'mitras.invoices.takedown')->delete();
        $this->get(route('mitras.index'))->assertStatus(500);

        $this->jalankan();

        $this->assertTrue(Schema::hasTable('mitra_invoice_takedowns'));
        $this->assertSame('30', DB::table('configurations')->where('key', 'mitra_prorate_days')->value('value'));
        $this->assertTrue(Permission::where('name', 'mitras.invoices.takedown')->exists());
        $this->get(route('mitras.index'))->assertOk();
    }

    public function test_tidak_mengubah_db_yang_sudah_lengkap(): void
    {
        DB::table('configurations')->where('key', 'mitra_prorate_days')->update(['value' => '0']);

        $this->jalankan();
        $this->jalankan();

        $this->assertSame('0', DB::table('configurations')->where('key', 'mitra_prorate_days')->value('value'), 'setelan admin tidak ditimpa');
        $this->assertSame(1, Permission::where('name', 'mitras.invoices.takedown')->count());
        $this->get(route('mitras.index'))->assertOk();
    }
}
