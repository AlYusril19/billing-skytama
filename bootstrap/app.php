<?php

use App\Http\Middleware\AuthenticateApi;
use App\Http\Middleware\AuthenticatePortalApi;
use App\Http\Middleware\EnsureGudangSessionValid;
use App\Http\Middleware\EnsureHasBillingAccess;
use App\Http\Middleware\EnsurePortalCustomer;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\LogoutIdleSession;
use App\Http\Middleware\RequirePermission;
use App\Http\Middleware\TrackPresence;
use App\Support\ExpiredFormRedirect;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Header keamanan (anti-clickjacking, nosniff, HSTS di production) untuk semua respons.
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        $middleware->api(prepend: [
            ForceJsonResponse::class,
        ]);

        // Logout otomatis saat tidak aktif (SESSION_IDLE_TIMEOUT menit), lalu
        // session web hanya sah selama akun Gudang aktif (Phase 10). TrackPresence mencatat
        // "terakhir terlihat" untuk status online di chat.
        $middleware->web(append: [
            LogoutIdleSession::class,
            EnsureGudangSessionValid::class,
            TrackPresence::class,
        ]);

        $middleware->alias([
            'api.auth' => AuthenticateApi::class,
            'kolektif.version' => \App\Http\Middleware\EnsureKolektifAppVersion::class,
            'perm' => RequirePermission::class,
            'finance.https' => \App\Http\Middleware\EnsureFinanceHttps::class,
            'billing.access' => EnsureHasBillingAccess::class,
            // Phase 12: portal pelanggan (guard `customer`, terpisah dari admin).
            'portal.auth' => EnsurePortalCustomer::class,
            'portal.api' => AuthenticatePortalApi::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // "Page Expired" (419) pada kiriman formulir → redirect ke login / halaman formulir,
        // supaya Refresh tidak mengirim ulang token lama dan terjebak 419 berulang.
        $exceptions->render(fn (HttpException $e, Request $request) => ExpiredFormRedirect::render($e, $request));
    })->create();
