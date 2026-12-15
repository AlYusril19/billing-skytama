<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Collection\CollectorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sidebar: menu kerja utama tiap role tampil paling atas. */
class SidebarRoleMenuTest extends TestCase
{
    use RefreshDatabase;

    /** Label menu sidebar (judul bagian, grup, dan item) sesuai urutan tampil. */
    private function sidebar(User $user): array
    {
        $html = $this->actingAs($user)->get(route('inbox.index'))->assertOk()->getContent();
        preg_match('#<aside id="layout-menu".*?</aside>#s', $html, $m);
        preg_match_all('#<(?:span class="menu-header-text"|div)>([^<]+)</#', $m[0] ?? '', $labels);

        return array_map(fn ($l) => trim(html_entity_decode($l)), $labels[1]);
    }

    public function test_cashier_sees_cashier_work_menu_first(): void
    {
        $labels = $this->sidebar(User::factory()->withBillingRole('kasir')->create());

        $this->assertSame(['Dashboard', 'Menu Kerja', 'Layani Pembayaran', 'Laporan Kas'], array_slice($labels, 0, 4));
        // Kasir tidak punya menu lain: judul "Menu Lainnya" tanpa isi tidak ditampilkan.
        $this->assertNotContains('Menu Lainnya', $labels);
        // Diambil dari grupnya: grup Kasir tidak muncul lagi (isinya sudah di atas).
        $this->assertNotContains('Kasir', $labels);
        $this->assertSame(1, count(array_keys($labels, 'Layani Pembayaran')));
    }

    public function test_collector_sees_tasks_first(): void
    {
        $admin = User::factory()->withBillingRole('admin')->create();
        $collector = User::factory()->withoutAccess()->create();
        app(CollectorService::class)->appoint($collector, null, null, $admin);

        $labels = $this->sidebar($collector->fresh());

        $this->assertSame(['Dashboard', 'Menu Kerja', 'Tugas Saya', 'App Offline'], array_slice($labels, 0, 4));
        $this->assertSame(1, count(array_keys($labels, 'Tugas Saya')));
    }

    public function test_admin_keeps_grouped_menu_with_customers_then_billing_then_cashier(): void
    {
        $labels = $this->sidebar(User::factory()->withBillingRole('admin')->create());

        $this->assertNotContains('Menu Kerja', $labels);
        $this->assertSame('Dashboard', $labels[0]);
        $this->assertSame(['Pelanggan & Penagihan', 'Pelanggan'], array_slice($labels, 1, 2));
        $this->assertLessThan(array_search('Kasir', $labels), array_search('Penagihan', $labels));
    }

    public function test_admin_menu_is_split_into_titled_sections(): void
    {
        $labels = $this->sidebar(User::factory()->withBillingRole('admin')->create());

        $sections = ['Pelanggan & Penagihan', 'Jaringan & Laporan', 'Pengaturan', 'Bantuan'];
        $positions = array_map(fn ($h) => array_search($h, $labels, true), $sections);
        $this->assertNotContains(false, $positions);
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions);
        $this->assertContains('Landing Page', $labels);
        $this->assertNotContains('Konfigurasi Landing Page', $labels);
    }

    public function test_group_with_single_visible_item_is_shown_as_direct_link(): void
    {
        $html = $this->actingAs(User::factory()->withBillingRole('operator')->create())
            ->get(route('inbox.index'))->assertOk()->getContent();

        // Operator hanya boleh Review Restore: tampil langsung, bukan dropdown "Suspend & Restore".
        $this->assertStringNotContainsString('<div>Suspend &amp; Restore</div>', $html);
        $this->assertMatchesRegularExpression('#<a href="[^"]+" class="menu-link"[^>]*>\s*<i class="menu-icon tf-icons bx bx-block"[^>]*></i>\s*<div>Review Restore</div>#', $html);
    }

    public function test_cashier_and_mitra_groups_use_different_icons(): void
    {
        $html = $this->actingAs(User::factory()->withBillingRole('admin')->create())
            ->get(route('inbox.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#bx-wallet"[^>]*></i>\s*<div>Kasir</div>#', $html);
        $this->assertMatchesRegularExpression('#bx-buildings"[^>]*></i>\s*<div>Mitra Reseller</div>#', $html);
    }
}
