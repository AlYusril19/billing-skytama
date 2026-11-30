# Instalasi, Update, Backup & Rollback

Dokumen ini menjelaskan urutan kerjanya. Rincian per fitur (scheduler, worker MikroTik, Duitku, notifikasi, kinerja) tetap di [../OPERATIONS.md](../OPERATIONS.md), sedangkan isi `.env` dijelaskan di [../configuration/CONFIGURATION.md](../configuration/CONFIGURATION.md).

Lingkungan yang dipakai saat ini:

- **Dev:** Windows dengan XAMPP (PHP 8.2.12, MariaDB 10.4.32), database `by_claude_billing`.
- **Production:** Debian (Apache/Nginx, PHP ≥ 8.2, MySQL/MariaDB), path contoh `/var/www/billing`.

## 1. Kebutuhan

| Komponen | Versi / catatan |
|---|---|
| PHP | ≥ 8.2 (`composer.json`). Ekstensi: `pdo_mysql`, `mbstring`, `openssl`, `curl`, `zip`, `gd` (gambar landing page), `fileinfo`, `intl` disarankan. OPcache disarankan. |
| Database | MariaDB ≥ 10.4 / MySQL 8. User aplikasi **tanpa** hak `TRIGGER`/`SUPER`, supaya trigger penolak UPDATE/DELETE di `audit_logs` tidak bisa dilewati. |
| Composer | 2.x |
| Node.js | Hanya untuk build aset (`npm run build`). Tidak dibutuhkan saat runtime. |
| Gudang | Aplikasi master user harus bisa dihubungi dari server (`APP_URL_API`). |
| HTTPS | Wajib di production: cookie aman, callback Duitku, dan PWA/APK kolektif (build rilis hanya HTTPS). |

## 2. Instalasi baru

```bash
git clone <url-repo> /var/www/billing && cd /var/www/billing
# opsional: jangan tarik folder mobile/ ke server (lihat OPERATIONS.md)
git sparse-checkout set --no-cone '/*' '!/mobile/'

composer install --no-dev --optimize-autoloader
cp .env.example .env          # lalu isi: APP_URL, APP_URL_API, DB_*, APP_TIMEZONE=Asia/Jakarta, dst.
php artisan key:generate      # SEKALI saja. Jangan diulang di server yang sudah berjalan.
php artisan migrate --force   # termasuk migration modul landing/
php artisan db:seed --force   # ConfigurationSeeder + RolePermissionSeeder (tidak ada data dummy)
php artisan storage:link
npm ci && npm run build       # atau salin folder public/build hasil build
php artisan optimize
```

Langkah setelah migrate:

1. Pasang cron scheduler dan worker antrian `network`. Lihat OPERATIONS.md bagian "Worker antrian & jadwal".
2. Arahkan document root web server ke folder `public/`.
3. Folder `storage/` dan `bootstrap/cache/` harus bisa ditulis oleh user web server (`www-data`).
4. Login pertama memakai akun Gudang ber-role `superadmin`. Setelah itu beri role Billing ke user lain di **Hak Akses & Audit → Akses User**.
5. Isi menu **Konfigurasi**: identitas perusahaan, tanggal tagih, prorata, dan notifikasi.
6. Opsional:
   - router MikroTik: OPERATIONS.md bagian MikroTik,
   - Duitku: OPERATIONS.md bagian Pembayaran online,
   - landing page: [../LANDING.md](../LANDING.md) bagian 11.

## 2b. Cut-over dari pembukuan lama (sekali saat go-live)

Rinciannya ada di [../modules/OPENING-BALANCE.md](../modules/OPENING-BALANCE.md).

1. Tentukan tanggal cut-over, misalnya 1 Desember. Bekukan pencatatan di sistem lama sejak tanggal itu.
2. Impor customer (menu Import Customer), lalu buat layanannya dengan status sesuai kondisi nyata (aktif/suspend/putus).
3. Rekap dari pembukuan lama:
   - total sisa tunggakan semua pelanggan (**total kontrol piutang**),
   - total bayar di muka (**total kontrol saldo**).
4. Buka **Penagihan → Saldo Awal (Migrasi)**:
   - unduh template,
   - isi satu baris per bulan tunggakan,
   - unggah, lalu periksa pratinjau sampai tidak ada error dan total cocok.
