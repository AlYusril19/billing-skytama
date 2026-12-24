<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** API finance di production hanya lewat HTTPS (bisa dimatikan: FINANCE_API_REQUIRE_HTTPS=false). */
class EnsureFinanceHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->environment('production') && config('services.finance_api.require_https') && ! $request->isSecure()) {
            return response()->json(['message' => 'API finance hanya bisa diakses lewat HTTPS.'], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
