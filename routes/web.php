<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BillingPeriodController;
use App\Http\Controllers\ConfigurationController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerServiceController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnlinePaymentController;
use App\Http\Controllers\PayController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\ServiceCatalogController;
use App\Http\Controllers\ServicePackageController;
use App\Http\Controllers\UserAccessController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web routes
|--------------------------------------------------------------------------
| Phase 10: setiap route dibatasi permission ('perm:...', lihat
| App\Support\Permissions). User tanpa role Billing melihat halaman
| "Belum ada akses" (middleware billing.access).
*/

// Halaman awal & dashboard diarahkan ke dashboard billing.
Route::redirect('/', '/dashboard');

// ── Halaman bayar publik untuk pelanggan (tanpa login, link bertanda tangan) ──
Route::middleware('throttle:30,1')->prefix('bayar/{billing:invoice_number}')->name('pay.')->group(function () {
    Route::get('/', [PayController::class, 'show'])->middleware('signed')->name('show');
    Route::post('checkout', [PayController::class, 'checkout'])->middleware(['signed', 'throttle:10,1'])->name('checkout');
    // Signature dicek di controller (Duitku menambah parameter merchantOrderId, resultCode, reference).
    Route::get('selesai', [PayController::class, 'finish'])->name('return');
});

Route::middleware('auth')->group(function () {
    // Data profil dikelola di Gudang: halaman ini hanya menampilkan data
    // dan form ganti password. Tetap dapat dibuka walau belum punya role.
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
});

