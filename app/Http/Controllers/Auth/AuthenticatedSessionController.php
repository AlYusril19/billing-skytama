<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\ApiAuthService;
use App\Services\Auth\GudangUnavailableException;
use App\Services\Auth\LoginRateLimiter;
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
        $this->audit->record('auth.login', 'auth', $request->user(), meta: ['channel' => 'web']);

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        if ($request->user()) {
            $this->audit->record('auth.logout', 'auth', $request->user(), meta: ['channel' => 'web']);
        }

        $this->api->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
