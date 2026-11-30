<?php

namespace App\Http\Controllers\Collection;

use App\Http\Controllers\Controller;
use App\Models\Collector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * PWA petugas kolektif (offline-first). Shell halaman + service worker + manifest.
 * Data diunduh/dikirim lewat Api\V1\CollectionSyncController (route web session).
 *
 * Shell & aset statis di-cache service worker sehingga app tetap terbuka tanpa internet;
 * data kerja disimpan di IndexedDB perangkat (lihat public/assets/js/kolektif/app.js).
 */
class OfflineAppController extends Controller
{
    /** Aset yang di-precache service worker (path relatif public/). */
    public const ASSETS = [
        'assets/vendor/css/core.css',
        'assets/vendor/css/theme-default.css',
        'assets/vendor/fonts/boxicons.css',
        'assets/vendor/fonts/boxicons/boxicons.woff2',
        'assets/vendor/libs/dexie/dexie.min.js',
        'assets/css/kolektif-app.css',
        'assets/js/kolektif/app.js',
        'assets/img/pwa/kolektif-any-192.png',
        'assets/img/pwa/kolektif-any-512.png',
        'assets/img/favicon/favicon.ico',
    ];

    public function shell(Request $request): View
    {
        // Petugas nonaktif tetap boleh membuka shell agar antrean lokalnya bisa terkirim
        // (server memasukkannya ke daftar pemeriksaan); unduhan data ditolak di snapshot.
        return view('collection.app.index', [
            'version' => self::version(),
            'isCollector' => Collector::where('user_id', $request->user()->id)->where('is_active', true)->exists(),
        ]);
    }

    /** Token CSRF & identitas terbaru (setelah app dibuka dari cache lalu online kembali). */
    public function session(Request $request): JsonResponse
    {
        return response()->json(['data' => [
            'user' => ['id' => $request->user()->id, 'name' => $request->user()->name],
            'csrf_token' => csrf_token(),
        ]]);
    }

    public function serviceWorker(): Response
    {
        $source = (string) file_get_contents(resource_path('pwa/kolektif-sw.js'));
        $js = strtr($source, [
            '__VERSION__' => self::version(),
            '__SHELL__' => self::shellPath(),
            '__ASSETS__' => json_encode(collect(self::ASSETS)->map(fn ($p) => self::assetUrl($p))->values(), JSON_UNESCAPED_SLASHES),
        ]);

        return response($js, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            // SW berada di /kolektif/app/sw.js, cakupannya /kolektif/app (shell tanpa garis miring).
            'Service-Worker-Allowed' => self::shellPath(),
        ]);
    }

    public function manifest(): JsonResponse
    {
        return response()->json([
            'name' => 'Skytama Kolektif',
            'short_name' => 'Kolektif',
            'description' => 'Penagihan kolektif Skytama Billing — bisa dipakai tanpa internet.',
            'id' => self::shellPath(),
            'start_url' => self::shellPath(),
            'scope' => self::shellPath(),
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => '#f5f5f9',
            'theme_color' => '#696cff',
            'lang' => 'id',
            'icons' => [
                ['src' => asset('assets/img/pwa/kolektif-any-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => asset('assets/img/pwa/kolektif-any-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => asset('assets/img/pwa/kolektif-maskable-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
                ['src' => asset('assets/img/pwa/kolektif-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'no-cache']);
    }

    /** Versi cache = jejak berkas app; berubah → service worker baru & cache lama dibuang. */
    public static function version(): string
    {
        $files = array_merge(
            array_map(fn ($p) => public_path($p), self::ASSETS),
            [resource_path('pwa/kolektif-sw.js'), resource_path('views/collection/app/index.blade.php')],
        );

        return substr(md5(implode('|', array_map(fn ($f) => is_file($f) ? filemtime($f).':'.filesize($f) : '0', $files))), 0, 12);
    }

    public static function assetUrl(string $path): string
    {
        return (parse_url(asset($path), PHP_URL_PATH) ?: '/'.$path).'?v='.self::version();
    }

    public static function shellPath(): string
    {
        return parse_url(route('collection.app'), PHP_URL_PATH) ?: '/kolektif/app';
    }
}
