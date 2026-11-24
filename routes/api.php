<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BillingController;
use App\Http\Controllers\Api\V1\BillingPeriodController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PaymentController;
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

            // Periode billing & generate (Phase 7)
            Route::get('billing-periods', [BillingPeriodController::class, 'index'])
                ->name('billing-periods.index');
            Route::post('billing-periods', [BillingPeriodController::class, 'store'])
                ->name('billing-periods.store');
            Route::get('billing-periods/{billingPeriod}', [BillingPeriodController::class, 'show'])
                ->name('billing-periods.show');
            Route::post('billing-periods/{billingPeriod}/generate', [BillingPeriodController::class, 'generate'])
                ->name('billing-periods.generate');

            // Billing (tagihan) & pembayaran
            Route::get('billings', [BillingController::class, 'index'])
                ->name('billings.index');
            Route::get('billings/{billing}', [BillingController::class, 'show'])
                ->name('billings.show');
            Route::get('billings/{billing}/payments', [PaymentController::class, 'index'])
                ->name('billings.payments.index');
            Route::post('billings/{billing}/payments', [PaymentController::class, 'store'])
                ->name('billings.payments.store');

            // Notifikasi WhatsApp / Telegram (Phase 8)
            Route::post('billings/{billing}/remind', [NotificationController::class, 'remind'])
                ->middleware('throttle:20,1')
                ->name('billings.remind');
            Route::get('notifications', [NotificationController::class, 'index'])
                ->name('notifications.index');
            Route::post('notifications/{notification}/resend', [NotificationController::class, 'resend'])
                ->middleware('throttle:20,1')
                ->name('notifications.resend');

        });

    });
