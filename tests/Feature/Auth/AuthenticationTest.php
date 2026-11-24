<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
