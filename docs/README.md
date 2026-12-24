# Skytama Billing

Sistem billing dan operasional ISP untuk Skynet Media Utama.

**Teknologi:**

- Laravel 12 dengan PHP 8.2+ dan MySQL/MariaDB
- Tampilan admin: Blade dengan template Sneat (Bootstrap 5)
- API REST v1 untuk frontend terpisah
- Integrasi: Gudang (login), Duitku (pembayaran online), MikroTik RouterOS (PPPoE), Fonnte dan Telegram (notifikasi)
- Aplikasi petugas kolektif: PWA di `/kolektif/app` dan APK Android (Capacitor) di `mobile/kolektif`

## Mulai dari mana?

| Saya ingin... | Baca |
|---|---|
| **Pengguna aplikasi** (kasir, admin, petugas, teknisi, dll.): cara memakai web sesuai peran | [user-guide/README.md](user-guide/README.md), juga tampil di aplikasi: menu **Panduan Pengguna** |
| **Serah terima / developer baru**: urutan baca yang disarankan | README ini → [ARCHITECTURE.md](ARCHITECTURE.md) → [modules/BUSINESS-LOGIC.md](modules/BUSINESS-LOGIC.md) → [DEVELOPMENT.md](DEVELOPMENT.md) → [testing/TESTING.md](testing/TESTING.md) |
| Memahami susunan kode, alur request, versi, dan letak fitur | [ARCHITECTURE.md](ARCHITECTURE.md) |
| Memahami aturan bisnis (generate, prorata, outstanding, pembayaran, deposit, kompensasi, target) | [modules/BUSINESS-LOGIC.md](modules/BUSINESS-LOGIC.md) |
| Rating pelanggan semu 1–10 (prioritas gangguan untuk web teknisi, kandidat undian) | [modules/CUSTOMER-RATING.md](modules/CUSTOMER-RATING.md), API di [API.md](API.md) bagian 11f |
| Memasukkan tunggakan lama / bayar sebagian / bayar di muka saat go-live (saldo awal) | [modules/OPENING-BALANCE.md](modules/OPENING-BALANCE.md), langkah cut-over di [deployment/DEPLOYMENT.md](deployment/DEPLOYMENT.md) |
| Melihat semua tabel, kolom, index, FK, dan ERD | [DATABASE.md](DATABASE.md) → [database/SCHEMA.md](database/SCHEMA.md), [database/ERD.md](database/ERD.md) |
| Mencari URL web/API, permission-nya, dan controller-nya | [ROUTES.md](ROUTES.md) |
| Memakai API dari frontend atau aplikasi lain | [api/README.md](api/README.md) → [API.md](API.md) |
| Menarik uang masuk & keluar ke web finance | [API-FINANCE-V1.md](API-FINANCE-V1.md) |
| Mengetahui role dan hak akses | [permissions/README.md](permissions/README.md), [permissions/PERMISSIONS.md](permissions/PERMISSIONS.md) |
| Mengisi `.env` dan menu Konfigurasi | [configuration/CONFIGURATION.md](configuration/CONFIGURATION.md) |
| Memasang, meng-update, backup, restore, atau rollback server | [deployment/DEPLOYMENT.md](deployment/DEPLOYMENT.md) |
| Merawat server (scheduler, worker, Duitku, MikroTik, kinerja) | [OPERATIONS.md](OPERATIONS.md) |
| Menjalankan test, melihat cakupan test, dan debugging | [testing/TESTING.md](testing/TESTING.md) |
| Mencari penyebab error dan masalah yang diketahui | [TROUBLESHOOTING.md](TROUBLESHOOTING.md) |
| Menjalankan proyek, menulis kode, menambah dan mengubah fitur | [DEVELOPMENT.md](DEVELOPMENT.md) |
| Aturan untuk asisten AI | [AI_GUIDELINES.md](AI_GUIDELINES.md) |
| Mengelola atau mengembangkan website publik (landing page) | [LANDING.md](LANDING.md) |
| Pembayaran: permission, info transfer bank, verifikasi & rekonsiliasi | [PAYMENTS.md](PAYMENTS.md) |
| Penagihan kolektif dan aplikasi offline petugas | [COLLECTION.md](COLLECTION.md) |
| Mengetahui alasan sebuah desain dipilih | [DECISIONS.md](DECISIONS.md) |
| Melihat apa yang sudah selesai, sedang diuji, dan direncanakan | [changelog/CHANGELOG.md](changelog/CHANGELOG.md) |
| Melihat rencana fase awal (belum diperbarui sejak Juli 2026) | [ROADMAP.md](ROADMAP.md) |

