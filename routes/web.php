<?php

use App\Http\Controllers\Api\V1\FinanceController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BillingCorrectionController;
use App\Http\Controllers\BillingPeriodController;
use App\Http\Controllers\BillingTakedownRequestController;
use App\Http\Controllers\CashHandoverController;
use App\Http\Controllers\CashierController;
use App\Http\Controllers\CashierOfficeController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\Collection\OfflineAppController;
use App\Http\Controllers\CollectionTargetController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\CompanyBankAccountController;
use App\Http\Controllers\CompensationController;
use App\Http\Controllers\ConfigurationController;
use App\Http\Controllers\CustomerAliasController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerImportController;
use App\Http\Controllers\CustomerPortalController;
use App\Http\Controllers\CustomerServiceController;
use App\Http\Controllers\DedicatedMonitorController;
use App\Http\Controllers\DepositController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\KolektifAppController;
use App\Http\Controllers\LiveController;
use App\Http\Controllers\ManualBillingController;
use App\Http\Controllers\MitraController;
use App\Http\Controllers\MitraPaymentConfirmationController;
use App\Http\Controllers\MitraPortalController;
use App\Http\Controllers\MoneyProofController;
use App\Http\Controllers\NetRevenueController;
use App\Http\Controllers\NetworkActionController;
use App\Http\Controllers\NetworkMonitoringController;
use App\Http\Controllers\NetworkRouterController;
use App\Http\Controllers\NotificationCenterController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnlinePaymentController;
use App\Http\Controllers\OpeningBalanceController;
use App\Http\Controllers\PayController;
use App\Http\Controllers\PaymentAdminController;
use App\Http\Controllers\PaymentCancellationController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentMatrixController;
use App\Http\Controllers\PaymentReceiptController;
use App\Http\Controllers\Portal\AuthController as PortalAuthController;
use App\Http\Controllers\Portal\PortalController;
use App\Http\Controllers\PppoeMappingController;
use App\Http\Controllers\PppoeMatchController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReceiptDesignController;
use App\Http\Controllers\ReceiptReprintController;
use App\Http\Controllers\RevenueShareController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\ServerHealthController;
use App\Http\Controllers\ServiceCatalogController;
use App\Http\Controllers\ServicePackageController;
use App\Http\Controllers\ServiceRefundController;
use App\Http\Controllers\System\ApiClientController;
use App\Http\Controllers\System\IntegrationController;
use App\Http\Controllers\ThemeController;
use App\Http\Controllers\UserAccessController;
use App\Http\Controllers\UserGuideController;
use App\Http\Middleware\PrivateNoStore;
use App\Services\Discussion\CommentSubjects;
use App\Support\Integrations;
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
Route::middleware('throttle:public-pay')->prefix('bayar/{billing:invoice_number}')->name('pay.')->group(function () {
    Route::get('/', [PayController::class, 'show'])->middleware('signed')->name('show');
    Route::post('checkout', [PayController::class, 'checkout'])->middleware(['signed', 'throttle:sensitive'])->name('checkout');
    // Signature dicek di controller (Duitku menambah parameter merchantOrderId, resultCode, reference).
    Route::get('selesai', [PayController::class, 'finish'])->name('return');
});

// PWA petugas kolektif: service worker & manifest tanpa login (tidak berisi data; shell & data tetap butuh login).
Route::get('kolektif/app/sw.js', [OfflineAppController::class, 'serviceWorker'])->name('collection.app.sw');
Route::get('kolektif/app/manifest.webmanifest', [OfflineAppController::class, 'manifest'])->name('collection.app.manifest');
// APK Skytama Kolektif terbaru (diunggah admin di Konfigurasi → Aplikasi Kolektif). Tanpa login: petugas
// dengan APK lama ditolak server sehingga perlu mengunduh dari sini; APK tetap butuh login akun Gudang.
Route::get('unduh/kolektif', [KolektifAppController::class, 'download'])
    ->middleware('throttle:public-api')->name('kolektif.download');

// Kembali dari Duitku setelah isi saldo deposit (signature dicek di controller).
Route::get('bayar/saldo/{order}/selesai', [PayController::class, 'topupFinish'])
    ->middleware('throttle:public-pay')->name('pay.topup.return');

