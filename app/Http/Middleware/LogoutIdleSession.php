<?php

namespace App\Http\Middleware;

use App\Services\Audit\AuditLogger;
use App\Services\Auth\ApiAuthService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logout otomatis bila user web tidak beraktivitas selama `session.idle_timeout` menit.
 *
 * Lapis server dari fitur auto-logout (lapis browser: public/assets/js/idle.js).
 * - Request biasa (buka halaman, simpan form, POST session/ping dari idle.js saat
 *   mouse/keyboard bergerak) memperbarui `last_activity_at` di session.
 * - Request pasif TIDAK dihitung sebagai aktivitas: polling halaman live
 *   (header X-Live-Refresh) dan badge menu (live/summary). Tanpa ini, dashboard
 *   yang dibiarkan terbuka akan membuat sesi hidup selamanya.
 * - Ada kelonggaran GRACE detik supaya browser (yang memberi peringatan dulu)
 *   selalu lebih dulu melakukan logout; server adalah jaring pengaman bila JS
 *   tidak berjalan, tab ditutup, atau laptop tidur lalu dibuka orang lain.
 */
class LogoutIdleSession
{
    public const SESSION_KEY = 'last_activity_at';

    /** Kelonggaran untuk jeda ping dari browser (dikirim paling sering tiap 30 detik). */
    public const GRACE = 60;

    private const PASSIVE_ROUTES = ['live.summary'];

    public function __construct(
        private ApiAuthService $authService,
        private AuditLogger $audit,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $minutes = (int) config('session.idle_timeout', 0);
        $user = Auth::guard('web')->user();

        if ($minutes <= 0 || ! $user || ! $request->hasSession()) {
            return $next($request);
        }

        $session = $request->session();
        $now = now()->timestamp;
        $last = (int) $session->get(self::SESSION_KEY, 0);

        if ($last > 0 && $now - $last > $minutes * 60 + self::GRACE) {
            return $this->logout($request, $minutes, $now - $last);
        }

        if ($last === 0 || ! $this->isPassive($request)) {
            $session->put(self::SESSION_KEY, $now);
        }

        return $next($request);
    }

    public static function message(int $minutes): string
    {
        return "Anda otomatis keluar karena tidak ada aktivitas selama {$minutes} menit. Silakan masuk lagi.";
    }

    private function isPassive(Request $request): bool
    {
        // X-Live-Filter: user sedang mengubah filter (aktif), bukan polling otomatis.
        if ($request->headers->has('X-Live-Filter')) {
            return false;
        }

        return $request->headers->has('X-Live-Refresh')
            || in_array($request->route()?->getName(), self::PASSIVE_ROUTES, true);
    }

    private function logout(Request $request, int $minutes, int $idleSeconds): Response
    {
        $this->audit->record('auth.idle_logout', 'auth', Auth::user(), description: "Tidak aktif {$minutes} menit", meta: [
            'channel' => 'web',
            'source' => 'server',
            'idle_seconds' => $idleSeconds,
        ]);

        $this->authService->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $message = self::message($minutes);

        if ($request->expectsJson() || $request->headers->has('X-Live-Refresh')) {
            return response()->json(['message' => $message], Response::HTTP_UNAUTHORIZED);
        }

        return redirect()->route('login')->with('status', $message);
    }
}
