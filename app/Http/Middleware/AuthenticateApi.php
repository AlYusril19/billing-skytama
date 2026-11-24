<?php

namespace App\Http\Middleware;

use App\Services\Auth\ApiAuthService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentikasi Billing API. Dua cara, dicek berurutan:
 *
 * 1. Header "X-API-Key"  → integrasi server-to-server (tanpa user).
 * 2. Header "Authorization: Bearer <token Gudang>" → frontend / user login.
 *
 * Gagal keduanya → 401.
 */
class AuthenticateApi
{
    public function __construct(
        private ApiAuthService $authService
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasHeader('X-API-Key')) {
            return $this->validApiKey((string) $request->header('X-API-Key'))
                ? $next($request)
                : $this->unauthorized('API key tidak valid.');
        }

        $user = $this->authService->userFromToken(
            (string) $request->bearerToken()
        );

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