## Struktur folder `docs/`

```
docs/
├─ README.md               indeks (file ini)
├─ AI_GUIDELINES.md        aturan untuk asisten AI
├─ ARCHITECTURE.md  DEVELOPMENT.md  TROUBLESHOOTING.md  DECISIONS.md  ROADMAP.md
├─ API-FINANCE-V1.md       kontrak API untuk web finance
├─ API.md  ROUTES.md       kontrak API & daftar route (path dirujuk kode, jangan dipindah)
├─ OPERATIONS.md           operasional server (path dirujuk kode, jangan dipindah)
├─ DATABASE.md  PAYMENTS.md  COLLECTION.md  LANDING.md
├─ api/README.md           indeks API
├─ database/               SCHEMA.md, ERD.md (otomatis)
├─ modules/                BUSINESS-LOGIC.md, OPENING-BALANCE.md, CUSTOMER-RATING.md
├─ permissions/            README.md, PERMISSIONS.md (otomatis)
├─ configuration/          CONFIGURATION.md
├─ deployment/             DEPLOYMENT.md
├─ testing/                TESTING.md
├─ changelog/              CHANGELOG.md
├─ user-guide/             panduan pengguna per peran (ditampilkan di /panduan)
├─ archive/                dokumen tahap awal (tidak lagi akurat)
├─ tools/                  generator: gen_routes.py, gen_schema.php, gen_permissions.php
└─ template-import-customer.xlsx
```

Dokumen yang dibuat otomatis jangan diedit manual. Buat ulang setelah kode atau database berubah:

```bash
python docs/tools/gen_routes.py        # ROUTES.md
php docs/tools/gen_schema.php          # database/SCHEMA.md, database/ERD.md
php docs/tools/gen_permissions.php     # permissions/PERMISSIONS.md
```

## Modul

| Modul | Cakupan |
|---|---|
| Customer | Data pelanggan, import Excel, arsip |
| Layanan | 1 customer = 1 layanan, paket, ubah paket, prepaid/postpaid |
| Penagihan | Periode, generate otomatis, invoice, prorata |
| Pembayaran | Pembayaran manual, Duitku, deposit atau saldo |
| Keuangan | Kompensasi, refund, target penagihan, laporan, umur piutang |
| Suspend & restore | Review suspend dan restore, terhubung ke MikroTik |
| Notifikasi | WhatsApp ke pelanggan, Telegram ke admin |
| Portal pelanggan | Web dan API untuk pelanggan |
| Hak akses & audit | Role, permission, riwayat aktivitas, riwayat login |
| Penagihan kolektif | Petugas lapangan (user Gudang), penugasan per pelanggan/desa per periode, kunjungan, kwitansi, setoran dengan pengesahan, target petugas & tim, aplikasi offline PWA/APK (uji coba) |
| Landing page | Website publik SKYTAMA (folder `landing/`): banner, paket, promo, layanan tambahan, berita, galeri, form daftar via WhatsApp |

## Dokumen lama (arsip)

Catatan tahap awal proyek (`CUSTOMER.md`, `UI-KIT.md`, `CODING-STANDART.md`, `DEVELOPMENT_LOG.md`, dan changelog awal) dipindah ke [archive/](archive/README.md). Sebagian isinya sudah tidak sesuai dengan kode.

## Template

[template-import-customer.xlsx](template-import-customer.xlsx) adalah format Excel untuk import customer. Template yang sama bisa diunduh dari halaman Import customer di aplikasi.
