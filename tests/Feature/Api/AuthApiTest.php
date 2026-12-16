<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    private const GUDANG = 'http://gudang.test';

    private const TOKEN = '12|gudang-token-abc';

    private array $gudangUser = [
        'id' => 501,
        'name' => 'Admin Billing',
        'email' => 'admin@skytama.test',
        'role' => 'admin',
        'status' => 'aktif',
        'photo' => null,
        'nohp' => '08123',
        'id_telegram' => null,
        'alamat' => null,
        'tanggal_lahir' => null,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.gudang.url' => self::GUDANG]);
    }

    private function fakeGudang(string $meStatus = 'aktif'): void
    {
        Http::fake([
            self::GUDANG.'/api/auth/login' => function (Request $request) {
                return $request['password'] === 'benar'
                    ? Http::response(['success' => true, 'data' => [
                        'token' => self::TOKEN,
                        'user' => $this->gudangUser,
                    ]])
                    : Http::response(['success' => false], 401);
            },
            self::GUDANG.'/api/auth/me' => function (Request $request) use ($meStatus) {
                return $request->hasHeader('Authorization', 'Bearer '.self::TOKEN)
                    ? Http::response(['success' => true, 'data' => array_merge(
                        $this->gudangUser,
                        ['status' => $meStatus]
                    )])
                    : Http::response(['message' => 'Unauthenticated.'], 401);
            },
            self::GUDANG.'/api/auth/logout' => Http::response(['success' => true]),
        ]);
    }

    public function test_login_returns_gudang_token_and_syncs_local_user(): void
    {
        $this->fakeGudang();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@skytama.test',
            'password' => 'benar',
        ])
            ->assertOk()
            ->assertJsonPath('data.token', self::TOKEN)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.master_user_id', 501)
            ->assertJsonMissingPath('data.user.password');

        $this->assertDatabaseHas('users', ['master_user_id' => 501]);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/auth/login')
            && $r['application'] === 'billing');
    }

    /** APK memakai token Gudang terpisah ("mobile") agar login di web tidak mematikan sesi HP. */
    public function test_apk_login_uses_separate_mobile_token_name(): void
    {
        $this->fakeGudang();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@skytama.test', 'password' => 'benar', 'application' => 'mobile',
        ])->assertOk();

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/auth/login') && $r['application'] === 'mobile');
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.login']);

        // Nama aplikasi lain tidak diterima (tidak bisa dipakai mencabut token aplikasi lain).
        $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@skytama.test', 'password' => 'benar', 'application' => 'teknisi',
        ])->assertStatus(422)->assertJsonValidationErrors('application');
    }

    public function test_login_with_wrong_password_returns_401(): void
    {
        $this->fakeGudang();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@skytama.test',
            'password' => 'salah',
        ])->assertUnauthorized();
    }

    public function test_login_validation_errors_are_json_even_without_accept_header(): void
    {
        $this->post('/api/v1/auth/login', [], ['Accept' => 'text/html'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_bearer_token_gives_access_and_sets_audit_user(): void
    {
        $this->fakeGudang();
        $this->postJson('/api/v1/auth/login', ['email' => 'admin@skytama.test', 'password' => 'benar']);
        User::where('master_user_id', 501)->firstOrFail()->assignRole('operator');

        $this->withToken(self::TOKEN)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'admin@skytama.test');

        $this->withToken(self::TOKEN)->postJson('/api/v1/customers', [
            'name' => 'Dibuat Frontend',
            'phone' => '0811',
            'address' => 'Jl. A',
            'status' => 'prospect',
            'nik' => '3507000000000004',
            'google_maps_url' => 'https://maps.google.com/?q=-7.55,112.47',
        ])->assertCreated();

        $user = User::where('master_user_id', 501)->first();
        $this->assertSame($user->id, Customer::where('name', 'Dibuat Frontend')->value('created_by'));
    }

    public function test_invalid_or_inactive_token_is_rejected(): void
    {
        $this->fakeGudang();

        $this->withToken('token-palsu')->getJson('/api/v1/customers')
            ->assertUnauthorized();

        $this->getJson('/api/v1/customers')->assertUnauthorized();
    }

    public function test_user_inactive_in_gudang_is_rejected(): void
    {
        $this->fakeGudang(meStatus: 'nonaktif');
        User::factory()->withBillingRole('operator')->create(['master_user_id' => 501]);

        $this->withToken(self::TOKEN)->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_token_validation_is_cached(): void
    {
        $this->fakeGudang();
        User::factory()->withBillingRole('operator')->create(['master_user_id' => 501]);

        $this->withToken(self::TOKEN)->getJson('/api/v1/customers')->assertOk();
        $this->withToken(self::TOKEN)->getJson('/api/v1/customers')->assertOk();

        Http::assertSentCount(1);
    }

    public function test_logout_revokes_token_even_if_gudang_logout_fails(): void
    {
        $this->fakeGudang();
        Http::fake([self::GUDANG.'/api/auth/logout' => Http::response([], 500)]);
        User::factory()->withBillingRole('operator')->create(['master_user_id' => 501]);

        $this->withToken(self::TOKEN)->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->withToken(self::TOKEN)->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_me_with_api_key_returns_403(): void
    {
        config(['services.billing_api.key' => 'server-key']);

        $this->withHeaders(['X-API-Key' => 'server-key'])
            ->getJson('/api/v1/auth/me')
            ->assertForbidden();
    }

    public function test_gudang_unavailable_returns_503_not_500(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $this->postJson('/api/v1/auth/login', ['email' => 'admin@skytama.test', 'password' => 'benar'])
            ->assertStatus(503);

        $this->withToken(self::TOKEN)->getJson('/api/v1/customers')
            ->assertStatus(503);
    }

    public function test_me_returns_billing_roles_and_permissions(): void
    {
        $this->fakeGudang();
        User::factory()->withBillingRole('operator')->create(['master_user_id' => 501]);

        $this->withToken(self::TOKEN)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.billing_roles', ['operator'])
            ->assertJsonPath('data.is_superadmin', false)
            ->assertJsonFragment(['payments.create']);
    }

    public function test_role_change_in_gudang_is_picked_up_on_token_revalidation(): void
    {
        $this->fakeGudang();
        $this->gudangUser['role'] = 'superadmin';
        $this->gudangUser['photo'] = 'photos/baru.jpg';
        $user = User::factory()->withoutAccess()->create(['master_user_id' => 501, 'photo' => null]);

        $this->withToken(self::TOKEN)->getJson('/api/v1/roles')->assertOk();
        $this->assertSame('superadmin', $user->fresh()->role);
        $this->assertSame('photos/baru.jpg', $user->fresh()->photo);

        $this->withToken(self::TOKEN)->getJson('/api/v1/auth/me')
            ->assertJsonPath('data.photo_url', fn ($url) => str_ends_with($url, '/storage/photos/baru.jpg'));
    }
}
