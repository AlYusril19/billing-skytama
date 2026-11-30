<?php

/*
| Situs publik SKYTAMA (nama landing.site.*). Middleware: web.
| Produksi: domain LANDING_DOMAIN. Dev: prefix /site.
*/

use Illuminate\Support\Facades\Route;
use Landing\Http\Controllers\Site\SiteController;

Route::middleware('throttle:landing-site')->group(function () {
    Route::get('/', [SiteController::class, 'home'])->name('home');
    Route::get('paket', [SiteController::class, 'packages'])->name('packages');
    Route::get('paket/{slug}', [SiteController::class, 'package'])->name('package');
    Route::get('promo/{slug}', [SiteController::class, 'promo'])->name('promo');
    Route::get('layanan', [SiteController::class, 'services'])->name('services');
    Route::get('layanan/{slug}', [SiteController::class, 'service'])->name('service');
    Route::get('berita', [SiteController::class, 'posts'])->name('posts');
    Route::get('berita/{slug}', [SiteController::class, 'post'])->name('post');
    Route::get('galeri', [SiteController::class, 'gallery'])->name('gallery');
    Route::get('daftar', [SiteController::class, 'register'])->name('register');
    Route::get('daftar/terima-kasih', [SiteController::class, 'thanks'])->name('register.thanks');
    Route::get('sitemap.xml', [SiteController::class, 'sitemap'])->name('sitemap');
    Route::get('robots.txt', [SiteController::class, 'robots'])->name('robots');
});

Route::post('daftar', [SiteController::class, 'submit'])->middleware('throttle:landing-register')->name('register.submit');
