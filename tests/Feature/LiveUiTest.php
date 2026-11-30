<?php

namespace Tests\Feature;

use App\Models\Billing;
use App\Models\CollectionReceipt;
use App\Models\Collector;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Payment\PaymentService;
use App\Support\Permissions;
use App\Support\UserGuides;
use Tests\Feature\Finance\FinanceTestCase;

/**
 * Tampilan dinamis: mode X-Live-Refresh, badge /live/summary, dashboard live, panduan per role.
 */
class LiveUiTest extends FinanceTestCase
{
    public function test_live_refresh_request_renders_only_content_with_live_regions(): void
    {
        $this->travelTo('2026-11-10 09:00');

        $full = $this->get(route('billings.dashboard'))->assertOk();
        $full->assertSee('layout-menu', false)->assertSee('data-live-page', false)->assertSee('assets/js/live.js', false);

        $partial = $this->withHeaders(['X-Live-Refresh' => '1'])->get(route('billings.dashboard'))->assertOk();
        $partial->assertDontSee('layout-menu', false)
            ->assertDontSee('assets/js/live.js', false)
            ->assertSee('data-live-region="today"', false)
            ->assertSee('data-live-region="summary"', false)
            ->assertSee('data-live-region="daily-chart"', false);
    }

    public function test_dashboard_shows_today_collections_and_daily_chart(): void
    {
        $this->travelTo('2026-11-10 09:00');
        $service = $this->activeService('2026-06-01');
        app(BillingService::class)->generate($this->period(2026, 11));
        app(PaymentService::class)->record(Billing::sole(), ['amount' => 150000, 'payment_date' => '2026-11-10', 'payment_method' => 'cash']);

        $this->get(route('billings.dashboard'))->assertOk()
            ->assertSee('Uang masuk hari ini')
            ->assertSee('Rp</span> <span class="text-nowrap">150.000', false)
            ->assertSee('"data":[0,0,0,0,0,0,0,0,0,0,0,0,0,150000]', false)
            ->assertSee('data-relative', false);

        $this->assertNotNull($service);
    }

    public function test_live_summary_only_returns_counts_the_user_may_see(): void
    {
        $this->travelTo('2026-11-10 09:00');
        $admin = User::factory()->withBillingRole(Permissions::ADMIN)->create();
        $operator = User::factory()->withBillingRole(Permissions::OPERATOR)->create();
        $collector = User::factory()->withBillingRole(Permissions::COLLECTOR)->create();

        $adminItems = $this->actingAs($admin)->getJson(route('live.summary'))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->json('items');
        $this->assertArrayHasKey('receipts_pending', $adminItems);
        $this->assertArrayHasKey('network_approval', $adminItems);
        $this->assertSame(0, $adminItems['receipts_pending']['count']);

        $operatorItems = $this->actingAs($operator)->getJson(route('live.summary'))->json('items');
        $this->assertArrayHasKey('receipts_pending', $operatorItems, 'operator boleh mengesahkan setoran');
        $this->assertArrayNotHasKey('network_approval', $operatorItems, 'operator tidak menyetujui tindakan jaringan');

        $this->assertSame([], $this->actingAs($collector)->getJson(route('live.summary'))->json('items'));
    }

    public function test_billing_list_filters_by_due_date_from_dashboard_link(): void
    {
        $this->travelTo('2026-11-05 09:00');
        $this->activeService('2026-06-01');
        app(BillingService::class)->generate($this->period(2026, 11));
        $billing = Billing::sole();

        $this->get(route('billings.index', ['status' => 'unpaid', 'due_from' => $billing->due_date->toDateString(), 'due_to' => $billing->due_date->toDateString()]))
            ->assertOk()->assertSee($billing->invoice_number);
        $this->get(route('billings.index', ['due_from' => '2030-01-01']))
            ->assertOk()->assertDontSee($billing->invoice_number);
    }

    public function test_user_guides_are_filtered_by_permission_and_rendered_from_markdown(): void
    {
        foreach (UserGuides::GUIDES as $key => $guide) {
            $this->assertFileExists(UserGuides::path($guide['file']), "file panduan {$key}");
        }

        // Superadmin (factory bawaan) melihat semua.
        $this->get(route('guide.index'))->assertOk()->assertSee('Superadmin: akses & pengaturan')->assertSee('Petugas kolektif (lapangan)');
        $this->get(route('guide.show', 'mulai'))->assertOk()->assertSee('Selamat datang di Skytama Billing', false)->assertSee('<table>', false);

        $operator = User::factory()->withBillingRole(Permissions::OPERATOR)->create();
        $this->actingAs($operator)->get(route('guide.index'))->assertOk()
            ->assertSee('Kasir &amp; layanan pelanggan', false)
            ->assertDontSee('Superadmin: akses & pengaturan');
        $this->actingAs($operator)->get(route('guide.show', 'superadmin'))->assertForbidden();
        $this->actingAs($operator)->get(route('guide.show', 'tidak-ada'))->assertNotFound();

        // Role kolektif: panduan petugas hanya bila terdaftar aktif sebagai petugas.
        $field = User::factory()->withBillingRole(Permissions::COLLECTOR)->create();
        $this->actingAs($field)->get(route('guide.index'))->assertOk()->assertDontSee('Petugas kolektif (lapangan)');
        Collector::create(['user_id' => $field->id, 'is_active' => true]);
        $this->actingAs($field)->get(route('guide.index'))->assertOk()
            ->assertSee('Petugas kolektif (lapangan)')
            ->assertDontSee('Kasir &amp; layanan pelanggan', false);
        $this->actingAs($field)->get(route('guide.show', 'petugas'))->assertOk()->assertSee('Cetak ulang');
    }

    public function test_sidebar_has_badge_hooks_and_guide_menu(): void
    {
        $this->get(route('billings.dashboard'))->assertOk()
            ->assertSee('data-live-badges="'.route('live.summary').'"', false)
            ->assertSee('data-badge-key="receipts_pending"', false)
            ->assertSee('Panduan Pengguna');
    }

    public function test_live_pages_render_indicator(): void
    {
        foreach (['network.actions.index', 'online-payments.index', 'collection.receipts.index', 'collection.sync.index', 'notifications.index'] as $route) {
            $this->get(route($route))->assertOk()->assertSee('data-live-page', false);
            $this->withHeaders(['X-Live-Refresh' => '1'])->get(route($route))->assertOk()
                ->assertSee('data-live-region', false)->assertDontSee('layout-menu', false);
            $this->flushHeaders();
        }
        $this->assertSame(0, CollectionReceipt::count());
    }
}
