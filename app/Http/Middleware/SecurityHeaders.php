<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan standar untuk semua respons (web, portal, API, landing).
 *
 * - X-Frame-Options SAMEORIGIN: halaman tidak bisa dimuat di frame situs lain (anti-clickjacking);
 *   frame dari domain sendiri (cetak invoice lewat iframe) tetap jalan.
 * - X-Content-Type-Options nosniff: browser tidak menebak jenis file (unggahan tidak bisa dijalankan sebagai skrip).
 * - Referrer-Policy: URL lengkap (mis. link bayar bertanda tangan) tidak bocor ke situs lain.
 * - Strict-Transport-Security: hanya di production lewat HTTPS; browser selalu memakai HTTPS setelah kunjungan pertama.
 * Header yang sudah diatur middleware lain (mis. PrivateNoStore) tidak ditimpa.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $defaults = [
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ];

        if ($request->isSecure() && app()->isProduction()) {
            $defaults['Strict-Transport-Security'] = 'max-age=31536000';
        }

        foreach ($defaults as $name => $value) {
            if (! $headers->has($name)) {
                $headers->set($name, $value);
            }
        }

        return $response;
    }
}
