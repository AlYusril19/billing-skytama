<?php

namespace Tests\Feature\Auth;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\FakesGudang;
use Tests\TestCase;

/**
 * Login web memakai akun Gudang.
 */
class AuthenticationTest extends TestCase
{
    use FakesGudang, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeGudang();
    }

    public function test_login_screen_can_be_rendered(): void
    {
        $this->get('/login')->assertOk();
    }

    public function test_users_can_authenticate_with_gudang_account(): void
    {
        $response = $this->post('/login', [
            'email' => 'admin@skytama.test',
            'password' => 'password-lama',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
        $response->assertSessionHas('api_token', $this->gudangToken);
        $this->assertDatabaseHas('users', ['master_user_id' => 501, 'email' => 'admin@skytama.test']);
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $this->post('/login', [
            'email' => 'admin@skytama.test',
            'password' => 'salah',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $response = $this->actingAs(User::factory()->create())->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_login_and_failed_login_are_recorded_in_audit_trail(): void
    {
        $this->post('/login', ['email' => 'admin@skytama.test', 'password' => 'salah']);
        $this->post('/login', ['email' => 'admin@skytama.test', 'password' => 'password-lama']);

        $failed = AuditLog::where('event', 'auth.failed')->sole();
        $this->assertSame('admin@skytama.test', $failed->meta['email']);
        $this->assertSame('guest', $failed->actor_type);

        $login = AuditLog::where('event', 'auth.login')->sole();
        $this->assertSame(User::where('master_user_id', 501)->value('id'), $login->user_id);
        $this->assertSame('web', $login->meta['channel']);
    }

    public function test_login_is_limited_per_email_after_five_failures(): void
    {
        foreach (range(1, 5) as $_) {
            $this->post('/login', ['email' => 'admin@skytama.test', 'password' => 'salah']);
        }

        $this->post('/login', ['email' => 'admin@skytama.test', 'password' => 'password-lama'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertStringContainsString('Terlalu banyak percobaan', session('errors')->first('email'));
    }

    public function test_gudang_down_shows_clear_message_instead_of_error(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $this->post('/login', ['email' => 'admin@skytama.test', 'password' => 'password-lama'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertStringContainsString('Gudang tidak dapat dihubungi', session('errors')->first('email'));
    }

    public function test_session_is_ended_when_account_is_disabled_in_gudang(): void
    {
        $this->post('/login', ['email' => 'admin@skytama.test', 'password' => 'password-lama']);
        $this->assertAuthenticated();

        // Masih dalam interval cek: tetap login walau Gudang belum dicek ulang.
        $this->get(route('profile.edit'))->assertOk();

        // Token dicabut di Gudang dan interval sudah lewat → logout paksa.
        $this->gudangToken = null;
        $this->travel(6)->minutes();

        $this->get(route('profile.edit'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertTrue(AuditLog::where('event', 'auth.forced_logout')->exists());
    }

    public function test_locally_inactive_user_is_logged_out(): void
    {
        $user = User::factory()->create(['status' => 'nonaktif']);

        $this->actingAs($user)->get(route('profile.edit'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_session_survives_when_gudang_is_temporarily_down(): void
    {
        $this->post('/login', ['email' => 'admin@skytama.test', 'password' => 'password-lama']);
        $this->travel(6)->minutes();
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $this->get(route('profile.edit'))->assertOk();
        $this->assertAuthenticated();
    }

    public function test_local_account_routes_from_breeze_are_disabled(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
        $this->get('/forgot-password')->assertNotFound();
        $this->post('/reset-password')->assertNotFound();

        $user = User::factory()->create();

        $this->actingAs($user)->get('/verify-email')->assertNotFound();
        $this->actingAs($user)->get('/confirm-password')->assertNotFound();
        $this->actingAs($user)->patch('/profile')->assertStatus(405);
        $this->actingAs($user)->delete('/profile')->assertStatus(405);

        $this->assertModelExists($user);
    }
}
