<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Autentikasi melalui aplikasi Gudang (master user).
 *
 * - Web  : attempt() → login session Laravel (perilaku lama, tidak berubah).
 * - API  : authenticate() → mengembalikan token Gudang untuk frontend,
 *          userFromToken() → validasi token Gudang pada setiap request.
 *
 * Gudang tidak dapat dihubungi (timeout / koneksi / 5xx) →
 * GudangUnavailableException, bukan "password salah" atau error 500.
 */
class ApiAuthService
{
    /** Nama aplikasi token di Gudang: web/API Billing & APK (mobile). */
    public const APPLICATIONS = ['billing', 'mobile'];

    /** Lama hasil validasi token Gudang disimpan di cache (detik). */
    public const TOKEN_CACHE_TTL = 300;

    protected string $baseUrl;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('services.gudang.url'), '/');
    }

    /**
     * Login web (session). Perilaku sama seperti sebelumnya.
     *
     * @throws GudangUnavailableException
     * @throws AccountInactiveException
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
            'gudang_checked_at' => now()->timestamp,
        ]);

        return true;
    }

    /**
     * Login ke Gudang + sinkronisasi user lokal, tanpa session.
     *
     * @return array{user: User, token: string}|null null = kredensial ditolak
     *
     * @throws GudangUnavailableException
     * @throws AccountInactiveException kredensial benar tetapi akun nonaktif
     */
    public function authenticate(string $email, string $password, string $application = 'billing'): ?array
    {
        // Gudang menyimpan satu token per (user, nama aplikasi) dan mencabut token lama saat login
        // ulang dengan nama yang sama. APK memakai "mobile" agar login di web Billing ("billing")
        // tidak mematikan sesi di HP, dan sebaliknya.
        $application = in_array($application, self::APPLICATIONS, true) ? $application : 'billing';
        $response = $this->send(fn (PendingRequest $http) => $http->post($this->baseUrl.'/api/auth/login', [
            'email' => $email,
            'password' => $password,
            'application' => $application,
        ]));

        if (! $response->successful()) {
            return null;
        }

        $data = $response->json('data');

        $user = $this->syncUser($data['user']);

        // Akun nonaktif tidak boleh login: token yang baru diterbitkan Gudang langsung dicabut.
        if (! $user->isActive()) {
            $this->revokeToken((string) ($data['token'] ?? ''));

            throw new AccountInactiveException;
        }

        return [
            'user' => $user,
            'token' => $data['token'],
        ];
    }

    /**
     * Validasi token Gudang (Bearer) dan kembalikan user lokal.
     * Hasil validasi di-cache singkat agar tidak memanggil Gudang di setiap request.
     * Saat cache diperbarui, role & status lokal ikut disegarkan dari Gudang.
     *
     * @throws GudangUnavailableException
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
                $response = $this->send(fn (PendingRequest $http) => $http
                    ->withToken($token)
                    ->get($this->baseUrl.'/api/auth/me'));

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

                $this->refreshAccess($userApi);

                return (int) $userApi['id'];
            }
        );

        if (! $masterUserId) {
            return null;
        }

        $user = User::where('master_user_id', $masterUserId)->first();

        // Status lokal ikut dicek: akun yang dinonaktifkan tidak menunggu cache token habis.
        return $user?->isActive() ? $user : null;
    }

    /**
     * Cabut token Gudang (logout API).
     */
    public function revokeToken(string $token): void
    {
        Cache::forget($this->tokenCacheKey($token));

        // Ditolak di sisi billing walaupun pencabutan di Gudang gagal. Dibatasi
        // waktu agar daftar token dicabut tidak tumbuh tanpa batas.
        Cache::put($this->revokedCacheKey($token), true, $this->revokedTtl());

        rescue(fn () => $this->http()->withToken($token)->post($this->baseUrl.'/api/auth/logout'), report: false);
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
     * @throws GudangRequestException Gudang gagal menyimpan password baru / tidak dapat dihubungi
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

        try {
            $response = $this->http()
                ->withToken($result['token'])
                ->put($this->baseUrl.'/api/user/update', [
                    'password' => $newPassword,
                    'password_confirmation' => $newPassword,
                ]);
        } catch (ConnectionException) {
            throw new GudangRequestException('Gudang tidak dapat dihubungi.', $result['token']);
        }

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
     * Simpan biodata / ID Telegram user ke Gudang (PUT /api/user/update, endpoint yang sama dengan ganti
     * password), lalu salinan lokal ikut diperbarui. Email tidak bisa diubah lewat API ini (hanya di Gudang).
     *
     * @param  array<string, mixed>  $data  name, nohp, id_telegram, alamat, tanggal_lahir (sebagian)
     *
     * @throws ValidationException ditolak Gudang (422)
     * @throws GudangRequestException Gudang gagal / tidak dapat dihubungi / token ditolak
     */
    public function updateProfile(User $user, ?string $token, array $data): void
    {
        $data = array_intersect_key($data, array_flip(['name', 'nohp', 'id_telegram', 'alamat', 'tanggal_lahir']));

        $this->gudangUpdate($token, fn (PendingRequest $http) => $http->put($this->baseUrl.'/api/user/update', $data));

        $user->forceFill($data + ['last_sync_at' => now()])->save();
    }

    /**
     * Ganti foto profil di Gudang (POST multipart + _method=PUT ke /api/user/profile-update), lalu path foto
     * lokal ikut diperbarui. $jpeg sudah dikecilkan (ProfilePhoto::prepare) supaya di bawah batas 2 MB Gudang.
     *
     * @throws ValidationException ditolak Gudang (422)
     * @throws GudangRequestException Gudang gagal / tidak dapat dihubungi / token ditolak
     */
    public function updatePhoto(User $user, ?string $token, string $jpeg): void
    {
        $response = $this->gudangUpdate($token, fn (PendingRequest $http) => $http
            ->attach('photo', $jpeg, 'profil.jpg', ['Content-Type' => 'image/jpeg'])
            ->post($this->baseUrl.'/api/user/profile-update', ['_method' => 'PUT']));

        // balasan Gudang: photo_url "/storage/photos/x.jpg" → simpan "photos/x.jpg" seperti hasil sinkron login
        $url = (string) $response->json('photo_url');
        $path = $url !== '' ? ltrim(preg_replace('#^.*?/storage/#', '', (string) parse_url($url, PHP_URL_PATH)), '/') : null;
        $user->forceFill(['photo' => $path ?: $user->photo, 'last_sync_at' => now()])->save();
    }

    /** Kirim perubahan profil ke Gudang dengan token sesi; 422 → ValidationException, gagal lain → GudangRequestException. */
    private function gudangUpdate(?string $token, callable $request): Response
    {
        if (! $token) {
            throw new GudangRequestException('Sesi Gudang tidak ditemukan. Silakan login ulang.');
        }

        try {
            $response = $this->send(fn (PendingRequest $http) => $request($http->withToken($token)->timeout(30)));
        } catch (GudangUnavailableException) {
            throw new GudangRequestException('Gudang tidak dapat dihubungi. Perubahan belum disimpan, coba lagi nanti.');
        }

        if ($response->status() === 422) {
            $errors = (array) $response->json('errors', []);
            throw ValidationException::withMessages($errors !== []
                ? array_map(fn ($m) => (array) $m, $errors)
                : ['profile' => [$response->json('message', 'Data ditolak Gudang.')]]);
        }

        if (! $response->successful()) {
            throw new GudangRequestException('Gudang menolak perubahan (kode '.$response->status().'). Coba login ulang.');
        }

        return $response;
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
        return $this->http()
            ->withToken(Session::get('api_token'))
            ->get($this->baseUrl.'/api/auth/me');
    }

    public function logout()
    {
        if (Session::has('api_token')) {
            $token = (string) Session::get('api_token');

            rescue(fn () => $this->http()->withToken($token)->post($this->baseUrl.'/api/auth/logout'), report: false);

            Cache::forget($this->tokenCacheKey($token));
            Session::forget('api_token');
        }

        Auth::logout();
    }

    protected function syncUser(array $userApi): User
    {
        $user = User::firstOrNew(['master_user_id' => $userApi['id']]);

        $user->fill([
            'name' => $userApi['name'],
            'email' => $userApi['email'],
            'role' => $userApi['role'] ?? $user->role ?? 'staff',
            'status' => $userApi['status'] ?? $user->status ?? 'aktif',
            'photo' => $userApi['photo'] ?? null,
            'nohp' => $userApi['nohp'] ?? null,
            'id_telegram' => $userApi['id_telegram'] ?? null,
            'alamat' => $userApi['alamat'] ?? null,
            'tanggal_lahir' => $userApi['tanggal_lahir'] ?? null,
            'last_sync_at' => now(),
        ]);

        // Password lokal tidak dipakai (login selalu lewat Gudang).
        if (! $user->exists) {
            $user->password = Str::random(40);
        }

        $user->save();

        return $user;
    }

    /**
     * Salin semua akun Gudang ber-role mitra (GET /api/get-user-mitra, Gudang v1.9.2) ke users lokal,
     * memakai token admin yang sedang login. User lokal biasanya baru dibuat saat login, jadi tanpa ini
     * akun mitra yang belum pernah login tidak bisa ditautkan di Mitra Reseller.
     * Paling sering sekali per $ttl detik. Gudang lama (404) / mati / token ditolak = diam, data lokal tetap.
     *
     * @return int jumlah akun mitra yang disalin
     */
    public function syncMitraAccounts(?string $token, int $ttl = 300): int
    {
        if (! $token || Cache::has('gudang_mitra_sync')) {
            return 0;
        }
        // ditandai sebelum memanggil Gudang: gagal pun tidak diulang di setiap halaman
        Cache::put('gudang_mitra_sync', now()->timestamp, $ttl);

        try {
            $response = $this->send(fn (PendingRequest $http) => $http->withToken($token)->get($this->baseUrl.'/api/get-user-mitra'));
        } catch (\Throwable $e) {
            Log::info('Sinkron akun mitra dari Gudang dilewati: '.$e->getMessage());

            return 0;
        }

        $accounts = $response->successful() ? $response->json() : null;
        if (! is_array($accounts)) {
            return 0;
        }

        $count = 0;
        foreach ($accounts as $account) {
            // jaga-jaga: hanya akun ber-role mitra di Gudang yang disalin lewat jalur ini
            if (! is_array($account) || empty($account['id']) || empty($account['email'])
                || strtolower(trim((string) ($account['role'] ?? ''))) !== \App\Support\Permissions::GUDANG_MITRA) {
                continue;
            }
            try {
                $this->syncUser($account);
                $count++;
            } catch (\Throwable $e) {
                Log::warning('Sinkron akun mitra Gudang #'.$account['id'].' gagal: '.$e->getMessage());
            }
        }

        return $count;
    }

    /** Segarkan role, status & foto dari Gudang (tanpa membuat user baru). */
    protected function refreshAccess(array $userApi): void
    {
        $changes = array_filter([
            'role' => $userApi['role'] ?? null,
            'status' => $userApi['status'] ?? null,
        ], fn ($value) => $value !== null);

        // Foto profil ikut diperbarui (null = foto dihapus di Gudang).
        if (array_key_exists('photo', $userApi)) {
            $changes['photo'] = $userApi['photo'];
        }

        if ($changes === []) {
            return;
        }

        User::where('master_user_id', $userApi['id'])
            ->update($changes + ['last_sync_at' => now()]);
    }

    protected function http(): PendingRequest
    {
        return Http::acceptJson()
            ->connectTimeout((int) config('services.gudang.connect_timeout', 5))
            ->timeout((int) config('services.gudang.timeout', 10));
    }

    /**
     * Kirim request ke Gudang; koneksi gagal / 5xx → GudangUnavailableException.
     *
     * @param  callable(PendingRequest): Response  $request
     */
    protected function send(callable $request): Response
    {
        try {
            $response = $request($this->http());
        } catch (ConnectionException) {
            throw new GudangUnavailableException;
        }

        if ($response->serverError()) {
            throw new GudangUnavailableException;
        }

        return $response;
    }

    protected function revokedTtl(): \DateTimeInterface
    {
        return now()->addDays((int) config('services.gudang.revoked_token_ttl_days', 30));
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
