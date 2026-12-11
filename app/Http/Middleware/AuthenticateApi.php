<?php

namespace App\Http\Middleware;

use App\Services\Auth\ApiAuthService;
use App\Services\Auth\GudangUnavailableException;
use App\Services\Integration\ApiClientService;
use App\Support\Permissions;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentikasi Billing API. Dua cara, dicek berurutan:
 *
 * 1. Header "X-API-Key"  → integrasi server-to-server (tanpa user):
 *    a. key klien API per project (menu Sistem → Klien API, tabel api_clients), atau
 *    b. key lama BILLING_API_KEY di .env (fallback, izin BILLING_API_PERMISSIONS).
 * 2. Header "Authorization: Bearer <token Gudang>" → frontend / user login.
 *
 * Gagal keduanya → 401.
 */
class AuthenticateApi
{
    public function __construct(
        private ApiAuthService $authService,
        private ApiClientService $clients,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasHeader('X-API-Key')) {
            $providedKey = (string) $request->header('X-API-Key');
            $client = $this->clients->findByKey($providedKey);

            if ($client) {
                if (! $client->is_active) {
                    return $this->unauthorized('API key project ini dinonaktifkan.');
                }

                if (! $client->allowsIp($request->ip())) {
                    return response()->json([
                        'message' => 'IP '.$request->ip().' tidak diizinkan untuk API key project ini.',
                    ], Response::HTTP_FORBIDDEN);
                }

                $this->clients->touch($client, $request->ip());

                // Prinsipal "sistem" tanpa user; hak akses = permission project (lihat RequirePermission),
                // audit mencatat nama project (AuditLogger).
                $request->attributes->set('api_key_principal', true);
                $request->attributes->set('api_client', $client);
                $request->attributes->set('api_permissions', $this->clients->permissionsFor($client));

                return $next($request);
            }

            if (! $this->validApiKey($providedKey)) {
                return $this->unauthorized('API key tidak valid.');
            }

            // Key lama dari .env: hak akses services.billing_api.permissions.
            $request->attributes->set('api_key_principal', true);
            $request->attributes->set('api_permissions', Permissions::apiKeyPermissions());

            return $next($request);
        }

        try {
            $user = $this->authService->userFromToken(
                (string) $request->bearerToken()
            );
        } catch (GudangUnavailableException) {
            return response()->json([
                'message' => 'Server Gudang tidak dapat dihubungi untuk memvalidasi token. Coba lagi beberapa saat lagi.',
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        if (! $user) {
            return $this->unauthorized('Token tidak valid atau sudah kedaluwarsa.');
        }

        Auth::setUser($user);

        return $next($request);
    }

    private function validApiKey(string $providedKey): bool
    {
        $configuredKey = (string) config('services.billing_api.key');

        return $configuredKey !== ''
            && $providedKey !== ''
            && hash_equals($configuredKey, $providedKey);
    }

    private function unauthorized(string $message): Response
    {
        return response()->json([
            'message' => $message,
        ], Response::HTTP_UNAUTHORIZED);
    }
}
