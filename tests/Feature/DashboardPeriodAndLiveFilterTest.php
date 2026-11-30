<?php

namespace Tests\Feature;

use App\Models\BillingPeriod;
use App\Models\User;
use App\Support\Permissions;
use Tests\Feature\Finance\FinanceTestCase;

/**
 * Dashboard memilih periode bulan ini secara otomatis; filter tanpa tombol Cari.
 */
class DashboardPeriodAndLiveFilterTest extends FinanceTestCase
{
    private function selectedPeriod($response): ?string
    {
        preg_match('/<option value="(\d*)"\s+selected/', $response->getContent(), $m);

        return $m[1] ?? null;
    }

    public function test_dashboard_selects_current_month_period_by_default(): void
    {
        $this->travelTo('2026-11-15 09:00');
        $this->period(2026, 10);
        $november = $this->period(2026, 11);
        $this->period(2026, 12);

        $response = $this->get(route('billings.dashboard'))->assertOk();
        $this->assertSame((string) $november->id, $this->selectedPeriod($response));
    }

    public function test_dashboard_falls_back_to_nearest_period_preferring_the_past(): void
    {
        $this->travelTo('2026-11-15 09:00');
        $this->period(2026, 8);
        $october = $this->period(2026, 10);
        $this->period(2026, 12);

        $this->assertSame((string) $october->id, $this->selectedPeriod($this->get(route('billings.dashboard'))->assertOk()));
        $this->assertSame(3, BillingPeriod::count(), 'tidak membuat periode baru bila ada periode terdekat');
    }

    public function test_dashboard_creates_current_month_draft_period_when_none_exist(): void
    {
        $this->travelTo('2026-11-15 09:00');

        $response = $this->get(route('billings.dashboard'))->assertOk();

        $period = BillingPeriod::sole();
        $this->assertSame([2026, 11, 'draft'], [$period->year, $period->month, $period->status]);
        $this->assertSame(0, $period->billings()->count());
        $this->assertSame((string) $period->id, $this->selectedPeriod($response));

        // Dibuka lagi: tidak membuat periode kedua.
        $this->get(route('billings.dashboard'))->assertOk();
        $this->assertSame(1, BillingPeriod::count());
    }

    public function test_user_without_period_permission_does_not_create_period(): void
    {
        $this->travelTo('2026-11-15 09:00');
        $operator = User::factory()->withBillingRole(Permissions::OPERATOR)->create();
        $this->assertFalse($operator->can('billing-periods.manage'));

        $this->actingAs($operator)->get(route('billings.dashboard'))->assertOk();
        $this->assertSame(0, BillingPeriod::count());
    }

    public function test_all_periods_can_still_be_chosen_explicitly(): void
    {
        $this->travelTo('2026-11-15 09:00');
        $this->period(2026, 11);

        $response = $this->get(route('billings.dashboard', ['billing_period_id' => '']))->assertOk();
        $this->assertSame('', $this->selectedPeriod($response) ?? '');
        $response->assertSee('Semua periode');
    }

    public function test_filters_update_automatically_without_visible_search_button(): void
    {
        $this->get(route('customers.index'))->assertOk()
            ->assertSee('data-live-filter', false)
            ->assertSee('<button type="submit" class="visually-hidden">Terapkan filter</button>', false)
            ->assertDontSee('<i class="bx bx-search me-1" aria-hidden="true"></i>Cari', false);

        // Dashboard memuat ulang penuh (grafik & live ikut periode).
        $this->get(route('billings.dashboard'))->assertOk()
            ->assertSee('data-auto-submit-form', false)
            ->assertDontSee('data-live-filter', false);

        // Permintaan filter hanya merender konten.
        $this->withHeaders(['X-Live-Refresh' => '1', 'X-Live-Filter' => '1'])
            ->get(route('customers.index', ['search' => 'abc']))->assertOk()
            ->assertDontSee('layout-menu', false)
            ->assertSee('data-live-filter', false);
    }
}