// ── Phase 12: Portal pelanggan (guard `customer`, terpisah dari admin) ──
Route::prefix('portal')->name('portal.')->group(function () {
    Route::get('login', [PortalAuthController::class, 'showLogin'])->name('login');
    Route::post('login', [PortalAuthController::class, 'login'])->middleware('throttle:portal-auth')->name('login.store');
    Route::post('logout', [PortalAuthController::class, 'logout'])->name('logout');

    Route::get('aktivasi', [PortalAuthController::class, 'showRequest'])->name('request');
    Route::post('aktivasi', [PortalAuthController::class, 'storeRequest'])->middleware('throttle:portal-request')->name('request.store');
    Route::get('aktivasi/{token}', [PortalAuthController::class, 'showActivate'])->middleware('throttle:portal-auth')->name('activate');
    Route::post('aktivasi/{token}', [PortalAuthController::class, 'activate'])->middleware('throttle:portal-auth')->name('activate.store');

    Route::get('lupa-password', [PortalAuthController::class, 'showForgot'])->name('password.request');
    Route::post('lupa-password', [PortalAuthController::class, 'forgot'])->middleware('throttle:portal-request')->name('password.email');
    Route::get('reset-password/{token}', [PortalAuthController::class, 'showReset'])->middleware('throttle:portal-auth')->name('password.reset');
    Route::post('reset-password/{token}', [PortalAuthController::class, 'reset'])->middleware('throttle:portal-auth')->name('password.update');

    Route::middleware(['portal.auth', 'throttle:portal'])->group(function () {
        Route::get('/', [PortalController::class, 'dashboard'])->name('dashboard');
        Route::get('layanan', [PortalController::class, 'service'])->name('service');
        Route::get('tagihan', [PortalController::class, 'billings'])->name('billings.index');
        Route::get('tagihan/{invoice}', [PortalController::class, 'billing'])->name('billings.show');
        Route::get('tagihan/{invoice}/invoice', [PortalController::class, 'invoice'])->name('billings.invoice');
        Route::post('tagihan/{invoice}/bayar', [PortalController::class, 'pay'])->middleware('throttle:portal-sensitive')->name('billings.pay');
        Route::post('saldo/isi', [PortalController::class, 'topup'])->middleware('throttle:portal-sensitive')->name('topup');
        Route::get('transaksi/kembali', [PortalController::class, 'transactionReturn'])->name('transactions.return');
        Route::get('transaksi/{order}', [PortalController::class, 'transaction'])->name('transactions.show');
        Route::get('transaksi/{order}/status', [PortalController::class, 'transactionStatus'])->middleware('throttle:portal-status')->name('transactions.status');
        Route::get('pembayaran', [PortalController::class, 'payments'])->name('payments');
        Route::get('profil', [PortalController::class, 'profile'])->name('profile');
        Route::put('profil/email', [PortalController::class, 'updateEmail'])->name('profile.email');
        Route::put('profil/password', [PortalController::class, 'updatePassword'])->middleware('throttle:portal-sensitive')->name('profile.password');
        Route::post('profil/permintaan', [PortalController::class, 'submitChange'])->middleware('throttle:portal-sensitive')->name('profile.change');
        Route::post('profil/permintaan/{changeRequest}/batal', [PortalController::class, 'cancelChange'])->name('profile.change.cancel');
    });
});

Route::middleware('auth')->group(function () {
    // Data profil tersimpan di Gudang: biodata, ID Telegram & foto diteruskan lewat API Gudang,
    // password lewat PasswordController. Tetap dapat dibuka walau belum punya role.
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->middleware('throttle:action')->name('profile.update');
    Route::post('/profile/photo', [ProfileController::class, 'updatePhoto'])->middleware('throttle:action')->name('profile.photo');

    // Tema tampilan milik pengguna sendiri (semua akun, termasuk akun mitra).
    Route::put('/theme', [ThemeController::class, 'update'])->middleware('throttle:theme')->name('theme.update');

    // Akun Gudang ber-role "mitra": halaman mitranya sendiri (tanpa role Billing).
    Route::get('akun-mitra', [MitraPortalController::class, 'index'])->name('mitra-portal.index');
    Route::prefix('akun-mitra')->name('mitra-portal.')->group(function () {
        Route::get('tagihan', [MitraPortalController::class, 'billings'])->name('billings.index');
        Route::get('invoices/{billing}', [MitraPortalController::class, 'invoice'])->name('invoice');
        Route::get('tagihan/{billing}', [MitraPortalController::class, 'billing'])->name('billings.show');
        Route::post('tagihan/{billing}/konfirmasi-bayar', [MitraPortalController::class, 'storeConfirmation'])
            ->middleware('throttle:action')->name('confirmations.store');
        Route::post('konfirmasi-bayar/{confirmation}/batal', [MitraPortalController::class, 'cancelConfirmation'])
            ->middleware('throttle:action')->name('confirmations.cancel');
        Route::get('konfirmasi-bayar/{confirmation}/bukti', [MitraPortalController::class, 'proof'])->name('confirmations.proof');
        Route::get('diskusi', [MitraPortalController::class, 'discussions'])->name('discussions');
        Route::get('cashback', [MitraPortalController::class, 'shares'])->name('shares');
        Route::get('panduan', [MitraPortalController::class, 'guide'])->name('guide');
    });
});

// Rute bersama staf & akun mitra: diskusi tagihan (mitra hanya invoice miliknya, dicek
// CommentSubjects), Notification Center milik sendiri, dan badge live.
Route::middleware(['auth', 'billing.access:mitra'])->group(function () {
    // Pemantauan langsung: badge menu & toast (dipanggil berkala oleh assets/js/live.js).
    Route::get('live/summary', [LiveController::class, 'summary'])->name('live.summary');

    // Pencarian menyeluruh di bar atas; isinya disaring per permission di GlobalSearchService.
    Route::get('cari', GlobalSearchController::class)->middleware('throttle:search')->name('search');

    // Diskusi: komentar + @mention pada tagihan, pembayaran, setoran, penugasan, kunjungan.
    // Hak akses = hak melihat objeknya (dicek di CommentController / CommentSubjects).
    Route::prefix('komentar')->name('comments.')->group(function () {
        Route::delete('hapus/{comment}', [CommentController::class, 'destroy'])->middleware('throttle:action')->name('destroy');
        Route::whereIn('type', array_keys(CommentSubjects::TYPES))->whereNumber('id')->group(function () {
            Route::get('{type}/{id}', [CommentController::class, 'show'])->name('show');
            Route::post('{type}/{id}', [CommentController::class, 'store'])->middleware('throttle:action')->name('store');
            Route::get('{type}/{id}/pengguna', [CommentController::class, 'mentionable'])->middleware('throttle:120,1')->name('mentionable');
        });
    });

    // Notification Center: kotak masuk notifikasi milik user sendiri (tanpa permission khusus;
    // kepemilikan dicek di service, id milik user lain → 404).
    Route::prefix('pusat-notifikasi')->name('inbox.')->group(function () {
        Route::get('/', [NotificationCenterController::class, 'index'])->name('index');
        Route::get('lonceng', [NotificationCenterController::class, 'dropdown'])->middleware('throttle:120,1')->name('dropdown');
        Route::post('baca-semua', [NotificationCenterController::class, 'readAll'])->middleware('throttle:action')->name('read-all');
        Route::whereNumber('notification')->group(function () {
            Route::get('{notification}/buka', [NotificationCenterController::class, 'open'])->name('open');
            Route::middleware('throttle:action')->group(function () {
                Route::post('{notification}/baca', [NotificationCenterController::class, 'read'])->name('read');
                Route::post('{notification}/belum-dibaca', [NotificationCenterController::class, 'unread'])->name('unread');
                Route::post('{notification}/arsip', [NotificationCenterController::class, 'archive'])->name('archive');
                Route::post('{notification}/pulihkan', [NotificationCenterController::class, 'restore'])->name('restore');
            });
        });
    });
});

