<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePortalCustomer;
use App\Models\CustomerAccountToken;
use App\Services\Audit\AuditLogger;
use App\Services\Portal\CustomerAccountService;
use App\Services\Portal\PortalTokenService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Login, aktivasi, lupa & reset password portal pelanggan. */
class AuthController extends Controller
{
    public function __construct(
        private CustomerAccountService $accounts,
        private PortalTokenService $tokens,
        private AuditLogger $audit,
    ) {}

    public function showLogin()
    {
        return Auth::guard('customer')->check()
            ? redirect()->route('portal.dashboard')
            : view('portal.auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $account = $this->accounts->attempt($data['identifier'], $data['password'], $request->ip());
        EnsurePortalCustomer::startSession($request, $account);
        $this->audit->record('portal.login', 'portal', $account, null, null, $account->displayName());

        return redirect()->intended(route('portal.dashboard'));
    }

    public function logout(Request $request)
    {
        if ($account = Auth::guard('customer')->user()) {
            $this->audit->record('portal.logout', 'portal', $account, null, null, $account->displayName());
        }

        EnsurePortalCustomer::endSession($request);

        return redirect()->route('portal.login')->with('status', 'Anda sudah keluar.');
    }

    // ── Aktivasi mandiri (persetujuan admin) ──

    public function showRequest()
    {
        return view('portal.auth.request');
    }

    public function storeRequest(Request $request)
    {
        $data = $request->validate([
            'customer_code' => ['required', 'string', 'max:30'],
            'nik' => ['required', 'digits:16'],
            'phone' => ['required', 'string', 'max:20'],
        ]);

        $this->accounts->requestActivation($data['customer_code'], $data['nik'], $data['phone']);

        // Selalu pesan yang sama: tidak membocorkan apakah data cocok.
        return redirect()->route('portal.login')->with('status',
            'Permintaan diterima. Bila data cocok, admin akan memverifikasi dan link aktivasi dikirim ke WhatsApp terdaftar.');
    }

    // ── Aktivasi (link dari WhatsApp) ──

    public function showActivate(string $token)
    {
        $valid = $this->tokens->find($token, CustomerAccountToken::TYPE_ACTIVATION);

        return view('portal.auth.set-password', [
            'mode' => 'activate',
            'token' => $token,
            'valid' => $valid !== null,
            'customer' => $valid?->account?->customer,
            'action' => route('portal.activate.store', $token),
        ]);
    }

    public function activate(Request $request, string $token)
    {
        $data = $request->validate(['password' => CustomerAccountService::passwordRules()]);

        try {
            $account = $this->accounts->activate($token, $data['password']);
        } catch (DomainException $e) {
            return back()->withErrors(['password' => $e->getMessage()]);
        }

        EnsurePortalCustomer::startSession($request, $account);
        $this->audit->record('portal.login', 'portal', $account, null, null, $account->displayName(), ['via' => 'activation']);

        return redirect()->route('portal.dashboard')->with('success', 'Akun portal Anda sudah aktif.');
    }

    // ── Lupa & reset password ──

    public function showForgot()
    {
        return view('portal.auth.forgot');
    }

    public function forgot(Request $request)
    {
        $data = $request->validate(['identifier' => ['required', 'string', 'max:50']]);
        $this->accounts->sendResetLink($data['identifier']);

        return back()->with('status', 'Bila akun ditemukan, link reset password sudah dikirim ke WhatsApp terdaftar. Link berlaku 60 menit.');
    }

    public function showReset(string $token)
    {
        $valid = $this->tokens->find($token, CustomerAccountToken::TYPE_RESET);

        return view('portal.auth.set-password', [
            'mode' => 'reset',
            'token' => $token,
            'valid' => $valid !== null,
            'customer' => $valid?->account?->customer,
            'action' => route('portal.password.update', $token),
        ]);
    }

    public function reset(Request $request, string $token)
    {
        $data = $request->validate(['password' => CustomerAccountService::passwordRules()]);

        try {
            $this->accounts->resetPassword($token, $data['password']);
        } catch (DomainException $e) {
            return back()->withErrors(['password' => $e->getMessage()]);
        }

        return redirect()->route('portal.login')->with('status', 'Password berhasil diganti. Silakan login.');
    }
}
