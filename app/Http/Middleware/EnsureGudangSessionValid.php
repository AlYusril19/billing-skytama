<?php

namespace App\Http\Middleware;

use App\Services\Audit\AuditLogger;
use App\Services\Auth\AccountInactiveException;
use App\Services\Auth\ApiAuthService;
use App\Services\Auth\GudangUnavailableException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Session web tetap sah hanya selama akun Gudang masih aktif.
 *
 * Setiap interval (default 5 menit) token Gudang di session divalidasi ulang.
 * User yang dinonaktifkan / tokennya dicabut di Gudang langsung di-logout.
 * Bila Gudang sedang tidak dapat dihubungi, session dibiarkan berjalan agar
 * operasional tidak berhenti; pengecekan diulang di request berikutnya.
 */
class EnsureGudangSessionValid
{
    public const MOBILE_ONLY_MESSAGE = 'Akun magang tidak bisa membuka web Billing. Gunakan aplikasi Skytama Kolektif di HP, di area kantor.';

    public function __construct(
        private ApiAuthService $authService,
        private AuditLogger $audit,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if (! $user || ! $request->hasSession()) {
            return $next($request);
        }

        if (! $user->isActive()) {
            return $this->forceLogout($request, AccountInactiveException::MESSAGE);
        }

        // Akun magang: web tidak bisa dibuka sama sekali; berlaku juga untuk sesi yang sudah berjalan.
        if ($user->isMobileOnly()) {
            return $this->forceLogout($request, self::MOBILE_ONLY_MESSAGE);
        }

        $token = (string) $request->session()->get('api_token', '');
        $checkedAt = (int) $request->session()->get('gudang_checked_at', 0);
        $interval = (int) config('services.gudang.session_check_interval', 300);

        if ($token === '' || now()->timestamp - $checkedAt < $interval) {
            return $next($request);
        }

        try {
            $fresh = $this->authService->userFromToken($token);
        } catch (GudangUnavailableException) {
            return $next($request);
        }

        if (! $fresh || $fresh->isNot($user)) {
            return $this->forceLogout($request, 'Sesi Anda sudah berakhir atau akun dinonaktifkan di Gudang. Silakan login kembali.');
        }

        $request->session()->put('gudang_checked_at', now()->timestamp);

        return $next($request);
    }

    private function forceLogout(Request $request, string $message): Response
    {
        $this->audit->record('auth.forced_logout', 'auth', Auth::user(), description: $message, meta: ['channel' => 'web']);

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], Response::HTTP_UNAUTHORIZED);
        }

        return redirect()->route('login')->with('status', $message);
    }
}