Route::middleware(['auth', 'billing.access'])->group(function () {
    Route::get('/dashboard', fn () => redirect()->route('billings.dashboard'))
        ->name('dashboard');

    Route::get('billings/dashboard', [BillingController::class, 'dashboard'])
        ->name('billings.dashboard');

    // Kasir loket (tunai): layani pelanggan, kwitansi 58mm, laporan kas harian.
    Route::middleware('perm:cashier.operate')->prefix('kasir')->name('cashier.')->group(function () {
        Route::get('/', [CashierController::class, 'index'])->name('index');
        Route::get('pelanggan', [CashierController::class, 'customers'])->middleware('throttle:120,1')->name('customers');
        Route::post('bayar', [CashierController::class, 'store'])->middleware('throttle:action')->name('store');
    });
    Route::get('kasir/laporan', [CashierController::class, 'report'])->middleware('perm:cashier.operate,cashier.report')->name('cashier.report');
    Route::get('kasir/kwitansi/{receipt}', [CashierController::class, 'receipt'])
        ->middleware('perm:cashier.operate,cashier.report,payments.view,billings.view')->name('cashier.receipt');
    // Kwitansi 58mm untuk pembayaran yang dicatat admin.
    Route::get('payments/{payment}/kwitansi', [PaymentReceiptController::class, 'show'])
        ->middleware('perm:billings.view,payments.view,cashier.report')->name('payments.receipt');
    // Pintasan dari daftar tagihan: kwitansi pembayaran terakhir tagihan tersebut.
    Route::get('billings/{billing}/kwitansi', [PaymentReceiptController::class, 'latest'])
        ->middleware('perm:billings.view,payments.view,cashier.report')->name('billings.receipt');
    // Cetak ulang di luar batas (lebih dari 3x / lewat hari transaksi) → persetujuan admin.
    Route::post('kwitansi/cetak-ulang/minta', [ReceiptReprintController::class, 'store'])
        ->middleware('throttle:action')->name('receipts.reprint-requests.store');
    Route::middleware('perm:receipts.reprint')->prefix('kwitansi/cetak-ulang')->name('receipts.reprint-requests.')->group(function () {
        Route::get('/', [ReceiptReprintController::class, 'index'])->name('index');
        Route::post('{reprintRequest}/setujui', [ReceiptReprintController::class, 'approve'])->name('approve');
        Route::post('{reprintRequest}/tolak', [ReceiptReprintController::class, 'reject'])->name('reject');
    });

    // Pesan privat 1-on-1 (hanya dua peserta yang bisa membaca; polling, tanpa WebSocket).
    // PrivateNoStore: tidak di-cache browser/proxy (aman di komputer bersama), tanpa Referer.
    Route::prefix('pesan')->name('chat.')->middleware(PrivateNoStore::class)->group(function () {
        Route::get('/', [ChatController::class, 'index'])->name('index');
        Route::get('cari-pengguna', [ChatController::class, 'users'])->middleware('throttle:120,1')->name('users');
        Route::post('mulai/{user}', [ChatController::class, 'start'])->whereNumber('user')->middleware('throttle:action')->name('start');
        Route::whereNumber('conversation')->group(function () {
            Route::get('{conversation}', [ChatController::class, 'show'])->name('show');
            Route::get('{conversation}/baru', [ChatController::class, 'poll'])->middleware('throttle:240,1')->name('poll');
            Route::post('{conversation}', [ChatController::class, 'send'])->middleware('throttle:60,1')->name('send');
            Route::get('{conversation}/gambar/{message}', [ChatController::class, 'image'])->whereNumber('message')->name('image');
            Route::get('{conversation}/suara/{message}', [ChatController::class, 'voice'])->whereNumber('message')->name('voice');
        });
    });

    // Panduan penggunaan sesuai role / permission user.
    Route::get('panduan', [UserGuideController::class, 'index'])->name('guide.index');
    Route::get('panduan/cari', [UserGuideController::class, 'search'])->middleware('throttle:guide')->name('guide.search');
    Route::get('panduan/indeks', [UserGuideController::class, 'searchIndex'])->middleware('throttle:guide')->name('guide.search-index');
    Route::get('panduan/{guide}', [UserGuideController::class, 'show'])->name('guide.show');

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

        // Import customer dari Excel (didefinisikan sebelum customers/{customer}).
        Route::get('customers/import', [CustomerImportController::class, 'create'])->name('customers.import');
        Route::get('customers/import/template', [CustomerImportController::class, 'template'])->name('customers.import.template');
        Route::post('customers/import/preview', [CustomerImportController::class, 'preview'])
            ->middleware('throttle:action')->name('customers.import.preview');
        Route::post('customers/import', [CustomerImportController::class, 'store'])
            ->middleware('throttle:sensitive')->name('customers.import.store');
    });

    Route::middleware('perm:customers.update')->group(function () {
        // Isi nama alias (nama yang dikenal di lapangan) banyak pelanggan dari Excel.
        Route::get('customers/alias', [CustomerAliasController::class, 'create'])->name('customers.alias');
        Route::get('customers/alias/template', [CustomerAliasController::class, 'template'])->name('customers.alias.template');
        Route::post('customers/alias/preview', [CustomerAliasController::class, 'preview'])
            ->middleware('throttle:action')->name('customers.alias.preview');
        Route::post('customers/alias', [CustomerAliasController::class, 'store'])
            ->middleware('throttle:sensitive')->name('customers.alias.store');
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

    // Refund pelanggan (layanan diputus)
    Route::get('refunds', [ServiceRefundController::class, 'index'])->middleware('perm:deposits.view')->name('refunds.index');
    Route::post('refunds/{refund}/pay', [ServiceRefundController::class, 'pay'])->middleware(['perm:deposits.refund', 'throttle:action'])->name('refunds.pay');
    Route::post('refunds/{refund}/cancel', [ServiceRefundController::class, 'cancel'])->middleware('perm:deposits.refund')->name('refunds.cancel');

    Route::middleware('perm:services.change-package')->group(function () {
        Route::get('customers/{customer}/services/{service}/change-package', [CustomerServiceController::class, 'changePackage'])
            ->scopeBindings()->name('customers.services.change-package');
        Route::post('customers/{customer}/services/{service}/change-package/preview', [CustomerServiceController::class, 'previewPackageChange'])
            ->scopeBindings()->name('customers.services.change-package.preview');
        Route::post('customers/{customer}/services/{service}/change-package', [CustomerServiceController::class, 'storePackageChange'])
            ->scopeBindings()->middleware('throttle:action')->name('customers.services.change-package.store');
        Route::post('customers/{customer}/services/{service}/package-changes/{change}/cancel', [CustomerServiceController::class, 'cancelPackageChange'])
            ->name('customers.services.package-changes.cancel');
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

    // ── Saldo awal (migrasi piutang dari pembukuan lama) ──────────────────
    Route::middleware('perm:billing.opening-balance')->prefix('opening-balances')->name('opening-balances.')->group(function () {
        Route::get('/', [OpeningBalanceController::class, 'index'])->name('index');
        Route::get('template', [OpeningBalanceController::class, 'template'])->name('template');
        Route::post('preview', [OpeningBalanceController::class, 'preview'])->middleware('throttle:action')->name('preview');
        Route::post('/', [OpeningBalanceController::class, 'store'])->middleware('throttle:sensitive')->name('store');
        Route::get('{openingBalance}', [OpeningBalanceController::class, 'show'])->name('show');
        Route::post('{openingBalance}/revert', [OpeningBalanceController::class, 'revert'])->middleware('throttle:sensitive')->name('revert');
    });

    // ── Laporan ───────────────────────────────────────────────────────────
    Route::middleware('perm:reports.view')->group(function () {
        Route::get('billings/report', [BillingController::class, 'report'])->name('billings.report');
        Route::get('billings/receivable-aging', [BillingController::class, 'receivableAging'])->name('billings.receivable-aging');
        Route::get('billings/receivables', [BillingController::class, 'receivables'])->name('billings.receivables');
    });
    // Rekap bayar tahunan (pelanggan × bulan). Petugas kolektif hanya melihat pelanggan tugasnya.
    Route::middleware('perm:reports.view,collection.view,collection.report,collection.tasks')->group(function () {
        Route::get('billings/payment-matrix', [PaymentMatrixController::class, 'index'])->name('billings.payment-matrix');
        Route::get('billings/payment-matrix/export', [PaymentMatrixController::class, 'export'])
            ->middleware('throttle:action')->name('billings.payment-matrix.export');
    });
    // Uang yang benar-benar diterima per desa (sumber sama dengan web finance).
    Route::get('laporan/pendapatan-bersih', NetRevenueController::class)->middleware('perm:payments.reconcile')->name('reports.net-revenue');
    Route::get('payments/report', [BillingController::class, 'paymentReport'])->middleware('perm:payments.view,reports.view')->name('payments.report');

    // Verifikasi, ubah info & rekonsiliasi pembayaran (tidak mengubah nominal / status tagihan).
    Route::post('payments/{payment}/verify', [PaymentAdminController::class, 'verify'])->middleware(['perm:payments.verify', 'throttle:action'])->name('payments.verify');
    Route::post('payments/{payment}/unverify', [PaymentAdminController::class, 'unverify'])->middleware(['perm:payments.verify', 'throttle:action'])->name('payments.unverify');
    Route::post('payments/verify-bulk', [PaymentAdminController::class, 'bulkVerify'])->middleware(['perm:payments.reconcile', 'throttle:action'])->name('payments.verify-bulk');
    // Terima Tunai: admin mencentang tunai yang diserahkan; operator / kasir hanya melihat miliknya (dicek di service).
    Route::middleware('perm:payments.verify,payments.create,deposits.create,collection.approve-payment,cashier.operate')->group(function () {
        Route::get('terima-tunai', [CashHandoverController::class, 'index'])->name('cash-handover.index');
        Route::post('terima-tunai', [CashHandoverController::class, 'receive'])->middleware('throttle:action')->name('cash-handover.receive');
        Route::post('terima-tunai/batal', [CashHandoverController::class, 'undo'])->middleware('throttle:action')->name('cash-handover.undo');
    });
    // Bukti uang masuk / keluar (disk privat); izin per jenis dicek di controller.
    Route::get('money-proof/{id}', MoneyProofController::class)->where('id', '[a-z-]+-\d+')->name('money-proof');
    Route::get('payments/{payment}/edit', [PaymentAdminController::class, 'edit'])->middleware('perm:payments.manage')->name('payments.edit');
    // Pembatalan transaksi salah catat: pelanggan biasa langsung oleh admin (payments.manage), mitra disetujui superadmin / owner.
    Route::get('pembatalan-pembayaran', [PaymentCancellationController::class, 'index'])
        ->middleware('perm:payments.manage,payments.cancel-approve')->name('payment-cancellations.index');
    Route::middleware(['perm:payments.manage,payments.cancel-approve'])->group(function () {
        Route::get('payments/{payment}/batalkan', [PaymentCancellationController::class, 'create'])->name('payments.cancel');
        Route::post('payments/{payment}/batalkan', [PaymentCancellationController::class, 'store'])->middleware('throttle:action')->name('payments.cancel.store');
        Route::get('pembatalan/{jenis}/{id}', [PaymentCancellationController::class, 'createFor'])
            ->whereIn('jenis', array_keys(PaymentCancellationController::SLUGS))->whereNumber('id')->name('cancellations.create');
        Route::post('pembatalan/{jenis}/{id}', [PaymentCancellationController::class, 'storeFor'])
            ->whereIn('jenis', array_keys(PaymentCancellationController::SLUGS))->whereNumber('id')->middleware('throttle:action')->name('cancellations.store');
    });
    Route::middleware(['perm:payments.manage,payments.cancel-approve', 'throttle:action'])->group(function () { // per transaksi dicek canDecide
        Route::post('pembatalan-pembayaran/{cancellation}/setujui', [PaymentCancellationController::class, 'approve'])->name('payment-cancellations.approve');
        Route::post('pembatalan-pembayaran/{cancellation}/tolak', [PaymentCancellationController::class, 'reject'])->name('payment-cancellations.reject');
    });
    Route::put('payments/{payment}', [PaymentAdminController::class, 'update'])->middleware(['perm:payments.manage', 'throttle:action'])->name('payments.update');

    // Rekening perusahaan (rekening tujuan transfer) — dipilih saat catat pembayaran transfer.
    Route::resource('bank-accounts', CompanyBankAccountController::class)
        ->except(['show'])->middleware('perm:bank-accounts.manage');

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
            ->middleware('throttle:sensitive')->name('online-payments.check');
        Route::put('online-payments/{onlinePayment}/fee', [OnlinePaymentController::class, 'updateFee'])->name('online-payments.fee');
    });

    // ── Tagihan ───────────────────────────────────────────────────────────
    Route::middleware('perm:billings.view')->group(function () {
        Route::get('billings', [BillingController::class, 'index'])->name('billings.index');
        Route::get('billings/{billing}/invoice', [BillingController::class, 'invoice'])->name('billings.invoice');
        Route::get('billings/{billing}', [BillingController::class, 'show'])->name('billings.show');
    });

    // Pratinjau tagihan awal di form tambah layanan.
    Route::post('services/first-billing-preview', [FinanceController::class, 'firstBillingPreview'])
        ->middleware('perm:services.create')->name('first-billing.preview');

    // ── Deposit / saldo pelanggan ─────────────────────────────────────────
    Route::middleware('perm:deposits.create')->group(function () {
        Route::get('deposits/create', [DepositController::class, 'create'])->name('deposits.create');
        Route::post('deposits', [DepositController::class, 'store'])->middleware('throttle:action')->name('deposits.store');
    });
    Route::middleware('perm:deposits.view')->group(function () {
        Route::get('deposits', [DepositController::class, 'index'])->name('deposits.index');
        Route::get('deposits/{deposit}', [DepositController::class, 'show'])->name('deposits.show');
        Route::get('customers/{customer}/deposits', [DepositController::class, 'customer'])
            ->withTrashed()->name('customers.deposits');
    });
    Route::post('deposits/{deposit}/refund', [DepositController::class, 'refund'])
        ->middleware(['perm:deposits.refund', 'throttle:action'])->name('deposits.refund');
    // Isi saldo lewat Duitku: butuh izin catat deposit & pembayaran online.
    Route::post('customers/{customer}/deposit-topup', [DepositController::class, 'topup'])
        ->middleware(['perm:deposits.create', 'perm:payments.online', 'throttle:sensitive'])->name('customers.deposit-topup');
    Route::post('billings/{billing}/allocate-deposit', [DepositController::class, 'allocate'])
        ->middleware(['perm:deposits.allocate', 'throttle:action'])->name('billings.allocate-deposit');

    // ── Kompensasi pelanggan ──────────────────────────────────────────────
    Route::middleware('perm:compensations.create')->group(function () {
        Route::get('compensations/create', [CompensationController::class, 'create'])->name('compensations.create');
        Route::post('compensations/preview', [CompensationController::class, 'preview'])->name('compensations.preview');
        Route::post('compensations', [CompensationController::class, 'store'])->middleware('throttle:action')->name('compensations.store');
    });
    Route::middleware('perm:compensations.view')->group(function () {
        Route::get('compensations', [CompensationController::class, 'index'])->name('compensations.index');
        Route::get('compensations/{compensation}', [CompensationController::class, 'show'])->name('compensations.show');
    });
    Route::middleware('perm:compensations.approve')->group(function () {
        Route::post('compensations/{compensation}/approve', [CompensationController::class, 'approve'])->name('compensations.approve');
        Route::post('compensations/{compensation}/cancel', [CompensationController::class, 'cancel'])->name('compensations.cancel');
    });

    // ── Mitra reseller: menu sendiri, invoice dihitung per mitra tiap bulan ───
    Route::middleware('perm:mitras.view')->group(function () {
        Route::get('mitras', [MitraController::class, 'index'])->name('mitras.index');
    });
    Route::middleware('perm:mitras.manage')->group(function () {
        Route::get('mitras/create', [MitraController::class, 'create'])->name('mitras.create');
        Route::get('mitras/{service}/edit', [MitraController::class, 'edit'])->name('mitras.edit');
        Route::get('mitras/{service}/invoices/preview', [MitraController::class, 'preview'])->name('mitras.invoices.preview');
    });
    Route::middleware(['perm:mitras.manage', 'throttle:action'])->group(function () {
        Route::post('mitras', [MitraController::class, 'store'])->name('mitras.store');
        Route::put('mitras/{service}', [MitraController::class, 'update'])->name('mitras.update');
        Route::post('mitras/{service}/invoices', [MitraController::class, 'invoice'])->name('mitras.invoices.store');
        Route::put('mitras/{service}/invoices/{billing}', [MitraController::class, 'reviseInvoice'])->name('mitras.invoices.update');
        Route::post('mitras/{service}/invoices/{billing}/take-down', [MitraController::class, 'requestTakedown'])->name('mitras.invoices.takedown');
        Route::post('mitras/{service}/bandwidth', [MitraController::class, 'storeBandwidth'])->name('mitras.bandwidth.store');
        Route::post('mitras/{service}/bandwidth/lanjutkan', [MitraController::class, 'carryOverBandwidth'])->name('mitras.bandwidth.carry-over');
        Route::put('mitras/{service}/bandwidth/{change}', [MitraController::class, 'updateBandwidth'])->name('mitras.bandwidth.update');
        Route::delete('mitras/{service}/bandwidth/{change}', [MitraController::class, 'destroyBandwidth'])->name('mitras.bandwidth.destroy');
    });
    Route::middleware(['perm:mitras.invoices.takedown', 'throttle:action'])->group(function () {
        Route::post('mitras/take-down/{takedown}/setujui', [MitraController::class, 'approveTakedown'])->name('mitras.takedowns.approve');
        Route::post('mitras/take-down/{takedown}/tolak', [MitraController::class, 'rejectTakedown'])->name('mitras.takedowns.reject');
    });
    // Konfirmasi pembayaran manual dari portal mitra: lihat bukti (mitras.view), terima / tolak (payments.create).
    Route::get('mitras/konfirmasi-bayar/{confirmation}/bukti', [MitraPaymentConfirmationController::class, 'proof'])
        ->middleware('perm:mitras.view')->name('mitras.confirmations.proof');
    Route::middleware(['perm:mitras.view', 'perm:payments.create', 'throttle:action'])->group(function () {
        Route::post('mitras/konfirmasi-bayar/{confirmation}/terima', [MitraPaymentConfirmationController::class, 'approve'])->name('mitras.confirmations.approve');
        Route::post('mitras/konfirmasi-bayar/{confirmation}/tolak', [MitraPaymentConfirmationController::class, 'reject'])->name('mitras.confirmations.reject');
    });
    Route::get('mitras/{service}', [MitraController::class, 'show'])->middleware('perm:mitras.view')->name('mitras.show');

    // ── Revenue share / cashback mitra (terpisah dari invoice tagihan) ───
    Route::middleware('perm:revenue-shares.view')->group(function () {
        Route::get('revenue-shares', [RevenueShareController::class, 'index'])->name('revenue-shares.index');
        Route::get('revenue-shares/{revenueShare}', [RevenueShareController::class, 'show'])->name('revenue-shares.show');
        Route::get('revenue-shares/{revenueShare}/document', [RevenueShareController::class, 'document'])->name('revenue-shares.document');
    });
    Route::middleware(['perm:revenue-shares.manage', 'throttle:action'])->group(function () {
        Route::put('revenue-shares/{revenueShare}', [RevenueShareController::class, 'update'])->name('revenue-shares.update');
        Route::post('revenue-shares/{revenueShare}/pay', [RevenueShareController::class, 'pay'])->name('revenue-shares.pay');
        Route::post('revenue-shares/{revenueShare}/cancel', [RevenueShareController::class, 'cancel'])->name('revenue-shares.cancel');
    });

    // Tagihan manual masa migrasi: admin mengajukan per pelanggan, superadmin / owner menyetujui dan mengatur batas waktunya.
    Route::middleware('perm:billings.manual-request,billings.manual-approve')->prefix('tagihan-manual')->name('manual-billings.')->group(function () {
        Route::get('/', [ManualBillingController::class, 'index'])->name('index');
        Route::get('pelanggan/{customer}', [ManualBillingController::class, 'customer'])->name('customer');
        Route::post('pelanggan/{customer}', [ManualBillingController::class, 'store'])->middleware('throttle:action')->name('store');
    });
    Route::middleware(['perm:billings.manual-approve', 'throttle:action'])->prefix('tagihan-manual')->name('manual-billings.')->group(function () {
        Route::put('batas-waktu', [ManualBillingController::class, 'settings'])->name('settings');
        Route::post('{manualBilling}/setujui', [ManualBillingController::class, 'approve'])->name('approve');
        Route::post('{manualBilling}/tolak', [ManualBillingController::class, 'reject'])->name('reject');
    });

    // Take down & koreksi tagihan pelanggan biasa yang salah input layanan. Admin (billings.takedown) langsung dijalankan;
    // operator (billings.takedown-request) mengajukan lewat form yang sama dan menunggu persetujuan admin.
    Route::middleware('perm:billings.takedown,billings.takedown-request')->group(function () {
        Route::get('take-down-tagihan', [BillingTakedownRequestController::class, 'index'])->name('billing-takedowns.index');
        Route::get('billings/{billing}/koreksi', [BillingCorrectionController::class, 'create'])->name('billings.correction');
        Route::post('billings/{billing}/koreksi/pratinjau', [BillingCorrectionController::class, 'preview'])->name('billings.correction.preview');
        Route::post('billings/{billing}/koreksi', [BillingCorrectionController::class, 'store'])->middleware('throttle:action')->name('billings.correction.store');
    });
    Route::middleware(['perm:billings.takedown', 'throttle:action'])->group(function () {
        Route::post('take-down-tagihan/{takedown}/setujui', [BillingTakedownRequestController::class, 'approve'])->name('billing-takedowns.approve');
        Route::post('take-down-tagihan/{takedown}/tolak', [BillingTakedownRequestController::class, 'reject'])->name('billing-takedowns.reject');
    });

    // ── Target penagihan ──────────────────────────────────────────────────
    Route::get('collection-targets', [CollectionTargetController::class, 'index'])
        ->middleware('perm:collection-target.view')->name('collection-targets.index');
    Route::middleware('perm:collection-target.manage')->group(function () {
        Route::put('collection-targets/defaults', [CollectionTargetController::class, 'updateDefaults'])->name('collection-targets.defaults');
        Route::put('collection-targets/periods/{billingPeriod}', [CollectionTargetController::class, 'updatePeriod'])->name('collection-targets.period');
    });

    // ── Notifikasi WhatsApp / Telegram (Phase 8) ──────────────────────────
    Route::get('notifications', [NotificationController::class, 'index'])
        ->middleware('perm:notifications.view')->name('notifications.index');
    Route::post('billings/{billing}/remind', [NotificationController::class, 'remind'])
        ->middleware(['perm:notifications.remind', 'throttle:action'])->name('billings.remind');

    Route::middleware('perm:notifications.manage')->group(function () {
        Route::post('notifications/dispatch', [NotificationController::class, 'dispatch'])
            ->middleware('throttle:sensitive')->name('notifications.dispatch');
        Route::post('notifications/test', [NotificationController::class, 'test'])
            ->middleware('throttle:sensitive')->name('notifications.test');
        Route::post('notifications/{notification}/resend', [NotificationController::class, 'resend'])
            ->middleware('throttle:action')->name('notifications.resend');
    });

    // ── Jaringan MikroTik / PPPoE (Phase 11) ──────────────────────────────
    Route::prefix('network')->name('network.')->group(function () {
        // Monitoring client & router (hanya baca).
        Route::get('monitoring', [NetworkMonitoringController::class, 'index'])
            ->middleware('perm:network.view,network.monitoring.view')->name('monitoring.index');

        Route::middleware('perm:network.routers.manage')->group(function () {
            Route::get('routers/create', [NetworkRouterController::class, 'create'])->name('routers.create');
            Route::post('routers', [NetworkRouterController::class, 'store'])->name('routers.store');
            Route::get('routers/{router}/edit', [NetworkRouterController::class, 'edit'])->name('routers.edit');
            Route::match(['put', 'patch'], 'routers/{router}', [NetworkRouterController::class, 'update'])->name('routers.update');
            Route::delete('routers/{router}', [NetworkRouterController::class, 'destroy'])->name('routers.destroy');
            Route::post('routers/{router}/test', [NetworkRouterController::class, 'test'])
                ->middleware('throttle:sensitive')->name('routers.test');
        });

        Route::middleware('perm:network.mapping')->group(function () {
            Route::post('routers/{router}/sync', [NetworkRouterController::class, 'sync'])
                ->middleware('throttle:sensitive')->name('routers.sync');
            // Saran pasangan layanan ↔ secret berdasarkan kemiripan nama (migrasi awal), dikonfirmasi admin.
            Route::get('mapping-suggestions', [PppoeMatchController::class, 'index'])->name('mappings.suggestions');
            Route::post('mapping-suggestions', [PppoeMatchController::class, 'store'])
                ->middleware('throttle:sensitive')->name('mappings.suggestions.store');
            Route::get('mappings/{service}/edit', [PppoeMappingController::class, 'edit'])->name('mappings.edit');
            Route::put('mappings/{service}', [PppoeMappingController::class, 'update'])
                ->middleware('throttle:action')->name('mappings.update');
            Route::delete('mappings/{service}', [PppoeMappingController::class, 'destroy'])->name('mappings.destroy');
            // Dedicated: monitoring IP client (ICMP / TCP) tanpa PPPoE.
            Route::get('dedicated/{service}/edit', [DedicatedMonitorController::class, 'edit'])->name('dedicated.edit');
            Route::put('dedicated/{service}', [DedicatedMonitorController::class, 'update'])
                ->middleware('throttle:action')->name('dedicated.update');
        });

        Route::middleware('perm:network.actions.request')->group(function () {
            Route::get('restore-review', [NetworkActionController::class, 'restoreReview'])->name('restore-review');
            Route::post('restore-review', [NetworkActionController::class, 'processRestore'])->name('restore-review.process');
        });

        Route::middleware('perm:network.actions.approve')->group(function () {
            Route::post('actions/{action}/approve', [NetworkActionController::class, 'approve'])->name('actions.approve');
            Route::post('actions/{action}/cancel', [NetworkActionController::class, 'cancel'])->name('actions.cancel');
            Route::post('actions/{action}/retry', [NetworkActionController::class, 'retry'])->name('actions.retry');
        });

        Route::middleware('perm:network.view')->group(function () {
            Route::get('/', [NetworkRouterController::class, 'dashboard'])->name('dashboard');
            Route::get('routers', [NetworkRouterController::class, 'index'])->name('routers.index');
            Route::get('routers/{router}', [NetworkRouterController::class, 'show'])->name('routers.show');
            // Cek kesehatan satu router sekarang (dipakai tombol "Cek sekarang" di dashboard jaringan).
            Route::post('routers/{router}/poll', [NetworkRouterController::class, 'poll'])
                ->middleware('throttle:sensitive')->name('routers.poll');
            Route::get('mappings', [PppoeMappingController::class, 'index'])->name('mappings.index');
            Route::get('actions', [NetworkActionController::class, 'index'])->name('actions.index');
            Route::get('actions/{action}', [NetworkActionController::class, 'show'])->name('actions.show');
        });
    });

    // ── Kesehatan server (khusus superadmin) ─────────────────────────────
    Route::get('sistem/kesehatan-server', ServerHealthController::class)->name('system.server-health');
    Route::get('sistem/kesehatan-server/pasang-scheduler.sh', [ServerHealthController::class, 'skripScheduler'])->name('system.server-health.skrip-scheduler');

    // ── Koneksi API keluar (menimpa .env) & klien API per project (khusus superadmin) ──
    Route::prefix('sistem')->name('system.')->group(function () {
        Route::get('koneksi-api', [IntegrationController::class, 'index'])->name('integrations.index');
        Route::put('koneksi-api/{service}', [IntegrationController::class, 'update'])
            ->middleware('throttle:sensitive')->whereIn('service', Integrations::services())->name('integrations.update');
        Route::match(['post', 'put'], 'koneksi-api/{service}/tes', [IntegrationController::class, 'test'])
            ->middleware('throttle:sensitive')->whereIn('service', Integrations::services())->name('integrations.test');
        Route::delete('koneksi-api/{service}', [IntegrationController::class, 'reset'])
            ->middleware('throttle:sensitive')->whereIn('service', Integrations::services())->name('integrations.reset');

        Route::resource('klien-api', ApiClientController::class)
            ->parameters(['klien-api' => 'apiClient'])->except('show')->names('api-clients');
        Route::post('klien-api/{apiClient}/ganti-key', [ApiClientController::class, 'regenerate'])
            ->middleware('throttle:sensitive')->name('api-clients.regenerate');
        Route::post('klien-api/{apiClient}/status', [ApiClientController::class, 'toggle'])->name('api-clients.toggle');
    });

    // ── Konfigurasi ───────────────────────────────────────────────────────
    Route::middleware('perm:configurations.manage')
        ->prefix('configurations')
        ->name('configurations.')
        ->group(function () {
            Route::get('/', [ConfigurationController::class, 'index'])->name('index');
            Route::put('/', [ConfigurationController::class, 'update'])->name('update');
            // Desain struk thermal 58mm (APK & struk web).
            Route::get('struk', [ReceiptDesignController::class, 'edit'])->name('receipt');
            Route::put('struk', [ReceiptDesignController::class, 'update'])->middleware('throttle:action')->name('receipt.update');
            // APK Skytama Kolektif: versi minimum yang boleh mengakses server & file APK terbaru.
            Route::get('aplikasi-kolektif', [KolektifAppController::class, 'edit'])->name('kolektif-app');
            Route::put('aplikasi-kolektif', [KolektifAppController::class, 'update'])->middleware('throttle:action')->name('kolektif-app.update');
            // Kantor kasir: kasir hanya bisa melayani pembayaran tunai di dalam radius kantor aktif.
            Route::get('kantor-kasir', [CashierOfficeController::class, 'index'])->name('cashier-offices');
            Route::post('kantor-kasir', [CashierOfficeController::class, 'store'])->middleware('throttle:action')->name('cashier-offices.store');
            Route::put('kantor-kasir/{office}', [CashierOfficeController::class, 'update'])->middleware('throttle:action')->name('cashier-offices.update');
            Route::delete('kantor-kasir/{office}', [CashierOfficeController::class, 'destroy'])->middleware('throttle:action')->name('cashier-offices.destroy');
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

    // Phase 12: akun portal pelanggan & permintaan ubah data.
    Route::get('portal-pelanggan', [CustomerPortalController::class, 'index'])->middleware('perm:portal.view')->name('portal-admin.index');
    Route::middleware(['perm:portal.manage', 'throttle:action'])->group(function () {
        Route::post('customers/{customer}/portal-invite', [CustomerPortalController::class, 'invite'])->name('portal-admin.invite');
        Route::post('portal-pelanggan/{account}/reject', [CustomerPortalController::class, 'reject'])->name('portal-admin.reject');
        Route::post('portal-pelanggan/{account}/disable', [CustomerPortalController::class, 'disable'])->name('portal-admin.disable');
        Route::post('portal-pelanggan/{account}/enable', [CustomerPortalController::class, 'enable'])->name('portal-admin.enable');
        Route::post('portal-pelanggan/perubahan/{changeRequest}/approve', [CustomerPortalController::class, 'approveChange'])->name('portal-admin.changes.approve');
        Route::post('portal-pelanggan/perubahan/{changeRequest}/reject', [CustomerPortalController::class, 'rejectChange'])->name('portal-admin.changes.reject');
    });

    Route::middleware('perm:audit.view')->group(function () {
        Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
        Route::get('audit-logs/logins', [AuditLogController::class, 'logins'])->name('audit-logs.logins');
        Route::get('audit-logs/{auditLog}', [AuditLogController::class, 'show'])->name('audit-logs.show');
    });

    // Penagihan kolektif (petugas, penugasan, setoran, target).
    require __DIR__.'/collection.php';
});

require __DIR__.'/auth.php';
