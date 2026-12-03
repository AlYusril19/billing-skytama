<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Pengganti halaman bawaan "419 Page Expired" (token CSRF kedaluwarsa).
 *
 * Halaman 419 bawaan adalah hasil POST, sehingga tombol Refresh browser mengirim ulang
 * formulir yang sama dengan token lama → 419 lagi, berulang-ulang. Di sini kiriman formulir
 * dialihkan (redirect → GET) sehingga Refresh selalu memuat halaman yang segar:
 *
 * - sesi sudah habis   → halaman login (admin / portal), lalu kembali ke halaman semula;
 * - masih login        → kembali ke halaman formulir, isian dipertahankan (kecuali password).
 *
 * Permintaan JSON/AJAX dibiarkan 419 (ditangani assets/js/live.js & idle.js).
 */
class ExpiredFormRedirect
{
    private const SECRET_FIELDS = ['_token', 'password', 'password_confirmation', 'current_password', 'pin'];

    public static function render(HttpException $e, Request $request): ?RedirectResponse
    {
        if ($e->getStatusCode() !== 419 || $request->expectsJson() || $request->isMethod('GET')) {
            return null;
        }

        $portal = $request->is('portal', 'portal/*');
        $loginRoute = $portal ? 'portal.login' : 'login';
        $previous = self::safePrevious($request);

        if (! Auth::guard($portal ? 'customer' : 'web')->check()) {
            // Setelah login, kembali ke halaman (GET) tempat formulir tadi dibuka.
            if ($previous && ! self::isAuthPage($previous)) {
                $request->session()->put('url.intended', $previous);
            }

            $message = $request->routeIs('logout', 'portal.logout')
                ? 'Anda sudah keluar.'
                : 'Sesi Anda sudah berakhir karena halaman terlalu lama dibuka. Silakan login lagi.';

            return redirect()->route($loginRoute)
                ->withInput($request->only('email'))
                ->with('status', $message);
        }

        return redirect()->to($previous ?? ($portal ? route('portal.dashboard') : route('billings.dashboard')))
            ->withInput($request->except(self::SECRET_FIELDS))
            ->with('error', 'Halaman sudah kedaluwarsa, jadi data belum tersimpan. Periksa isian lalu kirim ulang.');
    }

    /** Halaman asal (Referer / sesi) bila masih di aplikasi ini. */
    private static function safePrevious(Request $request): ?string
    {
        $previous = url()->previous();

        if (! $previous || $previous === $request->fullUrl()
            || parse_url($previous, PHP_URL_HOST) !== $request->getHost()) {
            return null;
        }

        return $previous;
    }

    private static function isAuthPage(string $url): bool
    {
        $path = '/'.ltrim((string) parse_url($url, PHP_URL_PATH), '/');

        return (bool) preg_match('#/(portal/)?(login|logout)$#', $path);
    }
}
