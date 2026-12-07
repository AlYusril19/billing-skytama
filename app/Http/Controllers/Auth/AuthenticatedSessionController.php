<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\LogoutIdleSession;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\ApiAuthService;
use App\Services\Auth\AccountInactiveException;
use App\Services\Auth\GudangUnavailableException;
use App\Services\Auth\LoginRateLimiter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function __construct(
        protected ApiAuthService $api,
        protected LoginRateLimiter $limiter,
        protected AuditLogger $audit,
    ) {}

    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Login lewat akun Gudang.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $email = (string) $request->email;

        if ($this->limiter->tooManyAttempts($email, $request->ip())) {
            return back()->withInput($request->only('email'))->withErrors([
                'email' => $this->limiter->message($email, $request->ip()),
            ]);
        }

        try {
            $authenticated = $this->api->attempt($email, $request->password);
        } catch (GudangUnavailableException) {
            return back()->withInput($request->only('email'))->withErrors([
                'email' => 'Server Gudang tidak dapat dihubungi. Coba lagi beberapa saat lagi.',
            ]);
        } catch (AccountInactiveException $e) {
            $this->audit->record('auth.failed', 'auth', meta: ['email' => $email, 'channel' => 'web', 'reason' => 'inactive']);

            return back()->withInput($request->only('email'))->withErrors(['email' => $e->getMessage()]);
        }

        if (! $authenticated) {
            $this->limiter->hit($email, $request->ip());
            $this->audit->record('auth.failed', 'auth', meta: ['email' => $email, 'channel' => 'web']);

            return back()->withInput($request->only('email'))->withErrors([
                'email' => 'Email atau password salah.',
            ]);
        }

        $this->limiter->clear($email, $request->ip());
        $request->session()->regenerate();
        $request->session()->put(LogoutIdleSession::SESSION_KEY, now()->timestamp);
        $this->audit->record('auth.login', 'auth', $request->user(), meta: ['channel' => 'web']);

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        // reason=idle: dikirim assets/js/idle.js setelah user tidak aktif sekian menit.
        $idle = $request->input('reason') === 'idle';
        $minutes = (int) config('session.idle_timeout', 0);

        if ($request->user()) {
            $idle
                ? $this->audit->record('auth.idle_logout', 'auth', $request->user(), description: "Tidak aktif {$minutes} menit", meta: ['channel' => 'web', 'source' => 'browser'])
                : $this->audit->record('auth.logout', 'auth', $request->user(), meta: ['channel' => 'web']);
        }

        $this->api->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($idle) {
            return redirect()->route('login')->with('status', LogoutIdleSession::message($minutes));
        }

        return redirect('/');
    }

    /**
     * Ping aktivitas dari browser. Waktu aktivitas sudah dicatat oleh middleware
     * LogoutIdleSession; endpoint ini cukup menjawab sisa batas waktunya.
     */
    public function ping(): JsonResponse
    {
        return response()->json(['idle_timeout' => (int) config('session.idle_timeout', 0) * 60])
            ->header('Cache-Control', 'no-store, private');
    }
}
