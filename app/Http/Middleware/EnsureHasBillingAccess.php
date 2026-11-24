<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * User yang berhasil login lewat Gudang tetapi belum diberi role Billing
 * melihat halaman "Belum ada akses" (bukan error), sampai admin memberi role.
 */
class EnsureHasBillingAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->hasBillingAccess()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Akun Anda belum diberi akses Billing. Hubungi administrator.',
                ], Response::HTTP_FORBIDDEN);
            }

            return response()->view('errors.no-access', ['user' => $user], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
