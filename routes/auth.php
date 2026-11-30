<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Autentikasi web
|--------------------------------------------------------------------------
|
| Akun user dikelola di aplikasi Gudang (master user). Billing hanya:
| - login / logout lewat Gudang (ApiAuthService),
| - ganti password, yang diteruskan ke API Gudang.
|
| Route bawaan Breeze berikut sengaja DINONAKTIFKAN karena bertentangan
| dengan login Gudang (controller & view-nya dibiarkan, tidak dihapus):
|   register, forgot-password, reset-password, verify-email,
|   email/verification-notification, confirm-password.
|
*/

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:login');
});

Route::middleware('auth')->group(function () {
    Route::put('password', [PasswordController::class, 'update'])
        ->middleware('throttle:sensitive')
        ->name('password.update');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');

    // Tanda "user masih aktif" dari assets/js/idle.js (mouse/keyboard bergerak
    // tanpa membuka halaman baru). Lihat middleware LogoutIdleSession.
    Route::post('session/ping', [AuthenticatedSessionController::class, 'ping'])
        ->middleware('throttle:60,1')
        ->name('session.ping');
});
