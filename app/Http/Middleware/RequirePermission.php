<?php

namespace App\Http\Middleware;

use App\Support\Permissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pembatasan route per permission (web & API).
 *
 * Pemakaian: ->middleware('perm:customers.view') atau
 * 'perm:reports.view,billings.view' (cukup salah satu).
 *
 * - User    → Gate ($user->can), superadmin selalu lolos (Gate::before).
 * - API key → permission klien API project (api_clients), atau untuk key .env
 *             services.billing_api.permissions (default hanya baca).
 */
class RequirePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        if ($this->allowed($request, $permissions)) {
            return $next($request);
        }

        $message = 'Anda tidak memiliki hak akses untuk tindakan ini.';

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => $message], Response::HTTP_FORBIDDEN);
        }

        abort(Response::HTTP_FORBIDDEN, $message);
    }

    /** @param  list<string>  $permissions */
    private function allowed(Request $request, array $permissions): bool
    {
        if ($request->attributes->get('api_key_principal')) {
            $granted = $request->attributes->get('api_permissions') ?? Permissions::apiKeyPermissions();

            return array_intersect($permissions, $granted) !== [];
        }

        $user = $request->user();

        return $user !== null && $user->canAny($permissions);
    }
}
