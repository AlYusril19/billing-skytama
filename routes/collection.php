<?php

/*
|--------------------------------------------------------------------------
| Penagihan kolektif (web). Di-include dari routes/web.php di dalam grup
| ['auth', 'billing.access']. Setiap route dibatasi permission collection.*.
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\Api\V1\CollectionSyncController;
use App\Http\Controllers\Collection\AssignmentController;
use App\Http\Controllers\Collection\CollectorController;
use App\Http\Controllers\Collection\LocationMapController;
use App\Http\Controllers\Collection\MyCollectionController;
use App\Http\Controllers\Collection\OfflineAppController;
use App\Http\Controllers\Collection\ReceiptController;
use App\Http\Controllers\Collection\ReportController;
use App\Http\Controllers\Collection\SyncMonitorController;
use App\Http\Controllers\Collection\VillageController;
use Illuminate\Support\Facades\Route;

Route::prefix('kolektif')->name('collection.')->group(function () {
    // ── Admin: penugasan & monitoring ──
    Route::get('penugasan', [AssignmentController::class, 'index'])->middleware('perm:collection.view')->name('assignments.index');
    Route::get('penugasan/{assignment}', [AssignmentController::class, 'show'])->middleware('perm:collection.view')->name('assignments.show');
    Route::middleware(['perm:collection.assign', 'throttle:action'])->group(function () {
        Route::post('periode/{billingPeriod}/generate', [AssignmentController::class, 'generate'])->name('assignments.generate');
        Route::post('penugasan/{assignment}/keluarkan', [AssignmentController::class, 'exclude'])->name('assignments.exclude');
    });
    Route::post('penugasan', [AssignmentController::class, 'assign'])->middleware(['perm:collection.assign,collection.reassign', 'throttle:action'])->name('assignments.assign');
    Route::post('penugasan/{assignment}/pindah', [AssignmentController::class, 'move'])->middleware(['perm:collection.reassign', 'throttle:action'])->name('assignments.move');

    // ── Admin: PIC desa ──
    Route::get('desa', [VillageController::class, 'index'])->middleware('perm:collection.view')->name('villages.index');
    Route::middleware(['perm:collection.assign', 'throttle:action'])->group(function () {
        Route::post('desa/pic', [VillageController::class, 'store'])->name('villages.store');
        Route::post('desa/pic/{pic}/akhiri', [VillageController::class, 'end'])->name('villages.end');
    });

    // ── Admin: petugas & tim ──
    Route::get('petugas', [CollectorController::class, 'index'])->middleware('perm:collection.view,collection.collectors')->name('collectors.index');
    Route::middleware('perm:collection.collectors')->group(function () {
        Route::post('petugas', [CollectorController::class, 'store'])->name('collectors.store');
        Route::put('petugas/{collector}', [CollectorController::class, 'update'])->name('collectors.update');
        Route::post('petugas/{collector}/nonaktifkan', [CollectorController::class, 'deactivate'])->name('collectors.deactivate');
        Route::post('tim', [CollectorController::class, 'storeTeam'])->name('teams.store');
        Route::put('tim/{team}', [CollectorController::class, 'updateTeam'])->name('teams.update');
    });

    // ── Admin / Finance: pengesahan setoran ──
    Route::get('setoran', [ReceiptController::class, 'index'])->middleware('perm:collection.view,collection.approve-payment')->name('receipts.index');
    Route::middleware(['perm:collection.approve-payment', 'throttle:action'])->group(function () {
        Route::post('setoran/{receipt}/sahkan', [ReceiptController::class, 'approve'])->name('receipts.approve');
        Route::post('setoran/{receipt}/tolak', [ReceiptController::class, 'reject'])->name('receipts.reject');
    });
    // Bukti setoran: admin/finance atau petugas pemilik setoran (dicek di controller).
    Route::get('setoran/{receipt}/bukti', [ReceiptController::class, 'proof'])->name('receipts.proof');

    // ── Laporan & target ──
    Route::get('laporan', [ReportController::class, 'index'])->middleware('perm:collection.report')->name('reports.index');
    Route::middleware('perm:collection.target-manage')->group(function () {
        Route::put('target/periode/{billingPeriod}', [ReportController::class, 'updateTarget'])->name('targets.update');
        Route::delete('target/{target}', [ReportController::class, 'resetTarget'])->name('targets.reset');
    });

    // ── Petugas: tugas sendiri (ramah mobile) ──
    Route::middleware('perm:collection.tasks')->group(function () {
        Route::get('tugas-saya', [MyCollectionController::class, 'index'])->name('my.index');
        Route::get('tugas-saya/riwayat', [MyCollectionController::class, 'history'])->name('my.history');
        Route::get('tugas-saya/{assignment}', [MyCollectionController::class, 'show'])->name('my.show');
        // Laporan cepat: bayar (lunas / sebagian) atau tidak bayar. Izin dicek per pilihan di controller.
        Route::post('tugas-saya/{assignment}/laporan', [MyCollectionController::class, 'report'])->middleware(['perm:collection.visit,collection.receive-payment', 'throttle:action'])->name('my.report');
    });

    // Kwitansi setoran: petugas pemilik atau admin/finance (dicek di controller).
    Route::get('kwitansi/{visit}', [MyCollectionController::class, 'kwitansi'])->name('kwitansi');

    // ── Petugas: PWA offline-first (/kolektif/app). sw.js & manifest ada di routes/web.php (tanpa login). ──
    // JSON lewat session web (cookie + CSRF): token Gudang tidak pernah disimpan di perangkat.
    Route::middleware('perm:collection.tasks')->group(function () {
        Route::get('app', [OfflineAppController::class, 'shell'])->name('app');
        Route::get('app/api/session', [OfflineAppController::class, 'session'])->name('app.session');
        Route::get('app/api/snapshot', [CollectionSyncController::class, 'snapshot'])->name('app.snapshot');
        Route::post('app/api/sync', [CollectionSyncController::class, 'store'])->middleware(['perm:collection.visit,collection.receive-payment', 'throttle:collection-sync'])->name('app.sync');
        Route::post('app/api/items', [CollectionSyncController::class, 'items'])->middleware('throttle:collection-sync')->name('app.items');
        Route::post('app/api/heartbeat', [CollectionSyncController::class, 'heartbeat'])->middleware('throttle:collection-sync')->name('app.heartbeat');
    });

    // ── Admin: Peta Petugas (lokasi saat bertugas & geotag kunjungan; data pribadi, diaudit) ──
    Route::middleware('perm:collection.location')->group(function () {
        Route::get('peta', [LocationMapController::class, 'index'])->name('locations.index');
        Route::get('peta/data', [LocationMapController::class, 'data'])->name('locations.data');
    });

    // ── Admin / Finance: status sinkronisasi petugas & daftar konflik ──
    Route::get('sinkronisasi', [SyncMonitorController::class, 'index'])->middleware('perm:collection.view,collection.approve-payment')->name('sync.index');
    Route::get('sinkronisasi/{item}/bukti', [SyncMonitorController::class, 'proof'])->middleware('perm:collection.view,collection.approve-payment')->name('sync.proof');
    Route::post('sinkronisasi/{item}/periksa', [SyncMonitorController::class, 'resolve'])->middleware(['perm:collection.approve-payment', 'throttle:action'])->name('sync.resolve');
});
