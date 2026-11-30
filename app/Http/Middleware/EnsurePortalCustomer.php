<?php

namespace App\Http\Middleware;

use App\Models\CustomerAccount;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sesi portal pelanggan (guard `customer`), terpisah dari sesi admin.
 *
 * Setiap request memastikan akun masih boleh login (aktif, customer tidak diarsipkan)
 * dan password belum diganti di perangkat lain / lewat reset. Bila tidak, sesi portal
 * diakhiri.
 */
class EnsurePortalCustomer
{
    public const SESSION_PASSWORD_KEY = 'portal_password_at';

    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('customer');
        /** @var CustomerAccount|null $account */
        $account = $guard->user();

        if (! $account) {
            return redirect()->guest(route('portal.login'));
        }

        $stamp = (string) $account->password_changed_at?->timestamp;

        if (! $account->canLogin() || $request->session()->get(self::SESSION_PASSWORD_KEY) !== $stamp) {
            self::endSession($request);

            return redirect()->route('portal.login')
                ->withErrors(['identifier' => 'Sesi Anda berakhir. Silakan login kembali.']);
        }

        return $next($request);
    }

    /** Akhiri sesi portal tanpa mengganggu sesi admin di browser yang sama. */
    public static function endSession(Request $request): void
    {
        Auth::guard('customer')->logout();
        $request->session()->forget(self::SESSION_PASSWORD_KEY);
        $request->session()->migrate(true);
        $request->session()->regenerateToken();
    }

    public static function startSession(Request $request, CustomerAccount $account): void
    {
        Auth::guard('customer')->login($account);
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_PASSWORD_KEY, (string) $account->password_changed_at?->timestamp);
    }
}
