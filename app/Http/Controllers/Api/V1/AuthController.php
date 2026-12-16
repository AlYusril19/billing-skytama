<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdatePasswordRequest;
use App\Http\Resources\UserResource;
use App\Services\Auth\ApiAuthService;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\GudangRequestException;
use App\Services\Auth\AccountInactiveException;
use App\Services\Auth\GudangUnavailableException;
use App\Services\Auth\LoginRateLimiter;
use Illuminate\Http\Request;

/**
 * Login API memakai akun Gudang (sama seperti login web).
 * Token yang dikembalikan adalah token Gudang (aplikasi "billing").
 */
class AuthController extends Controller
{
    public function __construct(
        private ApiAuthService $authService,
        private LoginRateLimiter $limiter,
        private AuditLogger $audit,
    ) {}

    /**
     * POST /api/v1/auth/login
     */
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            // APK Skytama mengirim "mobile": token HP terpisah dari token web (lihat ApiAuthService).
            'application' => ['nullable', 'in:'.implode(',', ApiAuthService::APPLICATIONS)],
        ]);

        $email = $credentials['email'];

        if ($this->limiter->tooManyAttempts($email, $request->ip())) {
            return response()->json([
                'message' => $this->limiter->message($email, $request->ip()),
            ], 429);
        }

        try {
            $result = $this->authService->authenticate($email, $credentials['password'], $credentials['application'] ?? 'billing');
        } catch (GudangUnavailableException) {
            return response()->json([
                'message' => 'Server Gudang tidak dapat dihubungi. Coba lagi beberapa saat lagi.',
            ], 503);
        } catch (AccountInactiveException $e) {
            $this->audit->record('auth.failed', 'auth', meta: ['email' => $email, 'channel' => 'api', 'reason' => 'inactive']);

            return response()->json(['message' => $e->getMessage()], 403);
        }

        if ($result === null) {
            $this->limiter->hit($email, $request->ip());
            $this->audit->record('auth.failed', 'auth', meta: ['email' => $email, 'channel' => 'api']);

            return response()->json([
                'message' => 'Email atau password salah, atau user tidak aktif.',
            ], 401);
        }

        $this->limiter->clear($email, $request->ip());
        $this->audit->record('auth.login', 'auth', $result['user'], meta: ['channel' => ($credentials['application'] ?? null) === 'mobile' ? 'apk' : 'api'], actor: $result['user']);

        return response()->json([
            'data' => [
                'token' => $result['token'],
                'token_type' => 'Bearer',
                'user' => new UserResource($result['user']),
            ],
        ]);
    }

    /**
     * GET /api/v1/auth/me
     */
    public function me(Request $request)
    {
        $user = $request->user();

        if (! $user) {
            return $this->userRequired();
        }

        return new UserResource($user);
    }

    /**
     * PUT /api/v1/auth/password
     *
     * Password disimpan di Gudang. Token lama tidak berlaku lagi setelah
     * berhasil; frontend wajib mengganti token dengan data.token.
     */
    public function changePassword(UpdatePasswordRequest $request)
    {
        $user = $request->user();

        if (! $user) {
            return $this->userRequired();
        }

        try {
            $token = $this->authService->changePassword(
                $user,
                $request->validated('current_password'),
                $request->validated('password'),
                (string) $request->bearerToken(),
            );
        } catch (GudangRequestException $e) {
            return response()->json([
                'message' => 'Gudang sedang tidak dapat dihubungi. Password belum diganti, coba lagi nanti.',
                'data' => $e->newToken ? [
                    'token' => $e->newToken,
                    'token_type' => 'Bearer',
                ] : null,
            ], 502);
        }

        $this->audit->record('auth.password_changed', 'auth', $user, meta: ['channel' => 'api']);

        return response()->json([
            'message' => 'Password berhasil diganti.',
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
            ],
        ]);
    }

    /**
     * POST /api/v1/auth/logout
     */
    public function logout(Request $request)
    {
        $token = (string) $request->bearerToken();

        if ($request->user()) {
            $this->audit->record('auth.logout', 'auth', $request->user(), meta: ['channel' => 'api']);
        }

        if ($token !== '') {
            $this->authService->revokeToken($token);
        }

        return response()->json([
            'message' => 'Logout berhasil.',
        ]);
    }

    private function userRequired()
    {
        return response()->json([
            'message' => 'Endpoint ini membutuhkan login user (Bearer token), bukan API key.',
        ], 403);
    }
}
