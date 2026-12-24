<?php

use App\Http\Controllers\Api\DuitkuCallbackController;
use App\Http\Controllers\Api\V1\AccessController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BillingController;
use App\Http\Controllers\Api\V1\BillingPeriodController;
use App\Http\Controllers\Api\V1\CollectionController;
use App\Http\Controllers\Api\V1\CollectionLocationController;
use App\Http\Controllers\Api\V1\CollectionSyncController;
use App\Http\Controllers\Api\V1\CashierController as ApiCashierController;
use App\Http\Controllers\Api\V1\MobileController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\CustomerImportController;
use App\Http\Controllers\Api\V1\CustomerRatingController;
use App\Http\Controllers\Api\V1\FinanceController;
use App\Http\Controllers\Api\V1\FinanceFeedController;
use App\Http\Controllers\Api\V1\NetworkActionController;
use App\Http\Controllers\Api\V1\NetworkMonitoringController;
use App\Http\Controllers\Api\V1\NetworkRouterController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OnlinePaymentController;
use App\Http\Controllers\Api\V1\OpeningBalanceController;
use App\Http\Controllers\Api\V1\PackageChangeController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PortalAdminController;
use App\Http\Controllers\Api\V1\PortalController;
use App\Http\Controllers\Api\V1\PublicCatalogController;
use App\Http\Controllers\Api\V1\RevenueShareController;
use App\Http\Controllers\Api\V1\MitraController;
use App\Http\Controllers\Api\V1\MitraPortalController;
use App\Http\Controllers\Api\V1\SystemIntegrationController;
use App\Support\Integrations;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Billing API (prefix: /api)
|--------------------------------------------------------------------------
| Autentikasi (lihat docs/API.md):
| - Frontend  : Authorization: Bearer <token dari /api/v1/auth/login>
| - Server    : X-API-Key: <key klien API project> (menu Sistem → Klien API),
|               atau key lama BILLING_API_KEY dari .env (cadangan)
|
| Hak akses (Phase 10): 'perm:...' sama dengan web. API key default hanya
| boleh membaca (BILLING_API_PERMISSIONS untuk menambah).
*/

// Callback payment gateway Duitku (tanpa login; diverifikasi signature HMAC-SHA256).
Route::post('payments/duitku/callback', DuitkuCallbackController::class)
    ->middleware('throttle:gateway-callback')
    ->name('payments.duitku.callback');