Route::middleware(['auth', 'billing.access'])->group(function () {
    Route::get('/dashboard', fn () => redirect()->route('billings.dashboard'))
        ->name('dashboard');

    Route::get('billings/dashboard', [BillingController::class, 'dashboard'])
        ->name('billings.dashboard');

    // ── Customer ──────────────────────────────────────────────────────────
    // Arsip customer (didefinisikan sebelum resource agar tidak tertangkap customers/{customer})
    Route::middleware('perm:customers.archive')->group(function () {
        Route::get('customers/archived', [CustomerController::class, 'archived'])
            ->name('customers.archived');
        Route::patch('customers/{customer}/restore', [CustomerController::class, 'restore'])
            ->withTrashed()
            ->name('customers.restore');
        Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])
            ->name('customers.destroy');
    });

    Route::middleware('perm:customers.create')->group(function () {
        Route::get('customers/create', [CustomerController::class, 'create'])->name('customers.create');
        Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');
    });

    Route::middleware('perm:customers.update')->group(function () {
        Route::get('customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
        Route::match(['put', 'patch'], 'customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
    });

    Route::middleware('perm:customers.view')->group(function () {
        Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
        Route::get('customers/{customer}/billing-history', [BillingController::class, 'customerBillingHistory'])
            ->withTrashed()->name('customers.billing-history');
        Route::get('customers/{customer}/outstanding', [BillingController::class, 'customerOutstanding'])
            ->withTrashed()->name('customers.outstanding');
    });

    // ── Layanan pelanggan ─────────────────────────────────────────────────
    Route::middleware('perm:services.view')->group(function () {
        Route::get('services', [CustomerServiceController::class, 'all'])->name('services.index');
        Route::get('customers/{customer}/services', [CustomerServiceController::class, 'index'])
            ->name('customers.services.index');
    });

    Route::middleware('perm:services.create')->group(function () {
        Route::get('services/create', [CustomerServiceController::class, 'createAny'])->name('services.create');
        Route::post('services', [CustomerServiceController::class, 'storeAny'])->name('services.store');
        Route::get('customers/{customer}/services/create', [CustomerServiceController::class, 'create'])
            ->name('customers.services.create');
        Route::post('customers/{customer}/services', [CustomerServiceController::class, 'store'])
            ->name('customers.services.store');
    });

    Route::middleware('perm:services.update')->group(function () {
        Route::get('customers/{customer}/services/{service}/edit', [CustomerServiceController::class, 'edit'])
            ->scopeBindings()->name('customers.services.edit');
        Route::match(['put', 'patch'], 'customers/{customer}/services/{service}', [CustomerServiceController::class, 'update'])
            ->scopeBindings()->name('customers.services.update');
    });

    Route::delete('customers/{customer}/services/{service}', [CustomerServiceController::class, 'destroy'])
        ->middleware('perm:services.delete')
        ->scopeBindings()->name('customers.services.destroy');

    // ── Paket & katalog ───────────────────────────────────────────────────
    Route::middleware('perm:catalog.view,catalog.manage')->group(function () {
        Route::get('service-packages', [ServicePackageController::class, 'index'])->name('service-packages.index');
        Route::get('service-catalogs', [ServiceCatalogController::class, 'index'])->name('service-catalogs.index');
    });

    Route::middleware('perm:catalog.manage')->group(function () {
        Route::resource('service-packages', ServicePackageController::class)->except(['index', 'show']);
        Route::resource('service-catalogs', ServiceCatalogController::class)->except(['index', 'show']);
    });

    // ── Periode billing & generate ────────────────────────────────────────
    Route::get('billing-periods', [BillingPeriodController::class, 'index'])
        ->middleware('perm:billing-periods.view,billing-periods.manage')
        ->name('billing-periods.index');

    Route::middleware('perm:billing-periods.manage')->group(function () {
        Route::get('billing-periods/create', [BillingPeriodController::class, 'create'])->name('billing-periods.create');
        Route::post('billing-periods', [BillingPeriodController::class, 'store'])->name('billing-periods.store');
        Route::post('billing-periods/{billing_period}/generate', [BillingPeriodController::class, 'generate'])
            ->name('billing-periods.generate');
    });

    // ── Laporan ───────────────────────────────────────────────────────────
    Route::middleware('perm:reports.view')->group(function () {
        Route::get('billings/report', [BillingController::class, 'report'])->name('billings.report');
        Route::get('billings/receivable-aging', [BillingController::class, 'receivableAging'])->name('billings.receivable-aging');
        Route::get('billings/receivables', [BillingController::class, 'receivables'])->name('billings.receivables');
        Route::get('payments/report', [BillingController::class, 'paymentReport'])->name('payments.report');
    });

    // ── Suspend / toleransi ───────────────────────────────────────────────
    Route::middleware('perm:billings.suspension')->group(function () {
        Route::get('billings/suspension-review', [BillingController::class, 'suspensionReview'])
            ->name('billings.suspension-review');
        Route::post('billings/suspension-review', [BillingController::class, 'processSuspensionReview'])
            ->name('billings.suspension-review.process');
    });

    // ── Pembayaran ────────────────────────────────────────────────────────
    Route::middleware('perm:payments.create')->group(function () {
        Route::get('billings/{billing}/payments/create', [PaymentController::class, 'create'])
            ->name('billings.payments.create');
        Route::post('billings/{billing}/payments', [PaymentController::class, 'store'])
            ->name('billings.payments.store');
    });

    // ── Pembayaran online (Duitku) ────────────────────────────────────────
    Route::middleware('perm:payments.online')->group(function () {
        Route::get('online-payments', [OnlinePaymentController::class, 'index'])->name('online-payments.index');
        Route::post('online-payments/{onlinePayment}/check', [OnlinePaymentController::class, 'check'])
            ->middleware('throttle:10,1')->name('online-payments.check');
    });

    // ── Tagihan ───────────────────────────────────────────────────────────
    Route::middleware('perm:billings.view')->group(function () {
        Route::get('billings', [BillingController::class, 'index'])->name('billings.index');
        Route::get('billings/{billing}/invoice', [BillingController::class, 'invoice'])->name('billings.invoice');
        Route::get('billings/{billing}', [BillingController::class, 'show'])->name('billings.show');
    });

    // ── Notifikasi WhatsApp / Telegram (Phase 8) ──────────────────────────
    Route::get('notifications', [NotificationController::class, 'index'])
        ->middleware('perm:notifications.view')->name('notifications.index');
    Route::post('billings/{billing}/remind', [NotificationController::class, 'remind'])
        ->middleware(['perm:notifications.remind', 'throttle:30,1'])->name('billings.remind');

    Route::middleware('perm:notifications.manage')->group(function () {
        Route::post('notifications/dispatch', [NotificationController::class, 'dispatch'])
            ->middleware('throttle:10,1')->name('notifications.dispatch');
        Route::post('notifications/test', [NotificationController::class, 'test'])
            ->middleware('throttle:10,1')->name('notifications.test');
        Route::post('notifications/{notification}/resend', [NotificationController::class, 'resend'])
            ->middleware('throttle:30,1')->name('notifications.resend');
    });

    // ── Konfigurasi ───────────────────────────────────────────────────────
    Route::middleware('perm:configurations.manage')
        ->prefix('configurations')
        ->name('configurations.')
        ->group(function () {
            Route::get('/', [ConfigurationController::class, 'index'])->name('index');
            Route::put('/', [ConfigurationController::class, 'update'])->name('update');
        });

    // ── Hak akses & audit (Phase 10) ──────────────────────────────────────
    Route::resource('roles', RoleController::class)
        ->except('show')
        ->middleware('perm:access.roles');

    Route::middleware('perm:access.users')->group(function () {
        Route::get('users', [UserAccessController::class, 'index'])->name('users.index');
        Route::get('users/{user}/edit', [UserAccessController::class, 'edit'])->name('users.edit');
        Route::put('users/{user}/roles', [UserAccessController::class, 'update'])->name('users.roles.update');
    });

    Route::middleware('perm:audit.view')->group(function () {
        Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
        Route::get('audit-logs/logins', [AuditLogController::class, 'logins'])->name('audit-logs.logins');
        Route::get('audit-logs/{auditLog}', [AuditLogController::class, 'show'])->name('audit-logs.show');
    });
});

require __DIR__.'/auth.php';
