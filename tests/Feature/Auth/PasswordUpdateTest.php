<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\FakesGudang;
use Tests\TestCase;

/**
 * Ganti password diteruskan ke Gudang (web & API).
 */
class PasswordUpdateTest extends TestCase
{
    use FakesGudang, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeGudang();
    }

    private function webLogin(): void
    {
        $this->post('/login', [
            'email' => 'admin@skytama.test',
            'password' => 'password-lama',
        ]);
    }

    // ---------------------------------------------------------------- web

    public function test_web_password_is_changed_in_gudang(): void
    {
        $this->webLogin();
        $oldToken = $this->gudangToken;

        $this->from('/profile')->put('/password', [
            'current_password' => 'password-lama',
            'password' => 'password-baru',
            'password_confirmation' => 'password-baru',
        ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'password-updated')
            ->assertSessionHas('api_token', $this->gudangToken)
            ->assertRedirect('/profile');

        $this->assertSame('password-baru', $this->gudangPassword);
        $this->assertNotSame($oldToken, $this->gudangToken);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/user/update')
            && $r->method() === 'PUT'
            && $r['password_confirmation'] === 'password-baru');
    }

    public function test_web_wrong_current_password_is_rejected(): void
    {
        $this->webLogin();

        $this->from('/profile')->put('/password', [
            'current_password' => 'salah',
            'password' => 'password-baru',
            'password_confirmation' => 'password-baru',
        ])
            ->assertSessionHasErrorsIn('updatePassword', 'current_password')
            ->assertRedirect('/profile');

        $this->assertSame('password-lama', $this->gudangPassword);
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/api/user/update'));
    }

    public function test_web_new_password_must_follow_gudang_rules(): void
    {
        $this->webLogin();

        $this->from('/profile')->put('/password', [
            'current_password' => 'password-lama',
            'password' => 'pendek',
            'password_confirmation' => 'beda',
        ])->assertSessionHasErrorsIn('updatePassword', 'password');

        $this->assertSame('password-lama', $this->gudangPassword);
    }

    public function test_web_gudang_failure_keeps_user_logged_in(): void
    {
        $this->webLogin();
        $this->gudangUpdateStatus = 500;

        $this->from('/profile')->put('/password', [
            'current_password' => 'password-lama',
            'password' => 'password-baru',
            'password_confirmation' => 'password-baru',
        ])
            ->assertSessionHasErrorsIn('updatePassword', 'password')
            ->assertSessionHas('api_token', $this->gudangToken);

        $this->assertAuthenticated();
        $this->assertSame('password-lama', $this->gudangPassword);
    }

    // ---------------------------------------------------------------- API

    public function test_api_password_change_returns_new_token_and_revokes_old(): void
    {
        $oldToken = $this->gudangLogin();

        $response = $this->withToken($oldToken)->putJson('/api/v1/auth/password', [
            'current_password' => 'password-lama',
            'password' => 'password-baru',
            'password_confirmation' => 'password-baru',
        ])
            ->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer');

        $newToken = $response->json('data.token');

        $this->assertNotSame($oldToken, $newToken);
        $this->assertSame('password-baru', $this->gudangPassword);

        $this->withToken($oldToken)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->withToken($newToken)->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_api_wrong_current_password_returns_422_and_keeps_token(): void
    {
        $token = $this->gudangLogin();

        $this->withToken($token)->putJson('/api/v1/auth/password', [
            'current_password' => 'salah',
            'password' => 'password-baru',
            'password_confirmation' => 'password-baru',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('current_password');

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_api_gudang_failure_returns_502_with_rotated_token(): void
    {
        $token = $this->gudangLogin();
        $this->gudangUpdateStatus = 500;

        $this->withToken($token)->putJson('/api/v1/auth/password', [
            'current_password' => 'password-lama',
            'password' => 'password-baru',
            'password_confirmation' => 'password-baru',
        ])
            ->assertStatus(502)
            ->assertJsonPath('data.token', $this->gudangToken);

        $this->assertSame('password-lama', $this->gudangPassword);
    }

    public function test_api_password_change_with_api_key_returns_403(): void
    {
        config(['services.billing_api.key' => 'server-key']);

        $this->withHeaders(['X-API-Key' => 'server-key'])
            ->putJson('/api/v1/auth/password', [
                'current_password' => 'password-lama',
                'password' => 'password-baru',
                'password_confirmation' => 'password-baru',
            ])
            ->assertForbidden();
    }
}
