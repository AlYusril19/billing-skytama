<?php

/*
| Konfigurasi Landing Page di dashboard Billing (prefix /landing-page, nama landing.admin.*).
| Middleware grup: web, auth, billing.access (lihat LandingServiceProvider).
| Setiap route dibatasi permission `landing.*` (App\Support\Permissions).
*/

use Illuminate\Support\Facades\Route;
use Landing\Http\Controllers\Admin\AddonServiceController;
use Landing\Http\Controllers\Admin\BannerController;
use Landing\Http\Controllers\Admin\EditorImageController;
use Landing\Http\Controllers\Admin\GalleryController;
use Landing\Http\Controllers\Admin\OverviewController;
use Landing\Http\Controllers\Admin\PackageController;
use Landing\Http\Controllers\Admin\PostController;
use Landing\Http\Controllers\Admin\PreviewController;
use Landing\Http\Controllers\Admin\PromoController;

Route::get('/', [OverviewController::class, 'index'])->middleware('perm:landing.view')->name('index');
Route::put('settings', [OverviewController::class, 'update'])->middleware(['perm:landing.settings', 'throttle:action'])->name('settings.update');

// Gambar dari editor teks kaya (berita, layanan, promo, info paket)
Route::post('editor-images', [EditorImageController::class, 'store'])
    ->middleware(['perm:landing.posts,landing.services,landing.promos,landing.packages', 'throttle:action'])->name('editor-images.store');

// Pratinjau isian form (belum disimpan) memakai tampilan situs publik. POST/PUT mengikuti method form.
Route::middleware('throttle:action')->group(function () {
    Route::match(['post', 'put'], 'posts/preview', [PreviewController::class, 'previewPost'])->middleware('perm:landing.posts')->name('posts.preview');
    Route::match(['post', 'put'], 'posts/{landingPost}/preview', [PreviewController::class, 'previewPost'])->middleware('perm:landing.posts')->name('posts.preview.edit');
    Route::match(['post', 'put'], 'services/preview', [PreviewController::class, 'previewService'])->middleware('perm:landing.services')->name('services.preview');
    Route::match(['post', 'put'], 'services/{landingService}/preview', [PreviewController::class, 'previewService'])->middleware('perm:landing.services')->name('services.preview.edit');
    Route::match(['post', 'put'], 'promos/preview', [PreviewController::class, 'previewPromo'])->middleware('perm:landing.promos')->name('promos.preview');
    Route::match(['post', 'put'], 'promos/{landingPromo}/preview', [PreviewController::class, 'previewPromo'])->middleware('perm:landing.promos')->name('promos.preview.edit');
    Route::match(['post', 'put'], 'packages/{servicePackage}/preview', [PreviewController::class, 'previewPackage'])->middleware('perm:landing.packages')->name('packages.preview');
});

// Slider / banner
Route::get('banners', [BannerController::class, 'index'])->middleware('perm:landing.view')->name('banners.index');
Route::middleware('perm:landing.banners')->group(function () {
    Route::get('banners/create', [BannerController::class, 'create'])->name('banners.create');
    Route::post('banners', [BannerController::class, 'store'])->name('banners.store');
    Route::get('banners/{landingBanner}/edit', [BannerController::class, 'edit'])->name('banners.edit');
    Route::put('banners/{landingBanner}', [BannerController::class, 'update'])->name('banners.update');
    Route::delete('banners/{landingBanner}', [BannerController::class, 'destroy'])->name('banners.destroy');
});

// Tampilan & status publikasi paket (paket & harga tetap dari Billing)
Route::get('packages', [PackageController::class, 'index'])->middleware('perm:landing.view')->name('packages.index');
Route::middleware('perm:landing.packages')->group(function () {
    Route::get('packages/{servicePackage}/edit', [PackageController::class, 'edit'])->name('packages.edit');
    Route::put('packages/{servicePackage}', [PackageController::class, 'update'])->name('packages.update');
});

// Promo
Route::get('promos', [PromoController::class, 'index'])->middleware('perm:landing.view')->name('promos.index');
Route::middleware('perm:landing.promos')->group(function () {
    Route::get('promos/create', [PromoController::class, 'create'])->name('promos.create');
    Route::post('promos', [PromoController::class, 'store'])->name('promos.store');
    Route::get('promos/{landingPromo}/edit', [PromoController::class, 'edit'])->name('promos.edit');
    Route::put('promos/{landingPromo}', [PromoController::class, 'update'])->name('promos.update');
    Route::delete('promos/{landingPromo}', [PromoController::class, 'destroy'])->name('promos.destroy');
});

// Layanan tambahan (katalog informasi)
Route::get('services', [AddonServiceController::class, 'index'])->middleware('perm:landing.view')->name('services.index');
Route::middleware('perm:landing.services')->group(function () {
    Route::get('services/create', [AddonServiceController::class, 'create'])->name('services.create');
    Route::post('services', [AddonServiceController::class, 'store'])->name('services.store');
    Route::get('services/{landingService}/edit', [AddonServiceController::class, 'edit'])->name('services.edit');
    Route::put('services/{landingService}', [AddonServiceController::class, 'update'])->name('services.update');
    Route::delete('services/{landingService}', [AddonServiceController::class, 'destroy'])->name('services.destroy');
});

// Berita & acara
Route::get('posts', [PostController::class, 'index'])->middleware('perm:landing.view')->name('posts.index');
Route::middleware('perm:landing.posts')->group(function () {
    Route::get('posts/create', [PostController::class, 'create'])->name('posts.create');
    Route::post('posts', [PostController::class, 'store'])->name('posts.store');
    Route::get('posts/{landingPost}/edit', [PostController::class, 'edit'])->name('posts.edit');
    Route::put('posts/{landingPost}', [PostController::class, 'update'])->name('posts.update');
    Route::post('posts/{landingPost}/status', [PostController::class, 'status'])->name('posts.status');
    Route::delete('posts/{landingPost}', [PostController::class, 'destroy'])->name('posts.destroy');
});

// Galeri
Route::get('gallery', [GalleryController::class, 'index'])->middleware('perm:landing.view')->name('gallery.index');
Route::middleware('perm:landing.gallery')->group(function () {
    Route::post('gallery', [GalleryController::class, 'store'])->name('gallery.store');
    Route::get('gallery/{landingGalleryItem}/edit', [GalleryController::class, 'edit'])->name('gallery.edit');
    Route::put('gallery/{landingGalleryItem}', [GalleryController::class, 'update'])->name('gallery.update');
    Route::delete('gallery/{landingGalleryItem}', [GalleryController::class, 'archive'])->name('gallery.archive');
    Route::post('gallery/{landingGalleryItem}/restore', [GalleryController::class, 'restore'])->withTrashed()->name('gallery.restore');
    Route::delete('gallery/{landingGalleryItem}/force', [GalleryController::class, 'forceDelete'])->withTrashed()->name('gallery.force-delete');
});
