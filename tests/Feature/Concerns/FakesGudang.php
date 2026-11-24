<?php

namespace Tests\Feature\Concerns;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Simulasi API Gudang (master user) yang berstatus:
 * - login menerbitkan token baru & membatalkan token billing sebelumnya,
 * - /api/auth/me hanya menerima token yang masih berlaku,
 * - /api/user/update mengganti password (tanpa cek password lama).
 */
trait FakesGudang
{
    protected string $gudangUrl = 'http://gudang.test';

    protected string $gudangPassword = 'password-lama';

    protected ?string $gudangToken = null;

    protected int $gudangTokenCounter = 0;

    protected int $gudangUpdateStatus = 200;

    protected array $gudangUser = [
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

    protected function fakeGudang(): void
    {
        config(['services.gudang.url' => $this->gudangUrl]);

        Http::fake([
            $this->gudangUrl.'/api/auth/login' => function (Request $request) {
                if ($request['email'] !== $this->gudangUser['email']
                    || $request['password'] !== $this->gudangPassword) {
                    return Http::response(['success' => false], 401);
                }

                $this->gudangToken = (++$this->gudangTokenCounter).'|token-'.$this->gudangTokenCounter;

                return Http::response(['success' => true, 'data' => [
                    'token' => $this->gudangToken,
                    'user' => $this->gudangUser,
                ]]);
            },
            $this->gudangUrl.'/api/auth/me' => fn (Request $request) => $this->gudangAuthorized($request)
                ? Http::response(['success' => true, 'data' => $this->gudangUser])
                : Http::response(['message' => 'Unauthenticated.'], 401),
            $this->gudangUrl.'/api/user/update' => function (Request $request) {
                if (! $this->gudangAuthorized($request)) {
                    return Http::response(['message' => 'Unauthenticated.'], 401);
                }

                if ($this->gudangUpdateStatus !== 200) {
                    return Http::response(['message' => 'Server Error'], $this->gudangUpdateStatus);
                }

                $this->gudangPassword = $request['password'];

                return Http::response(['message' => 'Profile updated successfully!']);
            },
            $this->gudangUrl.'/api/auth/logout' => Http::response(['success' => true]),
        ]);
    }

    /** Login ke Gudang (seperti dari frontend) dan kembalikan tokennya. */
    protected function gudangLogin(): string
    {
        $this->postJson('/api/v1/auth/login', [
            'email' => $this->gudangUser['email'],
            'password' => $this->gudangPassword,
        ])->assertOk();

        return $this->gudangToken;
    }

    private function gudangAuthorized(Request $request): bool
    {
        return $this->gudangToken !== null
            && $request->hasHeader('Authorization', 'Bearer '.$this->gudangToken);
    }
}
