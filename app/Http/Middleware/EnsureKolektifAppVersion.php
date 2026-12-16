<?php

namespace App\Http\Middleware;

use App\Services\Mobile\KolektifAppService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tolak APK Skytama Kolektif di bawah versi minimum (Konfigurasi → Aplikasi Kolektif) dengan
 * 426 Upgrade Required. Request non-APK (web, PWA, klien API lain) tidak terpengaruh.
 */
class EnsureKolektifAppVersion
{
    public function __construct(private KolektifAppService $app) {}

    public function handle(Request $request, Closure $next): Response
    {
        $reject = $this->app->rejection($request);
        if ($reject) {
            return response()->json($reject, 426);
        }

        return $next($request);
    }
}
