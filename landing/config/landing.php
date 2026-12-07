<?php

return [
    /*
    | Domain situs publik (tanpa http://), mis. "skytama.com". Kosong = situs
    | dilayani di http://<domain-billing>/site (untuk pengembangan).
    | Domain lain (mis. www.skytama.com) cukup diarahkan ke domain ini di web server.
    */
    'domain' => env('LANDING_DOMAIN'),

    'dev_prefix' => 'site',

    /*
    | URL login portal pelanggan Billing (tombol "Login Pelanggan").
    | Kosong = /portal/login di host yang sedang dibuka.
    */
    'portal_url' => env('LANDING_PORTAL_URL'),

    // Lama cache konten publik (detik). Cache otomatis dihapus saat admin menyimpan.
    'cache_seconds' => 600,

    // Upload gambar.
    'upload' => [
        'disk' => 'public',
        'max_kb' => 2048,
        'mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'max_dimension' => 4000,
        // Lebar maksimal setelah dioptimasi (butuh ekstensi GD; tanpa GD file disimpan apa adanya).
        'resize_width' => ['banners' => 1920, 'default' => 1280],
        'gallery_max_files' => 20,
    ],
];
