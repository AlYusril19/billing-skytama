<?php

/*
| API landing (prefix /api/v1/landing, nama api.v1.landing.*). Middleware: api.
|
| public/*  → tanpa login, untuk frontend situs publik (rate limit landing-site / landing-register).
| lainnya   → token admin (Bearer Gudang) / X-API-Key + permission landing.* (sama dengan web).
| Upload gambar: kirim multipart/form-data. Untuk ubah data dengan file, pakai
| POST /{resource}/{id} (PHP tidak membaca file pada PUT multipart); PUT tetap bisa tanpa file.
*/

use Illuminate\Support\Facades\Route;
use Landing\Http\Controllers\Admin\EditorImageController;
use Landing\Http\Controllers\Api\AdminContentController;
use Landing\Http\Controllers\Api\PublicContentController;

Route::prefix('public')->name('public.')->group(function () {
    Route::middleware('throttle:landing-site')->group(function () {
        Route::get('home', [PublicContentController::class, 'home'])->name('home');
        Route::get('packages', [PublicContentController::class, 'packages'])->name('packages');
        Route::get('packages/{slug}', [PublicContentController::class, 'package'])->name('packages.show');
        Route::get('promos', [PublicContentController::class, 'promos'])->name('promos');
        Route::get('services', [PublicContentController::class, 'services'])->name('services');
        Route::get('posts', [PublicContentController::class, 'posts'])->name('posts');
        Route::get('posts/{slug}', [PublicContentController::class, 'post'])->name('posts.show');
        Route::get('gallery', [PublicContentController::class, 'gallery'])->name('gallery');
    });
    Route::post('registrations', [PublicContentController::class, 'register'])->middleware('throttle:landing-register')->name('registrations.store');
});

Route::middleware(['api.auth', 'throttle:api'])->group(function () {
    $c = AdminContentController::class;

    Route::get('settings', [$c, 'settings'])->middleware('perm:landing.view')->name('settings');
    Route::put('settings', [$c, 'updateSettings'])->middleware('perm:landing.settings')->name('settings.update');

    // Gambar untuk konten editor kaya (multipart field "file") → {"location": url}
    Route::post('editor-images', [EditorImageController::class, 'store'])
        ->middleware('perm:landing.posts,landing.services,landing.promos,landing.packages')->name('editor-images.store');

    Route::get('banners', [$c, 'banners'])->middleware('perm:landing.view')->name('banners.index');
    Route::middleware('perm:landing.banners')->group(function () use ($c) {
        Route::post('banners', [$c, 'storeBanner'])->name('banners.store');
        Route::match(['put', 'post'], 'banners/{landingBanner}', [$c, 'updateBanner'])->name('banners.update');
        Route::delete('banners/{landingBanner}', [$c, 'destroyBanner'])->name('banners.destroy');
    });

    Route::get('packages', [$c, 'packages'])->middleware('perm:landing.view')->name('packages.index');
    Route::put('packages/{servicePackage}', [$c, 'updatePackage'])->middleware('perm:landing.packages')->name('packages.update');

    Route::get('promos', [$c, 'promos'])->middleware('perm:landing.view')->name('promos.index');
    Route::middleware('perm:landing.promos')->group(function () use ($c) {
        Route::post('promos', [$c, 'storePromo'])->name('promos.store');
        Route::match(['put', 'post'], 'promos/{landingPromo}', [$c, 'updatePromo'])->name('promos.update');
        Route::delete('promos/{landingPromo}', [$c, 'destroyPromo'])->name('promos.destroy');
    });

    Route::get('services', [$c, 'services'])->middleware('perm:landing.view')->name('services.index');
    Route::middleware('perm:landing.services')->group(function () use ($c) {
        Route::post('services', [$c, 'storeService'])->name('services.store');
        Route::match(['put', 'post'], 'services/{landingService}', [$c, 'updateService'])->name('services.update');
        Route::delete('services/{landingService}', [$c, 'destroyService'])->name('services.destroy');
    });

    Route::get('posts', [$c, 'posts'])->middleware('perm:landing.view')->name('posts.index');
    Route::middleware('perm:landing.posts')->group(function () use ($c) {
        Route::post('posts', [$c, 'storePost'])->name('posts.store');
        Route::match(['put', 'post'], 'posts/{landingPost}', [$c, 'updatePost'])->name('posts.update');
        Route::post('posts/{landingPost}/status', [$c, 'postStatus'])->name('posts.status');
        Route::delete('posts/{landingPost}', [$c, 'destroyPost'])->name('posts.destroy');
    });

    Route::get('gallery', [$c, 'gallery'])->middleware('perm:landing.view')->name('gallery.index');
    Route::middleware('perm:landing.gallery')->group(function () use ($c) {
        Route::post('gallery', [$c, 'uploadGallery'])->name('gallery.store');
        Route::match(['put', 'post'], 'gallery/{landingGalleryItem}', [$c, 'updateGalleryItem'])->name('gallery.update');
        Route::delete('gallery/{landingGalleryItem}', [$c, 'archiveGalleryItem'])->name('gallery.archive');
        Route::post('gallery/{landingGalleryItem}/restore', [$c, 'restoreGalleryItem'])->withTrashed()->name('gallery.restore');
    });
});
