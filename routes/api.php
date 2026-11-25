<?php

use App\Http\Controllers\Api\DuitkuCallbackController;
use App\Http\Controllers\Api\V1\AccessController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BillingController;
use App\Http\Controllers\Api\V1\BillingPeriodController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OnlinePaymentController;
use App\Http\Controllers\Api\V1\PaymentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Billing API (prefix: /api)
|--------------------------------------------------------------------------
| Autentikasi (lihat docs/API.md):
| - Frontend  : Authorization: Bearer <token dari /api/v1/auth/login>
| - Server    : X-API-Key: <BILLING_API_KEY>
|
| Hak akses (Phase 10): 'perm:...' sama dengan web. API key default hanya
| boleh membaca (BILLING_API_PERMISSIONS untuk menambah).
*/

// Callback payment gateway Duitku (tanpa login; diverifikasi signature HMAC-SHA256).
Route::post('payments/duitku/callback', DuitkuCallbackController::class)
    ->middleware('throttle:120,1')
    ->name('payments.duitku.callback');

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

            // Customer
            Route::get('customers', [CustomerController::class, 'index'])
                ->middleware('perm:customers.view')->name('customers.index');
            Route::post('customers', [CustomerController::class, 'store'])
                ->middleware('perm:customers.create')->name('customers.store');
            Route::get('customers/{customer}', [CustomerController::class, 'show'])
                ->middleware('perm:customers.view')->name('customers.show');
            Route::match(['put', 'patch'], 'customers/{customer}', [CustomerController::class, 'update'])
                ->middleware('perm:customers.update')->name('customers.update');

            // Periode billing & generate (Phase 7)
            Route::get('billing-periods', [BillingPeriodController::class, 'index'])
                ->middleware('perm:billing-periods.view,billing-periods.manage')->name('billing-periods.index');
            Route::post('billing-periods', [BillingPeriodController::class, 'store'])
                ->middleware('perm:billing-periods.manage')->name('billing-periods.store');
            Route::get('billing-periods/{billingPeriod}', [BillingPeriodController::class, 'show'])
                ->middleware('perm:billing-periods.view,billing-periods.manage')->name('billing-periods.show');
            Route::post('billing-periods/{billingPeriod}/generate', [BillingPeriodController::class, 'generate'])
                ->middleware('perm:billing-periods.manage')->name('billing-periods.generate');

            // Billing (tagihan) & pembayaran
            Route::get('billings', [BillingController::class, 'index'])
                ->middleware('perm:billings.view')->name('billings.index');
            Route::get('billings/{billing}', [BillingController::class, 'show'])
                ->middleware('perm:billings.view')->name('billings.show');
            Route::get('billings/{billing}/payments', [PaymentController::class, 'index'])
                ->middleware('perm:billings.view')->name('billings.payments.index');
            Route::post('billings/{billing}/payments', [PaymentController::class, 'store'])
                ->middleware('perm:payments.create')->name('billings.payments.store');

            // Notifikasi WhatsApp / Telegram (Phase 8)
            Route::post('billings/{billing}/remind', [NotificationController::class, 'remind'])
                ->middleware(['perm:notifications.remind', 'throttle:20,1'])
                ->name('billings.remind');
            Route::get('notifications', [NotificationController::class, 'index'])
                ->middleware('perm:notifications.view')->name('notifications.index');
            Route::post('notifications/{notification}/resend', [NotificationController::class, 'resend'])
                ->middleware(['perm:notifications.manage', 'throttle:20,1'])
                ->name('notifications.resend');

            // Pembayaran online (Duitku)
            Route::get('billings/{billing}/payment-link', [OnlinePaymentController::class, 'link'])
                ->middleware('perm:payments.online')->name('billings.payment-link');
            Route::get('online-payments', [OnlinePaymentController::class, 'index'])
                ->middleware('perm:payments.online')->name('online-payments.index');
            Route::post('online-payments/{onlinePayment}/check', [OnlinePaymentController::class, 'check'])
                ->middleware(['perm:payments.online', 'throttle:10,1'])->name('online-payments.check');

            // Hak akses (Phase 10)
            Route::get('permissions', [AccessController::class, 'permissions'])
                ->middleware('perm:access.roles')->name('permissions.index');
            Route::get('roles', [AccessController::class, 'roles'])
                ->middleware('perm:access.roles,access.users')->name('roles.index');
            Route::post('roles', [AccessController::class, 'storeRole'])
                ->middleware('perm:access.roles')->name('roles.store');
            Route::put('roles/{role}', [AccessController::class, 'updateRole'])
                ->middleware('perm:access.roles')->name('roles.update');
            Route::delete('roles/{role}', [AccessController::class, 'destroyRole'])
                ->middleware('perm:access.roles')->name('roles.destroy');
            Route::get('users', [AccessController::class, 'users'])
                ->middleware('perm:access.users')->name('users.index');
            Route::put('users/{user}/roles', [AccessController::class, 'updateUserRoles'])
                ->middleware('perm:access.users')->name('users.roles.update');

            // Audit trail (Phase 10) — hanya baca
            Route::get('audit-logs', [AuditLogController::class, 'index'])
                ->middleware('perm:audit.view')->name('audit-logs.index');
            Route::get('audit-logs/{auditLog}', [AuditLogController::class, 'show'])
                ->middleware('perm:audit.view')->name('audit-logs.show');

        });

    });
