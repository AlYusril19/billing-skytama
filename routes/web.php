<?php

use App\Http\Controllers\BillingPeriodController;
use App\Http\Controllers\ConfigurationController;
use App\Http\Controllers\CustomerServiceController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use App\Services\Auth\ApiAuthService;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ServiceCatalogController;
use App\Http\Controllers\ServicePackageController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\PaymentController;

// Route::get('/test-api', function (ApiAuthService $api) {

//     $response = $api->login(
//         'yusrilefendi12345@gmail.com',
//         '12345678'
//     );

//     return $response->json();
// });

// Staging Version (hanya untuk user yang login)
Route::middleware('auth')->group(function () {
    Route::get('/demodashboard', [DashboardController::class, 'index'])
        ->name('demo.dashboard');
    Route::get('/demoform', [DashboardController::class, 'create'])
        ->name('demo.form');
});
// Close Staging

// Halaman awal & dashboard diarahkan ke dashboard billing.
Route::redirect('/', '/dashboard');

Route::get('/dashboard', fn () => redirect()->route('billings.dashboard'))
    ->middleware('auth')
    ->name('dashboard');

Route::middleware('auth')->group(function () {
    // Arsip customer (didefinisikan sebelum resource agar tidak tertangkap customers/{customer})
    Route::get('customers/archived', [CustomerController::class, 'archived'])
        ->name('customers.archived');
    Route::patch('customers/{customer}/restore', [CustomerController::class, 'restore'])
        ->withTrashed()
        ->name('customers.restore');

    Route::resource('customers', CustomerController::class);
    // Route::resource('customer-services', CustomerServiceController::class);
    Route::resource('customers.services', CustomerServiceController::class)
        ->except('show')
        ->scoped();
    Route::resource('service-packages', ServicePackageController::class)->except('show');
    Route::resource('service-catalogs', ServiceCatalogController::class)->except('show');
    Route::resource('billing-periods', BillingPeriodController::class)
        ->only(['index', 'create', 'store']);
    // Route::resource('billings', BillingController::class);

    Route::get(
        'billings',
        [BillingController::class, 'index']
    )->name('billings.index');

    Route::get(
        'billings/report',
        [BillingController::class, 'report']
    )->name('billings.report');

    Route::get(
        'billings/receivable-aging',
        [BillingController::class, 'receivableAging']
    )->name('billings.receivable-aging');

    Route::get(
        'customers/{customer}/billing-history',
        [BillingController::class, 'customerBillingHistory']
    )->withTrashed()->name('customers.billing-history');

    Route::get(
        'customers/{customer}/outstanding',
        [BillingController::class, 'customerOutstanding']
    )->withTrashed()->name('customers.outstanding');

    Route::get(
        'billings/suspension-review',
        [BillingController::class, 'suspensionReview']
    )->name('billings.suspension-review');

    Route::post(
        'billings/suspension-review',
        [BillingController::class, 'processSuspensionReview']
    )->name('billings.suspension-review.process');

    Route::get(
        'billings/{billing}/payments/create',
        [PaymentController::class, 'create']
    )->name('billings.payments.create');

    Route::post(
        'billings/{billing}/payments',
        [PaymentController::class, 'store']
    )->name('billings.payments.store');

    Route::get(
        'billings/{billing}/invoice',
        [BillingController::class, 'invoice']
    )->name('billings.invoice');

    Route::get(
        'billings/dashboard',
        [BillingController::class, 'dashboard']
    )->name('billings.dashboard');

    Route::get(
        'billings/receivables',
        [BillingController::class, 'receivables']
    )->name('billings.receivables');

    Route::get(
        'billings/{billing}',
        [BillingController::class, 'show']
    )->name('billings.show');

    Route::get(
        'payments/report',
        [BillingController::class, 'paymentReport']
    )->name('payments.report');

    Route::post(
        'billing-periods/{billing_period}/generate',
        [BillingPeriodController::class, 'generate']
    )->name('billing-periods.generate');

    Route::prefix('configurations')
    ->name('configurations.')
    ->group(function () {

        Route::get('/', [ConfigurationController::class, 'index'])
            ->name('index');

        Route::put('/', [ConfigurationController::class, 'update'])
            ->name('update');

    });

    // Data profil dikelola di Gudang: halaman ini hanya menampilkan data
    // dan form ganti password. Edit profil & hapus akun lokal dinonaktifkan.
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
});

require __DIR__.'/auth.php';
