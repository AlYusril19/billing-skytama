<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Autentikasi melalui aplikasi Gudang (master user).
 *
 * - Web  : attempt() → login session Laravel (perilaku lama, tidak berubah).
 * - API  : authenticate() → mengembalikan token Gudang untuk frontend,
 *          userFromToken() → validasi token Gudang pada setiap request.
 */
class ApiAuthService
{
    /** Lama hasil validasi token Gudang disimpan di cache (detik). */
    public const TOKEN_CACHE_TTL = 300;

    protected string $baseUrl;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('services.gudang.url'), '/');
    }

    /**
     * Login web (session). Perilaku sama seperti sebelumnya.
     */
    public function attempt(string $email, string $password): bool
    {
        $result = $this->authenticate($email, $password);

        if ($result === null) {
            return false;
        }

        Auth::login($result['user']);

        session([
            'api_token' => $result['token'],
        ]);

        return true;
    }

    /**
     * Login ke Gudang + sinkronisasi user lokal, tanpa session.
     *
     * @return array{user: User, token: string}|null
     */
    public function authenticate(string $email, string $password): ?array
    {
        $response = Http::acceptJson()
            ->post($this->baseUrl.'/api/auth/login', [
                'email' => $email,
                'password' => $password,
                'application' => 'billing',
            ]);

        if (! $response->successful()) {
            return null;
        }

        $data = $response->json('data');

        $user = $this->syncUser($data['user']);

        return [
            'user' => $user,
            'token' => $data['token'],
        ];
    }

    /**
     * Validasi token Gudang (Bearer) dan kembalikan user lokal.
     * Hasil validasi di-cache singkat agar tidak memanggil Gudang di setiap request.
     */
    public function userFromToken(string $token): ?User
    {
        if ($token === '' || Cache::has($this->revokedCacheKey($token))) {
            return null;
        }

        $masterUserId = Cache::remember(
            $this->tokenCacheKey($token),
            self::TOKEN_CACHE_TTL,
            function () use ($token) {
                $response = Http::acceptJson()
                    ->withToken($token)
                    ->get($this->baseUrl.'/api/auth/me');

                if (! $response->successful()) {
                    return false;
                }

                $userApi = $response->json('data');

                if (
                    empty($userApi['id'])
                    || strtolower((string) ($userApi['status'] ?? '')) !== 'aktif'
                ) {
                    return false;
                }

                return (int) $userApi['id'];
            }
        );

        if (! $masterUserId) {
            return null;
        }

        return User::where('master_user_id', $masterUserId)->first();
    }

    /**
     * Cabut token Gudang (logout API).
     */
    public function revokeToken(string $token): void
    {
        Cache::forget($this->tokenCacheKey($token));

        // Ditolak permanen di sisi billing, walaupun pencabutan di Gudang gagal.
        Cache::forever($this->revokedCacheKey($token), true);

        Http::acceptJson()
            ->withToken($token)
            ->post($this->baseUrl.'/api/auth/logout');
    }

    /**
     * Ganti password user di Gudang.
     *
     * API Gudang (PUT /api/user/update) tidak memeriksa password lama, jadi
     * billing memverifikasinya dengan login ulang ke Gudang. Login tersebut
     * menghapus token billing lama milik user dan menerbitkan token baru,
     * sehingga pemanggil WAJIB memakai token yang dikembalikan.
     *
     * @return string token Gudang yang baru
     *
     * @throws ValidationException password lama salah / ditolak Gudang
     * @throws GudangRequestException Gudang gagal menyimpan password baru
     */
    public function changePassword(
        User $user,
        string $currentPassword,
        string $newPassword,
        ?string $oldToken = null
    ): string {
        $result = $this->authenticate($user->email, $currentPassword);

        if ($result === null || $result['user']->isNot($user)) {
            throw ValidationException::withMessages([
                'current_password' => 'Password saat ini salah.',
            ]);
        }

        // Token lama sudah dihapus Gudang saat login di atas; tolak juga di
        // sisi billing tanpa menunggu cache validasi kedaluwarsa.
        if ($oldToken && $oldToken !== $result['token']) {
            $this->forgetTokenLocally($oldToken);
        }

        $response = Http::acceptJson()
            ->withToken($result['token'])
            ->put($this->baseUrl.'/api/user/update', [
                'password' => $newPassword,
                'password_confirmation' => $newPassword,
            ]);

        if ($response->status() === 422) {
            throw ValidationException::withMessages([
                'password' => $response->json('errors.password.0')
                    ?? $response->json('message', 'Password baru ditolak Gudang.'),
            ]);
        }

        if (! $response->successful()) {
            throw new GudangRequestException(
                'Gudang gagal menyimpan password baru.',
                $result['token']
            );
        }

        return $result['token'];
    }

    /**
     * Tolak token di sisi billing (token sudah tidak berlaku di Gudang).
     */
    protected function forgetTokenLocally(string $token): void
    {
        Cache::forget($this->tokenCacheKey($token));
        Cache::put($this->revokedCacheKey($token), true, self::TOKEN_CACHE_TTL);
    }

    public function me()
    {
        return Http::acceptJson()
            ->withToken(Session::get('api_token'))
            ->get($this->baseUrl.'/api/auth/me');
    }

    public function logout()
    {
        if (Session::has('api_token')) {

            Http::acceptJson()
                ->withToken(Session::get('api_token'))
                ->post($this->baseUrl.'/api/auth/logout');

            Session::forget('api_token');
        }

        Auth::logout();
    }

    protected function syncUser(array $userApi): User
    {
        return User::updateOrCreate(
            [
                'master_user_id' => $userApi['id'],
            ],
            [
                'name'          => $userApi['name'],
                'email'         => $userApi['email'],
                'password'      => bcrypt(Str::random(32)),
                'role'          => $userApi['role'],
                'status'        => $userApi['status'],
                'photo'         => $userApi['photo'],
                'nohp'          => $userApi['nohp'],
                'id_telegram'   => $userApi['id_telegram'],
                'alamat'        => $userApi['alamat'] ?? null,
                'tanggal_lahir' => $userApi['tanggal_lahir'] ?? null,
                'last_sync_at'  => now(),
            ]
        );
    }

    protected function tokenCacheKey(string $token): string
    {
        return 'gudang_token:'.hash('sha256', $token);
    }

    protected function revokedCacheKey(string $token): string
    {
        return 'gudang_token_revoked:'.hash('sha256', $token);
    }
}
