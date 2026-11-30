<?php

namespace App\Http\Middleware;

use App\Models\CustomerAccountToken;
use App\Services\Portal\PortalTokenService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * API portal pelanggan: `Authorization: Bearer <token>` dari POST /api/v1/portal/auth/login.
 * Token disimpan sebagai hash; akun yang dinonaktifkan / reset password langsung kehilangan token.
 * Token ini TIDAK berlaku untuk API admin (api.auth) dan sebaliknya.
 */
class AuthenticatePortalApi
{
    public function __construct(private PortalTokenService $tokens) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $this->tokens->find($request->bearerToken(), CustomerAccountToken::TYPE_API);
        $account = $token?->account;

        if (! $token || ! $account || ! $account->canLogin()) {
            return response()->json(['message' => 'Tidak terautentikasi.'], 401);
        }

        if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinutes(5))) {
            $token->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        Auth::guard('customer')->setUser($account);
        $request->attributes->set('portal_token_id', $token->id);

        return $next($request);
    }
}