5. Posting. Cek acak 10–20 pelanggan bersama admin: outstanding di detail customer dan di portal.
6. Generate periode cut-over (menu Periode, atau scheduler).
7. Di Review Suspend, beri toleransi massal untuk penunggak lama, lalu suspend bertahap.
8. Bila ada yang salah sebelum transaksi pertama: batalkan batch, perbaiki file, impor ulang.

**Jangan** memakai dump database dev (berisi data dummy) sebagai data awal production.

## 3. Update (deploy versi baru)

1. **Backup dulu** (bagian 4). Catat commit yang sedang berjalan: `git rev-parse HEAD`.
2. Bila migration baru mengubah data atau menambah index unik, baca catatannya di OPERATIONS.md dan jalankan query pengecekannya.
3. Jalankan:

```bash
php artisan down --retry=60
git pull                                  # atau ekstrak git archive
composer install --no-dev --optimize-autoloader
php artisan migrate --force
npm ci && npm run build                   # bila ada perubahan aset
php artisan optimize                      # cache config, route, view, event
php artisan queue:restart                 # worker network memuat kode baru
php artisan up
```

4. Periksa setelah update:
   - login web,
   - dashboard,
   - `php artisan schedule:list`,
   - `storage/logs/laravel.log` tidak berisi error baru,
   - menu Jaringan menunjukkan router online.

## 4. Backup

| Apa | Cara | Kapan |
|---|---|---|
| Database | `mysqldump --single-transaction --routines --triggers -u <user> -p <db> \| gzip > billing-$(date +%F).sql.gz` | Harian (cron) dan sebelum setiap update |
| `.env` | Salin ke tempat aman yang terenkripsi. **Tanpa `APP_KEY` yang sama, password router di database tidak bisa dibaca.** | Setiap kali berubah |
| `storage/app` | Arsipkan. Isinya bukti bayar kolektif (`storage/app/private/collection-receipts`, disk `local`) dan gambar landing page (`storage/app/public/landing`). | Harian |
| `audit_logs` | Ikut dump database. Tabel ini tidak pernah dipangkas otomatis. | – |

`--triggers` wajib, supaya trigger penolak UPDATE/DELETE di `audit_logs` ikut tersalin.

## 5. Restore

1. `php artisan down`
2. Buat database kosong, lalu jalankan `gunzip -c billing-YYYY-MM-DD.sql.gz | mysql -u <user> -p <db>`.
3. Kembalikan `.env` dengan `APP_KEY` yang sama, serta folder `storage/app`.
4. `php artisan optimize:clear && php artisan optimize`
5. `php artisan up`
6. Cek:
   - jumlah tagihan dan pembayaran terakhir,
   - router bisa dihubungi (password terdekripsi),
   - antrian `notification_logs` berstatus `pending` tidak terkirim ganda.

Pesan yang tertinggal di antrian itu akan dikirim lagi oleh `notifications:dispatch`, jadi periksa dulu sebelum menyalakan scheduler.

## 6. Rollback

| Situasi | Langkah |
|---|---|
| Kode baru bermasalah, **tanpa** migration baru | `git checkout <commit-lama>`, `composer install --no-dev`, `php artisan optimize`, `php artisan queue:restart` |
| Ada migration baru yang **hanya menambah** tabel/kolom | `php artisan migrate:rollback --step=<jumlah migration baru>`, lalu kembalikan kode seperti di atas. Cek dulu `down()` setiap migration. |
| Migration **mengubah atau menghapus data** | Jangan pakai `migrate:rollback`. Restore dari backup (bagian 5), lalu deploy kode lama. |

Aturan proyek: migration yang sudah dijalankan di server **tidak pernah diedit**. Perbaikan selalu dilakukan dengan migration baru.

## 7. Aplikasi kolektif (PWA / APK)

- **PWA** dilayani oleh Billing sendiri di `/kolektif/app`. Tidak ada deploy terpisah, tetapi butuh HTTPS.
- **APK Android** dibangun dari `mobile/kolektif`, di luar server. Lihat `mobile/kolektif/README.md`.

> **Status:** aplikasi kolektif offline (PWA/APK) **masih dalam uji coba** dan belum di-commit. Lihat [../changelog/CHANGELOG.md](../changelog/CHANGELOG.md).
