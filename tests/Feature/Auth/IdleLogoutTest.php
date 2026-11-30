<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\LogoutIdleSession;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Logout otomatis setelah SESSION_IDLE_TIMEOUT menit tanpa aktivitas.
 */
class IdleLogoutTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['session.idle_timeout' => 10]);
        $this->user = User::factory()->withBillingRole(Permissions::ADMIN)->create();
        $this->travelTo('2026-11-29 08:00:00');
    }

    public function test_session_survives_while_user_is_active(): void
    {
        $this->actingAs($this->user)->get(route('guide.index'))->assertOk();

        $this->travel(9)->minutes();
        $this->get(route('guide.index'))->assertOk();

        $this->travel(9)->minutes();
        $this->get(route('guide.index'))->assertOk();
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_idle_session_is_logged_out_on_next_request(): void
    {
        $this->actingAs($this->user)->get(route('guide.index'))->assertOk();

        $this->travel(10 * 60 + LogoutIdleSession::GRACE + 1)->seconds();

        $this->get(route('guide.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', LogoutIdleSession::message(10));
        $this->assertGuest();

        $log = AuditLog::where('event', 'auth.idle_logout')->sole();
        $this->assertSame($this->user->id, $log->user_id);
        $this->assertSame('server', $log->meta['source']);
    }

    public function test_live_polling_does_not_count_as_activity(): void
    {
        $this->actingAs($this->user)->get(route('billings.dashboard'))->assertOk();

        foreach ([3, 3, 3] as $minutes) {
            $this->travel($minutes)->minutes();
            $this->withHeaders(['X-Live-Refresh' => '1'])->get(route('billings.dashboard'))->assertOk();
            $this->flushHeaders();
            $this->getJson(route('live.summary'))->assertOk();
        }

        $this->travel(3)->minutes(); // total 12 menit tanpa aktivitas nyata (> 10 menit + kelonggaran)

        $this->withHeaders(['X-Live-Refresh' => '1'])->get(route('billings.dashboard'))
            ->assertUnauthorized()
            ->assertJson(['message' => LogoutIdleSession::message(10)]);
        $this->assertGuest();
    }

    public function test_changing_a_filter_counts_as_activity(): void
    {
        $this->actingAs($this->user)->get(route('customers.index'))->assertOk();

        $this->travel(8)->minutes();
        $this->withHeaders(['X-Live-Refresh' => '1', 'X-Live-Filter' => '1'])->get(route('customers.index', ['search' => 'a']))->assertOk();
        $this->flushHeaders();

        $this->travel(8)->minutes();
        $this->get(route('customers.index'))->assertOk();
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_ping_from_browser_keeps_session_alive(): void
    {
        $this->actingAs($this->user)->get(route('guide.index'))->assertOk();

        $this->travel(8)->minutes();
        $this->postJson(route('session.ping'))->assertOk()->assertJson(['idle_timeout' => 600]);

        $this->travel(8)->minutes();
        $this->get(route('guide.index'))->assertOk();
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_browser_idle_logout_shows_message_on_login_page(): void
    {
        $this->actingAs($this->user)->post(route('logout'), ['reason' => 'idle'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', LogoutIdleSession::message(10));
        $this->assertGuest();

        $this->get(route('login'))->assertOk()->assertSee('tidak ada aktivitas selama 10 menit');
        $this->assertSame('browser', AuditLog::where('event', 'auth.idle_logout')->sole()->meta['source']);
        $this->assertSame(0, AuditLog::where('event', 'auth.logout')->count());
    }

    public function test_layout_exposes_idle_settings_and_zero_disables_the_feature(): void
    {
        $this->actingAs($this->user)->get(route('guide.index'))->assertOk()
            ->assertSee('name="idle-timeout" content="600"', false)
            ->assertSee('assets/js/idle.js', false);

        config(['session.idle_timeout' => 0]);
        $this->get(route('guide.index'))->assertOk()->assertDontSee('name="idle-timeout"', false);

        $this->travel(3)->hours();
        $this->get(route('guide.index'))->assertOk();
        $this->assertAuthenticatedAs($this->user);
    }
}
