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
    /**
     * @param  string|null  $mode  "mitra" = rute bersama yang juga boleh dibuka akun mitra
     *                             (diskusi, notifikasi, badge live); kepemilikan dicek di controller/service.
     */
    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $user = $request->user();

        if ($mode === 'mitra' && $user && $user->isMitraAccount()) {
            return $next($request);
        }

        // Akun mitra (role Gudang "mitra") hanya membuka halaman mitranya sendiri.
        if ($user && $user->isMitraAccount()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Akun mitra hanya dapat membuka data mitranya sendiri (GET /api/v1/mitra/me).',
                ], Response::HTTP_FORBIDDEN);
            }

            return redirect()->route('mitra-portal.index');
        }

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