Route::prefix('v1')
    ->name('api.v1.')
    ->group(function () {

        // ── Phase 13: data publik baca-saja (profil perusahaan & paket aktif), tanpa login ──
        Route::prefix('public')->name('public.')->middleware('throttle:public-api')->group(function () {
            Route::get('company', [PublicCatalogController::class, 'company'])->name('company');
            Route::get('packages', [PublicCatalogController::class, 'packages'])->name('packages');
        });

        // ── Phase 12: API portal pelanggan (token pelanggan, BUKAN token Gudang admin) ──
        Route::prefix('portal')->name('portal.')->group(function () {
            Route::post('auth/login', [PortalController::class, 'login'])->middleware('throttle:portal-auth')->name('auth.login');
            Route::post('auth/activation-request', [PortalController::class, 'requestActivation'])->middleware('throttle:portal-request')->name('auth.activation-request');
            Route::post('auth/activate', [PortalController::class, 'activate'])->middleware('throttle:portal-auth')->name('auth.activate');
            Route::post('auth/forgot-password', [PortalController::class, 'forgotPassword'])->middleware('throttle:portal-request')->name('auth.forgot');
            Route::post('auth/reset-password', [PortalController::class, 'resetPassword'])->middleware('throttle:portal-auth')->name('auth.reset');

            Route::middleware(['portal.api', 'throttle:portal'])->group(function () {
                Route::post('auth/logout', [PortalController::class, 'logout'])->name('auth.logout');
                Route::get('dashboard', [PortalController::class, 'dashboard'])->name('dashboard');
                Route::get('service', [PortalController::class, 'service'])->name('service');
                Route::get('billings', [PortalController::class, 'billings'])->name('billings');
                Route::get('billings/{invoice}', [PortalController::class, 'billing'])->name('billings.show');
                Route::post('billings/{invoice}/pay', [PortalController::class, 'pay'])->middleware('throttle:portal-sensitive')->name('billings.pay');
                Route::post('deposit/topup', [PortalController::class, 'topup'])->middleware('throttle:portal-sensitive')->name('topup');
                Route::get('transactions', [PortalController::class, 'transactions'])->name('transactions');
                Route::get('transactions/{order}', [PortalController::class, 'transaction'])->middleware('throttle:portal-status')->name('transactions.show');
                Route::get('payments', [PortalController::class, 'payments'])->name('payments');
                Route::get('deposits', [PortalController::class, 'deposits'])->name('deposits');
                Route::get('profile', [PortalController::class, 'profile'])->name('profile');
                Route::put('profile/email', [PortalController::class, 'updateEmail'])->name('profile.email');
                Route::put('profile/password', [PortalController::class, 'changePassword'])->middleware('throttle:portal-sensitive')->name('profile.password');
                Route::post('profile/change-requests', [PortalController::class, 'submitChange'])->middleware('throttle:portal-sensitive')->name('profile.change');
            });
        });

        // Login memakai akun Gudang. Dibatasi 10 percobaan / menit.
        // `kolektif.version`: APK Skytama Kolektif di bawah versi minimum ditolak 426 (lihat KolektifAppService).
        Route::post('auth/login', [AuthController::class, 'login'])
            ->middleware(['kolektif.version', 'throttle:login'])
            ->name('auth.login');

        // ── Web finance: semua uang masuk & keluar, hanya baca (docs/API-FINANCE-V1.md) ──
        // Di luar grup throttle:api karena punya batas sendiri per klien API.
        Route::prefix('finance')->name('finance.')->middleware('finance.https')->controller(FinanceFeedController::class)->group(function () {
            Route::middleware(['api.auth', 'perm:finance.read', 'throttle:finance-api'])->group(function () {
                Route::get('uang-masuk', 'incoming')->name('incoming.index');
                Route::get('uang-masuk/{id}', 'showIncoming')->where('id', '[a-z]+-\d+')->name('incoming.show');
                Route::get('uang-keluar', 'outgoing')->name('outgoing.index');
                Route::get('uang-keluar/{id}', 'showOutgoing')->where('id', '[a-z-]+-\d+')->name('outgoing.show');
                Route::get('rekening', 'accounts')->name('accounts');
                Route::get('ringkasan', 'summary')->name('summary');
            });
            // Dibuka langsung dari browser finance: tanpa API key, dijaga tanda tangan URL yang kedaluwarsa.
            Route::get('bukti/{id}', 'proof')->where('id', '[a-z-]+-\d+')->middleware(['signed', 'throttle:public-pay'])->name('proof');
        });

        Route::middleware(['kolektif.version', 'api.auth', 'throttle:api'])->group(function () {

            Route::get('auth/me', [AuthController::class, 'me'])
                ->name('auth.me');

            Route::post('auth/logout', [AuthController::class, 'logout'])
                ->name('auth.logout');

            Route::put('auth/password', [AuthController::class, 'changePassword'])
                ->name('auth.password');

            // Koneksi API keluar (menimpa .env) & klien API per project — khusus superadmin (Bearer).
            Route::prefix('system')->name('system.')->controller(SystemIntegrationController::class)->group(function () {
                Route::get('integrations', 'integrations')->name('integrations.index');
                Route::put('integrations/{service}', 'updateIntegration')->whereIn('service', Integrations::services())->name('integrations.update');
                Route::post('integrations/{service}/test', 'testIntegration')->middleware('throttle:sensitive')->whereIn('service', Integrations::services())->name('integrations.test');
                Route::delete('integrations/{service}', 'resetIntegration')->whereIn('service', Integrations::services())->name('integrations.reset');

                Route::get('api-clients', 'clients')->name('api-clients.index');
                Route::post('api-clients', 'storeClient')->name('api-clients.store');
                Route::get('api-clients/{apiClient}', 'showClient')->name('api-clients.show');
                Route::put('api-clients/{apiClient}', 'updateClient')->name('api-clients.update');
                Route::post('api-clients/{apiClient}/regenerate', 'regenerateClient')->middleware('throttle:sensitive')->name('api-clients.regenerate');
                Route::delete('api-clients/{apiClient}', 'destroyClient')->name('api-clients.destroy');
            });

            // Akun Gudang ber-role "mitra": data mitranya sendiri (hanya baca).
            Route::get('mitra/me', [MitraController::class, 'me'])->name('mitra.me');
            // Portal mitra: dashboard, invoice, konfirmasi bayar (bukti transfer), diskusi tagihan.
            Route::prefix('mitra/me')->name('mitra.')->group(function () {
                Route::get('dashboard', [MitraPortalController::class, 'dashboard'])->name('dashboard');
                Route::get('bank-accounts', [MitraPortalController::class, 'banks'])->name('banks');
                Route::get('invoices/{billing}', [MitraPortalController::class, 'invoice'])->name('invoices.show');
                Route::get('payment-confirmations/{confirmation}/proof', [MitraPortalController::class, 'myProof'])->name('confirmations.proof');
                Route::middleware('throttle:action')->group(function () {
                    Route::post('invoices/{billing}/payment-confirmations', [MitraPortalController::class, 'storeConfirmation'])->name('confirmations.store');
                    Route::post('payment-confirmations/{confirmation}/cancel', [MitraPortalController::class, 'cancelConfirmation'])->name('confirmations.cancel');
                    Route::post('invoices/{billing}/comments', [MitraPortalController::class, 'storeMyComment'])->name('comments.store');
                });
            });

            // Customer
            Route::get('customers', [CustomerController::class, 'index'])
                ->middleware('perm:customers.view')->name('customers.index');
            Route::get('customers/stats', [CustomerController::class, 'stats'])
                ->middleware('perm:customers.view')->name('customers.stats');
            Route::post('customers', [CustomerController::class, 'store'])
                ->middleware('perm:customers.create')->name('customers.store');

            // Import customer dari Excel (sebelum customers/{customer}).
            Route::middleware('perm:customers.create')->group(function () {
                Route::get('customers/import/template', [CustomerImportController::class, 'template'])->name('customers.import.template');
                Route::get('customers/import/columns', [CustomerImportController::class, 'columns'])->name('customers.import.columns');
                Route::post('customers/import/preview', [CustomerImportController::class, 'preview'])
                    ->middleware('throttle:action')->name('customers.import.preview');
                Route::post('customers/import', [CustomerImportController::class, 'store'])
                    ->middleware('throttle:sensitive')->name('customers.import.store');
            });

            // Saldo awal / migrasi piutang dari pembukuan lama (hanya user login).
            Route::middleware('perm:billing.opening-balance')->prefix('opening-balances')->name('opening-balances.')->group(function () {
                Route::get('/', [OpeningBalanceController::class, 'index'])->name('index');
                Route::get('template', [OpeningBalanceController::class, 'template'])->name('template');
                Route::post('preview', [OpeningBalanceController::class, 'preview'])->middleware('throttle:action')->name('preview');
                Route::post('/', [OpeningBalanceController::class, 'store'])->middleware('throttle:sensitive')->name('store');
                Route::get('{openingBalance}', [OpeningBalanceController::class, 'show'])->name('show');
                Route::post('{openingBalance}/revert', [OpeningBalanceController::class, 'revert'])->middleware('throttle:sensitive')->name('revert');
            });
            Route::get('customers/{customer}', [CustomerController::class, 'show'])
                ->middleware('perm:customers.view')->name('customers.show');

            // Rating pelanggan semu 1–10 (hanya baca; untuk web teknisi & undian).
            Route::middleware('perm:customer-ratings.view')->group(function () {
                Route::get('customer-ratings', [CustomerRatingController::class, 'index'])->name('customer-ratings.index');
                Route::get('customer-ratings/raffle-candidates', [CustomerRatingController::class, 'raffleCandidates'])->name('customer-ratings.raffle-candidates');
                Route::get('customers/{customer}/rating', [CustomerRatingController::class, 'show'])->name('customers.rating');
            });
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
            // Daftar & rekonsiliasi pembayaran (Finance). Tidak butuh penugasan kolektif.
            Route::get('payments', [PaymentController::class, 'all'])->middleware('perm:payments.view,reports.view')->name('payments.all');
            // Uang masuk via transfer + rekening tujuan — untuk pencocokan mutasi bank (hanya baca).
            Route::get('payments/transfers', [\App\Http\Controllers\Api\V1\BankAccountController::class, 'transfers'])->middleware('perm:payments.view')->name('payments.transfers');
            // Uang masuk via payment gateway: nominal, biaya admin, uang bersih, tanggal settlement (finance, hanya baca).
            Route::get('payments/gateway', [OnlinePaymentController::class, 'gateway'])->middleware('perm:payments.view')->name('payments.gateway');
            // Rekening perusahaan (rekening tujuan transfer).
            Route::get('bank-accounts', [\App\Http\Controllers\Api\V1\BankAccountController::class, 'index'])->middleware('perm:payments.view,payments.create,deposits.create,bank-accounts.manage')->name('bank-accounts.index');
            Route::post('bank-accounts', [\App\Http\Controllers\Api\V1\BankAccountController::class, 'store'])->middleware(['perm:bank-accounts.manage', 'throttle:action'])->name('bank-accounts.store');
            Route::put('bank-accounts/{bankAccount}', [\App\Http\Controllers\Api\V1\BankAccountController::class, 'update'])->middleware(['perm:bank-accounts.manage', 'throttle:action'])->name('bank-accounts.update');
            Route::delete('bank-accounts/{bankAccount}', [\App\Http\Controllers\Api\V1\BankAccountController::class, 'destroy'])->middleware(['perm:bank-accounts.manage', 'throttle:action'])->name('bank-accounts.destroy');
            Route::post('payments/{payment}/verify', [PaymentController::class, 'verify'])->middleware(['perm:payments.verify', 'throttle:action'])->name('payments.verify');
            Route::put('payments/{payment}', [PaymentController::class, 'update'])->middleware(['perm:payments.manage', 'throttle:action'])->name('payments.update');

            Route::get('billings/{billing}/payments', [PaymentController::class, 'index'])
                ->middleware('perm:billings.view')->name('billings.payments.index');
            Route::post('billings/{billing}/payments', [PaymentController::class, 'store'])
                ->middleware('perm:payments.create')->name('billings.payments.store');

            // Notifikasi WhatsApp / Telegram (Phase 8)
            Route::post('billings/{billing}/remind', [NotificationController::class, 'remind'])
                ->middleware(['perm:notifications.remind', 'throttle:notify'])
                ->name('billings.remind');
            Route::get('notifications', [NotificationController::class, 'index'])
                ->middleware('perm:notifications.view')->name('notifications.index');
            Route::post('notifications/{notification}/resend', [NotificationController::class, 'resend'])
                ->middleware(['perm:notifications.manage', 'throttle:notify'])
                ->name('notifications.resend');

            // Pembayaran online (Duitku)
            Route::get('billings/{billing}/payment-link', [OnlinePaymentController::class, 'link'])
                ->middleware('perm:payments.online')->name('billings.payment-link');
            Route::get('online-payments', [OnlinePaymentController::class, 'index'])
                ->middleware('perm:payments.online')->name('online-payments.index');
            Route::post('online-payments/{onlinePayment}/check', [OnlinePaymentController::class, 'check'])
                ->middleware(['perm:payments.online', 'throttle:sensitive'])->name('online-payments.check');
            Route::put('online-payments/{onlinePayment}/fee', [OnlinePaymentController::class, 'updateFee'])
                ->middleware('perm:payments.online')->name('online-payments.fee');

            // Jaringan MikroTik / PPPoE (Phase 11)
            Route::prefix('network')->name('network.')->group(function () {
                // Monitoring client & router (hanya baca, untuk web monitoring / bot Telegram).
                Route::prefix('monitoring')->name('monitoring.')->middleware('perm:network.monitoring.view,network.view')->group(function () {
                    Route::get('summary', [NetworkMonitoringController::class, 'summary'])->name('summary');
                    Route::get('routers', [NetworkMonitoringController::class, 'routers'])->name('routers');
                    Route::get('groups', [NetworkMonitoringController::class, 'groups'])->name('groups');
                    Route::get('clients', [NetworkMonitoringController::class, 'clients'])->name('clients');
                    Route::get('events', [NetworkMonitoringController::class, 'events'])->name('events');
                });

                Route::get('dashboard', [NetworkRouterController::class, 'dashboard'])
                    ->middleware('perm:network.view')->name('dashboard');
                Route::get('routers', [NetworkRouterController::class, 'index'])
                    ->middleware('perm:network.view')->name('routers.index');
                Route::post('routers', [NetworkRouterController::class, 'store'])
                    ->middleware('perm:network.routers.manage')->name('routers.store');
                Route::get('routers/{router}', [NetworkRouterController::class, 'show'])
                    ->middleware('perm:network.view')->name('routers.show');
                Route::match(['put', 'patch'], 'routers/{router}', [NetworkRouterController::class, 'update'])
                    ->middleware('perm:network.routers.manage')->name('routers.update');
                Route::delete('routers/{router}', [NetworkRouterController::class, 'destroy'])
                    ->middleware('perm:network.routers.manage')->name('routers.destroy');
                Route::post('routers/{router}/test', [NetworkRouterController::class, 'test'])
                    ->middleware(['perm:network.routers.manage', 'throttle:sensitive'])->name('routers.test');
                Route::post('routers/{router}/sync', [NetworkRouterController::class, 'sync'])
                    ->middleware(['perm:network.mapping', 'throttle:sensitive'])->name('routers.sync');

                Route::get('mappings', [NetworkRouterController::class, 'mappings'])
                    ->middleware('perm:network.view')->name('mappings.index');
                Route::get('mapping-suggestions', [NetworkRouterController::class, 'mappingSuggestions'])
                    ->middleware('perm:network.mapping')->name('mapping-suggestions.index');
                Route::post('mapping-suggestions', [NetworkRouterController::class, 'applyMappingSuggestions'])
                    ->middleware(['perm:network.mapping', 'throttle:sensitive'])->name('mapping-suggestions.store');

                Route::get('actions', [NetworkActionController::class, 'index'])
                    ->middleware('perm:network.view')->name('actions.index');
                Route::post('actions', [NetworkActionController::class, 'store'])
                    ->middleware(['perm:network.actions.request', 'throttle:action'])->name('actions.store');
                Route::get('actions/{action}', [NetworkActionController::class, 'show'])
                    ->middleware('perm:network.view')->name('actions.show');
                Route::post('actions/{action}/approve', [NetworkActionController::class, 'approve'])
                    ->middleware('perm:network.actions.approve')->name('actions.approve');
                Route::post('actions/{action}/cancel', [NetworkActionController::class, 'cancel'])
                    ->middleware('perm:network.actions.approve')->name('actions.cancel');
                Route::post('actions/{action}/retry', [NetworkActionController::class, 'retry'])
                    ->middleware('perm:network.actions.approve')->name('actions.retry');

                Route::get('restore-candidates', [NetworkActionController::class, 'restoreCandidates'])
                    ->middleware('perm:network.actions.request')->name('restore-candidates');
                Route::post('restore-review', [NetworkActionController::class, 'processRestore'])
                    ->middleware('perm:network.actions.request')->name('restore-review');
            });

            Route::put('services/{service}/network-mapping', [NetworkRouterController::class, 'map'])
                ->middleware(['perm:network.mapping', 'throttle:action'])->name('services.network-mapping.update');
            Route::delete('services/{service}/network-mapping', [NetworkRouterController::class, 'unmap'])
                ->middleware('perm:network.mapping')->name('services.network-mapping.destroy');
            // Dedicated / mitra: monitoring IP client (ICMP / TCP), tanpa PPPoE.
            Route::put('services/{service}/ip-monitoring', [NetworkMonitoringController::class, 'configureIp'])
                ->middleware(['perm:network.mapping', 'throttle:action'])->name('services.ip-monitoring.update');

            // Deposit / saldo pelanggan
            Route::get('deposits', [FinanceController::class, 'deposits'])
                ->middleware('perm:deposits.view')->name('deposits.index');
            Route::post('deposits', [FinanceController::class, 'storeDeposit'])
                ->middleware(['perm:deposits.create', 'throttle:action'])->name('deposits.store');
            Route::get('deposits/{deposit}', [FinanceController::class, 'deposit'])
                ->middleware('perm:deposits.view')->name('deposits.show');
            Route::post('deposits/{deposit}/refund', [FinanceController::class, 'refund'])
                ->middleware(['perm:deposits.refund', 'throttle:action'])->name('deposits.refund');
            Route::post('billings/{billing}/allocate-deposit', [FinanceController::class, 'allocate'])
                ->middleware(['perm:deposits.allocate', 'throttle:action'])->name('billings.allocate-deposit');
            Route::post('customers/{customer}/deposit-topup', [FinanceController::class, 'topup'])
                ->middleware(['perm:deposits.create', 'perm:payments.online', 'throttle:sensitive'])->name('customers.deposit-topup');
            Route::get('customers/{customer}/balance', [FinanceController::class, 'balance'])
                ->withTrashed()->middleware('perm:deposits.view')->name('customers.balance');

            // Kompensasi
            Route::get('compensations', [FinanceController::class, 'compensations'])
                ->middleware('perm:compensations.view')->name('compensations.index');
            Route::post('compensations/preview', [FinanceController::class, 'previewCompensation'])
                ->middleware('perm:compensations.create')->name('compensations.preview');
            Route::post('compensations', [FinanceController::class, 'storeCompensation'])
                ->middleware(['perm:compensations.create', 'throttle:action'])->name('compensations.store');
            Route::get('compensations/{compensation}', [FinanceController::class, 'compensation'])
                ->middleware('perm:compensations.view')->name('compensations.show');
            Route::post('compensations/{compensation}/approve', [FinanceController::class, 'approveCompensation'])
                ->middleware('perm:compensations.approve')->name('compensations.approve');
            Route::post('compensations/{compensation}/cancel', [FinanceController::class, 'cancelCompensation'])
                ->middleware('perm:compensations.approve')->name('compensations.cancel');

            // Target penagihan
            Route::get('collection-targets', [FinanceController::class, 'collectionTarget'])
                ->middleware('perm:collection-target.view')->name('collection-targets.index');
            Route::put('collection-targets/defaults', [FinanceController::class, 'updateTargetDefaults'])
                ->middleware('perm:collection-target.manage')->name('collection-targets.defaults');
            Route::put('collection-targets/periods/{billingPeriod}', [FinanceController::class, 'updatePeriodTarget'])
                ->middleware('perm:collection-target.manage')->name('collection-targets.period');

            // Refund pelanggan (layanan diputus)
            Route::get('refunds', [FinanceController::class, 'refunds'])
                ->middleware('perm:deposits.view')->name('refunds.index');
            Route::post('refunds/{refund}/pay', [FinanceController::class, 'payRefund'])
                ->middleware(['perm:deposits.refund', 'throttle:action'])->name('refunds.pay');
            Route::post('refunds/{refund}/cancel', [FinanceController::class, 'cancelRefund'])
                ->middleware('perm:deposits.refund')->name('refunds.cancel');

            // Phase 12: admin akun portal pelanggan & permintaan ubah data.
            Route::get('portal-accounts', [PortalAdminController::class, 'index'])
                ->middleware('perm:portal.view')->name('portal-accounts.index');
            Route::get('portal-change-requests', [PortalAdminController::class, 'changeRequests'])
                ->middleware('perm:portal.view')->name('portal-change-requests.index');
            Route::middleware(['perm:portal.manage', 'throttle:action'])->group(function () {
                Route::post('customers/{customer}/portal-invite', [PortalAdminController::class, 'invite'])->name('portal-accounts.invite');
                Route::post('portal-accounts/{account}/reject', [PortalAdminController::class, 'reject'])->name('portal-accounts.reject');
                Route::post('portal-accounts/{account}/disable', [PortalAdminController::class, 'disable'])->name('portal-accounts.disable');
                Route::post('portal-accounts/{account}/enable', [PortalAdminController::class, 'enable'])->name('portal-accounts.enable');
                Route::post('portal-change-requests/{changeRequest}/approve', [PortalAdminController::class, 'approveChange'])->name('portal-change-requests.approve');
                Route::post('portal-change-requests/{changeRequest}/reject', [PortalAdminController::class, 'rejectChange'])->name('portal-change-requests.reject');
            });

            // Mitra reseller: satu paket sistem, invoice dihitung per mitra tiap bulan
            Route::middleware('perm:mitras.view')->group(function () {
                Route::get('mitras', [MitraController::class, 'index'])->name('mitras.index');
                Route::get('mitras/take-downs', [MitraController::class, 'takedowns'])->name('mitras.takedowns.index');
                Route::get('mitras/payment-confirmations', [MitraPortalController::class, 'index'])->name('mitras.confirmations.index');
                Route::get('mitras/payment-confirmations/{confirmation}/proof', [MitraPortalController::class, 'proof'])->name('mitras.confirmations.proof');
                Route::get('mitras/{service}/invoices/{billing}/comments', [MitraPortalController::class, 'comments'])->name('mitras.comments.index');
                Route::post('mitras/{service}/invoices/{billing}/comments', [MitraPortalController::class, 'storeComment'])
                    ->middleware('throttle:action')->name('mitras.comments.store');
                Route::get('mitras/{service}', [MitraController::class, 'show'])->name('mitras.show');
            });
            Route::middleware(['perm:mitras.manage', 'throttle:action'])->group(function () {
                Route::post('mitras', [MitraController::class, 'store'])->name('mitras.store');
                Route::put('mitras/{service}', [MitraController::class, 'update'])->name('mitras.update');
                Route::post('mitras/{service}/invoices/preview', [MitraController::class, 'preview'])->name('mitras.invoices.preview');
                Route::post('mitras/{service}/invoices', [MitraController::class, 'invoice'])->name('mitras.invoices.store');
                Route::put('mitras/{service}/invoices/{billing}', [MitraController::class, 'reviseInvoice'])->name('mitras.invoices.update');
                Route::post('mitras/{service}/invoices/{billing}/take-down', [MitraController::class, 'requestTakedown'])->name('mitras.invoices.takedown');
                Route::post('mitras/{service}/bandwidth', [MitraController::class, 'storeBandwidth'])->name('mitras.bandwidth.store');
                Route::post('mitras/{service}/bandwidth/carry-over', [MitraController::class, 'carryOverBandwidth'])->name('mitras.bandwidth.carry-over');
                Route::put('mitras/{service}/bandwidth/{change}', [MitraController::class, 'updateBandwidth'])->name('mitras.bandwidth.update');
                Route::delete('mitras/{service}/bandwidth/{change}', [MitraController::class, 'destroyBandwidth'])->name('mitras.bandwidth.destroy');
            });
            Route::middleware(['perm:mitras.view', 'perm:payments.create', 'throttle:action'])->group(function () {
                Route::post('mitras/payment-confirmations/{confirmation}/approve', [MitraPortalController::class, 'approve'])->name('mitras.confirmations.approve');
                Route::post('mitras/payment-confirmations/{confirmation}/reject', [MitraPortalController::class, 'reject'])->name('mitras.confirmations.reject');
            });
            Route::middleware(['perm:mitras.invoices.takedown', 'throttle:action'])->group(function () {
                Route::post('mitras/take-downs/{takedown}/approve', [MitraController::class, 'approveTakedown'])->name('mitras.takedowns.approve');
                Route::post('mitras/take-downs/{takedown}/reject', [MitraController::class, 'rejectTakedown'])->name('mitras.takedowns.reject');
            });

            // Revenue share / cashback mitra (terpisah dari invoice tagihan)
            Route::middleware('perm:revenue-shares.view')->group(function () {
                Route::get('revenue-shares', [RevenueShareController::class, 'index'])->name('revenue-shares.index');
                Route::get('revenue-shares/{revenueShare}', [RevenueShareController::class, 'show'])->name('revenue-shares.show');
            });
            Route::middleware(['perm:revenue-shares.manage', 'throttle:action'])->group(function () {
                Route::put('revenue-shares/{revenueShare}', [RevenueShareController::class, 'update'])->name('revenue-shares.update');
                Route::post('revenue-shares/{revenueShare}/pay', [RevenueShareController::class, 'pay'])->name('revenue-shares.pay');
                Route::post('revenue-shares/{revenueShare}/cancel', [RevenueShareController::class, 'cancel'])->name('revenue-shares.cancel');
            });

            // Ubah paket layanan (upgrade / downgrade)
            Route::get('services/{service}/package-changes', [PackageChangeController::class, 'index'])
                ->middleware('perm:services.view')->name('services.package-changes.index');
            Route::post('services/{service}/package-changes/preview', [PackageChangeController::class, 'preview'])
                ->middleware('perm:services.change-package')->name('services.package-changes.preview');
            Route::post('services/{service}/package-changes', [PackageChangeController::class, 'store'])
                ->middleware(['perm:services.change-package', 'throttle:action'])->name('services.package-changes.store');
            Route::post('package-changes/{change}/cancel', [PackageChangeController::class, 'cancel'])
                ->middleware('perm:services.change-package')->name('package-changes.cancel');

            // Pratinjau tagihan awal (prorata / bulan berikutnya)
            Route::post('first-billing/preview', [FinanceController::class, 'firstBillingPreview'])
                ->middleware('perm:services.create')->name('first-billing.preview');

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

            // ── APK Skytama (mobile/kolektif): penentu mode & izin cetak kwitansi ──
            Route::get('mobile/profile', [MobileController::class, 'profile'])->name('mobile.profile');
            Route::post('receipts/print', [MobileController::class, 'printReceipt'])->middleware('throttle:action')->name('receipts.print');
            Route::post('receipts/reprint-requests', [MobileController::class, 'reprintRequest'])->middleware('throttle:action')->name('receipts.reprint-requests.store');
            Route::get('mobile/notifications', [MobileController::class, 'notifications'])->name('mobile.notifications');
            Route::post('mobile/notifications/read', [MobileController::class, 'markNotificationsRead'])->name('mobile.notifications.read');

            // ── Loket kasir (APK mode kasir, wajib online) — sama dengan loket web ──
            Route::prefix('cashier')->name('cashier.')->group(function () {
                Route::middleware('perm:cashier.operate')->group(function () {
                    Route::get('customers', [ApiCashierController::class, 'customers'])->middleware('throttle:120,1')->name('customers');
                    Route::get('customers/{customer}', [ApiCashierController::class, 'customer'])->name('customer');
                    Route::post('payments', [ApiCashierController::class, 'pay'])->middleware('throttle:action')->name('pay');
                    Route::get('payments/{uuid}', [ApiCashierController::class, 'byUuid'])->name('payments.uuid');
                    Route::post('location', [ApiCashierController::class, 'location'])->middleware('throttle:120,1')->name('location');
                });
                Route::get('receipts/{receipt}', [ApiCashierController::class, 'receipt'])->middleware('perm:cashier.operate,cashier.report')->name('receipt');
                Route::get('report', [ApiCashierController::class, 'report'])->middleware('perm:cashier.operate,cashier.report')->name('report');
            });

            // ── Penagihan kolektif ──
            Route::prefix('collection')->name('collection.')->group(function () {
                $c = CollectionController::class;
                Route::middleware('perm:collection.tasks')->group(function () use ($c) {
                    Route::get('my/summary', [$c, 'mySummary'])->name('my.summary');
                    Route::get('my/tasks', [$c, 'myTasks'])->name('my.tasks');
                    Route::get('my/tasks/{assignment}', [$c, 'myTask'])->name('my.task');
                    Route::post('my/tasks/{assignment}/visits', [$c, 'storeVisit'])->middleware(['perm:collection.visit', 'throttle:action'])->name('my.visits');
                    Route::post('my/tasks/{assignment}/receipts', [$c, 'storeReceipt'])->middleware(['perm:collection.receive-payment', 'throttle:action'])->name('my.receipts');
                    Route::post('my/tasks/{assignment}/report', [$c, 'reportTask'])->middleware(['perm:collection.visit,collection.receive-payment', 'throttle:action'])->name('my.report');

                    // Offline-first (PWA / app petugas): unduhan, sinkron idempotent per client_uuid, status.
                    $s = CollectionSyncController::class;
                    Route::get('my/offline/snapshot', [$s, 'snapshot'])->name('my.offline.snapshot');
                    Route::post('my/offline/sync', [$s, 'store'])->middleware(['perm:collection.visit,collection.receive-payment', 'throttle:collection-sync'])->name('my.offline.sync');
                    Route::post('my/offline/items', [$s, 'items'])->middleware('throttle:collection-sync')->name('my.offline.items');
                    Route::post('my/offline/heartbeat', [$s, 'heartbeat'])->middleware('throttle:collection-sync')->name('my.offline.heartbeat');

                    // Sesi bertugas & lokasi berkala (APK). Lokasi hanya dicatat di dalam sesi bertugas.
                    $l = CollectionLocationController::class;
                    Route::post('my/duty/start', [$l, 'startDuty'])->middleware('throttle:collection-sync')->name('my.duty.start');
                    Route::post('my/duty/end', [$l, 'endDuty'])->middleware('throttle:collection-sync')->name('my.duty.end');
                    Route::post('my/locations', [$l, 'storePoints'])->middleware('throttle:collection-sync')->name('my.locations');
                });
                Route::get('locations', [CollectionLocationController::class, 'map'])->middleware('perm:collection.location')->name('locations.map');
                Route::get('sync/status', [CollectionSyncController::class, 'status'])->middleware('perm:collection.view,collection.approve-payment')->name('sync.status');
                Route::get('sync/conflicts', [CollectionSyncController::class, 'conflicts'])->middleware('perm:collection.view,collection.approve-payment')->name('sync.conflicts');
                Route::post('sync/conflicts/{item}/resolve', [CollectionSyncController::class, 'resolve'])->middleware(['perm:collection.approve-payment', 'throttle:action'])->name('sync.resolve');
                Route::get('assignments', [$c, 'assignments'])->middleware('perm:collection.view')->name('assignments.index');
                Route::post('assignments', [$c, 'assign'])->middleware(['perm:collection.assign,collection.reassign', 'throttle:action'])->name('assignments.assign');
                Route::post('periods/{billingPeriod}/generate', [$c, 'generate'])->middleware(['perm:collection.assign', 'throttle:action'])->name('assignments.generate');
                Route::get('villages', [$c, 'villages'])->middleware('perm:collection.view')->name('villages.index');
                Route::post('villages/pic', [$c, 'setVillagePic'])->middleware(['perm:collection.assign', 'throttle:action'])->name('villages.pic');
                Route::get('receipts', [$c, 'receipts'])->middleware('perm:collection.view,collection.approve-payment')->name('receipts.index');
                Route::post('receipts/{receipt}/approve', [$c, 'approveReceipt'])->middleware(['perm:collection.approve-payment', 'throttle:action'])->name('receipts.approve');
                Route::post('receipts/{receipt}/reject', [$c, 'rejectReceipt'])->middleware(['perm:collection.approve-payment', 'throttle:action'])->name('receipts.reject');
                Route::get('report', [$c, 'report'])->middleware('perm:collection.report')->name('report');
            });

        });

    });
