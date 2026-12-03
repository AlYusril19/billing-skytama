<?php

/*
|--------------------------------------------------------------------------
| Rating pelanggan (penilaian semu 1–10)
|--------------------------------------------------------------------------
| Dihitung otomatis oleh `php artisan customers:rate` (terjadwal harian) dan
| disimpan di tabel customer_ratings. Hanya penanda prioritas (tiket gangguan /
| teknisi) dan kandidat undian; TIDAK memengaruhi tagihan atau akses layanan.
|
| Penjelasan lengkap: docs/modules/CUSTOMER-RATING.md.
| Mengubah bobot/ambang di sini = ubah juga `version` agar hasil lama terbedakan.
*/

return [

    // Versi rumus, disimpan di setiap baris (customer_ratings.formula_version).
    'version' => '2026-12-v1',

    // Rentang data riwayat yang dinilai (bulan ke belakang dari hari ini, WIB).
    'window_months' => 12,

    /*
    | Bobot tiap komponen (jumlah = 100). Setiap komponen bernilai 0..1, lalu
    | skor mentah = Σ bobot × nilai (0..100) dan skor = 1 + round(mentah × 9 / 100).
    */
    'weights' => [
        'punctuality' => 30, // ketepatan bayar (rata-rata hari terlambat)
        'arrears' => 25,     // tunggakan saat ini (tagihan lewat jatuh tempo)
        'tenure' => 15,      // lama berlangganan
        'package' => 10,     // nilai paket (harga bulanan)
        'suspension' => 10,  // riwayat suspend / sedang suspend
        'promises' => 5,     // janji bayar ke petugas kolektif ditepati
        'self_pay' => 5,     // membayar sendiri (loket, transfer, online, saldo), bukan ditagih kolektif
    ],

    // Ketepatan bayar: nilai 0 bila rata-rata terlambat ≥ hari ini; tanpa riwayat = netral.
    'punctuality_zero_at_days' => 30,
    'punctuality_neutral' => 0.6,

    // Tunggakan: nilai menurut jumlah tagihan lewat jatuh tempo (indeks = jumlah; terakhir untuk ≥).
    'arrears_scale' => [1.0, 0.5, 0.2, 0.0],

    // Lama berlangganan: nilai penuh setelah N bulan.
    'tenure_full_months' => 24,

    // Nilai paket: harga / acuan. null = harga bulanan tertinggi di antara layanan yang dinilai.
    'package_reference_price' => null,

    // Suspend: setiap suspend berhasil (dalam rentang) / status suspended saat ini mengurangi nilai ini.
    'suspension_penalty' => 0.5,

    // Janji bayar dianggap ditepati bila ada pembayaran sampai tanggal janji + toleransi hari.
    'promise_grace_days' => 2,

    // Tanpa riwayat pembayaran sama sekali.
    'self_pay_neutral' => 0.5,

    // Tingkat prioritas dari skor (skor ≥ ambang).
    'tiers' => [
        'high' => 8,
        'medium' => 5,
        // selain itu: low
    ],

    // Kandidat undian: skor minimum, layanan aktif, tanpa tunggakan, lama langganan minimum.
    'raffle' => [
        'min_score' => 8,
        'min_tenure_months' => 3,
    ],
];
