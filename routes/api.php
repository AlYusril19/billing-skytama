<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CustomerController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Billing API (prefix: /api)
|--------------------------------------------------------------------------
| Autentikasi (lihat docs/API.md):
| - Frontend  : Authorization: Bearer <token dari /api/v1/auth/login>
| - Server    : X-API-Key: <BILLING_API_KEY>
*/

Route::prefix('v1')
    ->name('api.v1.')
    ->group(function () {

        // Login memakai akun Gudang. Dibatasi 10 percobaan / menit.
        Route::post('auth/login', [AuthController::class, 'login'])
            ->middleware('throttle:10,1')
            ->name('auth.login');

        Route::middleware(['api.auth', 'throttle:60,1'])->group(function () {

            Route::get('auth/me', [AuthController::class, 'me'])
                ->name('auth.me');

            Route::post('auth/logout', [AuthController::class, 'logout'])
                ->name('auth.logout');

            Route::put('auth/password', [AuthController::class, 'changePassword'])
                ->name('auth.password');

            Route::get('customers', [CustomerController::class, 'index'])
                ->name('customers.index');

            Route::post('customers', [CustomerController::class, 'store'])
                ->name('customers.store');

            Route::get('customers/{customer}', [CustomerController::class, 'show'])
                ->name('customers.show');

            Route::match(['put', 'patch'], 'customers/{customer}', [CustomerController::class, 'update'])
                ->name('customers.update');

        });

    });
