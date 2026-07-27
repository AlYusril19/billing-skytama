<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Session;

class ApiAuthService
{
    protected string $baseUrl;

    public function __construct()
    {
        $this->baseUrl = rtrim(config('services.gudang.url'), '/');
    }

    public function attempt(string $email, string $password): bool
    {
        $response = Http::acceptJson()
            ->post($this->baseUrl.'/api/auth/login', [
                'email' => $email,
                'password' => $password,
                'application' => 'billing',
            ]);

        if (!$response->successful()) {
            return false;
        }

        $data = $response->json('data');

        $userApi = $data['user'];

        $user = User::updateOrCreate(
            [
                'master_user_id' => $userApi['id'],
            ],
            [
                'name'          => $userApi['name'],
                'email'         => $userApi['email'],
                'password'      => bcrypt(\Illuminate\Support\Str::random(32)),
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

        Auth::login($user);

        session([
            'api_token' => $data['token'],
        ]);

        return true;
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
}