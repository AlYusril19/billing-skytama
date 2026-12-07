<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Models\UserNotification;
use App\Services\Auth\AccountInactiveException;
use App\Services\NotificationCenter\NotificationCenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\FakesGudang;
use Tests\TestCase;

/** User berstatus nonaktif tidak bisa login (web & API) dan tidak menerima notifikasi apa pun. */
class InactiveUserTest extends TestCase
{
    use FakesGudang, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeGudang();
    }

    public function test_inactive_user_cannot_log_in_on_web_and_gudang_token_is_revoked(): void
    {
        $this->gudangUser['status'] = 'nonaktif';

        $this->post(route('login'), ['email' => $this->gudangUser['email'], 'password' => $this->gudangPassword])
            ->assertRedirect()
            ->assertSessionHasErrors(['email' => AccountInactiveException::MESSAGE]);

        $this->assertGuest();
        $this->assertSame('nonaktif', User::where('master_user_id', 501)->value('status'));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/auth/logout'));
    }

    public function test_inactive_user_cannot_log_in_via_api(): void
    {
        $this->gudangUser['status'] = 'Nonaktif';

        $this->postJson('/api/v1/auth/login', ['email' => $this->gudangUser['email'], 'password' => $this->gudangPassword])
            ->assertForbidden()
            ->assertJsonPath('message', AccountInactiveException::MESSAGE)
            ->assertJsonMissingPath('data.token');
    }

    public function test_existing_token_stops_working_as_soon_as_user_is_deactivated(): void
    {
        $token = $this->gudangLogin();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();

        // Status lokal diperbarui (mis. sinkron dari Gudang) — cache token tidak ditunggu.
        User::where('master_user_id', 501)->update(['status' => 'nonaktif']);

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_open_web_session_is_logged_out_when_user_becomes_inactive(): void
    {
        $user = User::factory()->create(['status' => 'aktif']);
        $this->actingAs($user)->get(route('inbox.index'))->assertOk();

        $user->update(['status' => 'nonaktif']);

        $this->get(route('inbox.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', AccountInactiveException::MESSAGE);
        $this->assertGuest();
    }

    public function test_inactive_users_receive_no_notifications(): void
    {
        $active = User::factory()->create(['status' => 'aktif']);
        $inactive = User::factory()->create(['status' => 'nonaktif']);
        $upper = User::factory()->create(['status' => 'AKTIF']);

        $sent = app(NotificationCenter::class)->send([$active->id, $inactive->id, $upper->id], ['type' => 'test', 'title' => 'Uji', 'module' => 'system']);

        $this->assertSame(2, $sent);
        $this->assertSame(0, UserNotification::where('user_id', $inactive->id)->count());
        $this->assertSame(1, UserNotification::where('user_id', $active->id)->count());
        $this->assertSame(0, app(NotificationCenter::class)->send([$inactive->id], ['type' => 'test', 'title' => 'Uji lagi']));
    }
}
