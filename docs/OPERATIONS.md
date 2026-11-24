# Skytama Billing — Operasional Server

## Setelah update kode

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Migration Phase 7 (`2026_11_24_100000_add_billing_automation`):

- menambah index unik `billings (billing_period_id, customer_service_id)` — satu layanan satu billing per periode;
- menambah konfigurasi `auto_generate_enabled` (default **nonaktif**) dan `auto_generate_day` (default 1).
  Nilai konfigurasi yang sudah diatur tidak ditimpa.

> Sebelum migrate di production, pastikan tidak ada billing ganda untuk layanan & periode yang sama
> (sebelumnya dicegah di aplikasi, jadi seharusnya tidak ada):
>
> ```sql
> SELECT billing_period_id, customer_service_id, COUNT(*) FROM billings
> GROUP BY billing_period_id, customer_service_id HAVING COUNT(*) > 1;
> ```

## Zona waktu

`.env`: `APP_TIMEZONE=Asia/Jakarta` **disarankan** sebelum dipakai production. Tanggal jatuh tempo
dan status overdue memakai tanggal "hari ini" menurut zona waktu ini. Dengan nilai default `UTC`,
hari baru dimulai pukul 07:00 WIB.

Catatan: mengubah zona waktu juga menggeser tampilan jam data lama (`created_at` dsb.) sebesar 7 jam.

## Scheduler (generate billing otomatis)

Aktifkan di **Konfigurasi → Penagihan → Generate billing otomatis**, lalu pastikan scheduler Laravel berjalan.

Linux (cron):

```cron
* * * * * cd /path/ke/billing && php artisan schedule:run >> /dev/null 2>&1
```

Windows / XAMPP (Task Scheduler, setiap 1 menit):

```
Program : C:\xampp\php\php.exe
Argumen : artisan schedule:run
Start in: C:\xampp\htdocs\billing - by Claude
```

Jadwal: `billing:generate-monthly` setiap hari 01:00 WIB. Mulai tanggal `auto_generate_day`, periode bulan
berjalan dibuat otomatis (tanggal penagihan = `billing_day`) lalu digenerate. Hari-hari berikutnya hanya
menagih layanan yang baru aktif.

Uji manual:

```bash
php artisan schedule:list
php artisan billing:generate-monthly --date=2026-12-01          # mengikuti konfigurasi
php artisan billing:generate-monthly --date=2026-12-01 --force  # abaikan aktif/tanggal
```

Hasil generate otomatis dicatat di `storage/logs/laravel.log`.

## Notifikasi WhatsApp / Telegram (Phase 8)

Migration `2026_11_24_110000_create_notification_logs_table` menambah tabel `notification_logs`
(antrian + riwayat pesan) dan konfigurasi grup **Notifikasi** (default **nonaktif**).

### 1. Provider (`.env`)

```dotenv
# WhatsApp ke pelanggan: log (uji, hanya dicatat ke laravel.log) | fonnte
WHATSAPP_DRIVER=fonnte
FONNTE_TOKEN=token-device-dari-dashboard-fonnte

# Telegram ke admin: log | telegram
TELEGRAM_DRIVER=telegram
TELEGRAM_BOT_TOKEN=123456:ABC-token-dari-BotFather
```

Setelah mengubah `.env`: `php artisan config:clear` (atau `config:cache` di production).
Token hanya disimpan di `.env`, tidak di database dan tidak tampil di aplikasi.

Chat ID admin Telegram: kirim pesan apa saja ke bot, lalu buka
`https://api.telegram.org/bot<TOKEN>/getUpdates` dan salin `chat.id`.

### 2. Aktifkan di aplikasi

**Konfigurasi → Notifikasi**: aktifkan WhatsApp/Telegram, isi chat ID admin, atur hari pengingat
dan template pesan. Uji dulu lewat **Notifikasi → Kirim Pesan Uji**.

### 3. Jadwal (butuh `schedule:run` setiap menit, lihat bagian Scheduler)

| Perintah | Jadwal | Fungsi |
|---|---|---|
| `notifications:send-reminders` | 08:00 WIB | antrikan pengingat H-n sebelum & n hari setelah jatuh tempo |
| `notifications:dispatch` | tiap menit, 07:00–21:00 WIB | kirim antrian; gagal dicoba ulang maks. 3× (jeda 10 menit) |

Tagihan baru dari generate otomatis (01:00) ikut menunggu dan baru terkirim mulai 07:00.
Pesan otomatis tidak pernah terkirim dua kali (kunci unik `dedupe_key`).
Tanpa scheduler, antrian bisa dikirim manual dari tombol **Kirim Antrian Sekarang**.

Uji manual:

```bash
php artisan notifications:send-reminders --date=2026-12-07
php artisan notifications:dispatch
```

## Hak akses & audit trail (Phase 10)

### Setelah deploy

`php artisan migrate --force` membuat tabel role/permission, tabel `audit_logs` (dengan trigger
penolak UPDATE/DELETE), serta role bawaan **superadmin**, **admin**, **operator**.

> **Penting:** sejak Phase 10, user hanya bisa memakai Billing bila punya role Billing.
> User dengan role **superadmin di Gudang** otomatis punya semua akses. User lain
> (mis. role Gudang `admin`) akan melihat halaman *Belum ada akses* sampai superadmin
> memberi role lewat menu **Hak Akses & Audit → Akses User**. User baru muncul di daftar
> setelah login pertama.

### Pembagian role bawaan

| Role | Akses |
|---|---|
| superadmin | Semua, termasuk role & akses user. Tidak dapat diubah/dihapus. |
| admin | Semua operasional & keuangan, konfigurasi, lihat audit. Tanpa kelola role/akses user. |
| operator | Customer & layanan (lihat/tambah/ubah), tagihan, catat pembayaran, kirim pengingat, laporan. |

Permission admin & operator dapat diubah; role lain dibuat di **Role & Permission**.

### Keamanan login & session

| `.env` | Default | Fungsi |
|---|---|---|
| `GUDANG_TIMEOUT` / `GUDANG_CONNECT_TIMEOUT` | 10 / 5 detik | Gudang mati → pesan jelas, bukan menggantung |
| `GUDANG_SESSION_CHECK_INTERVAL` | 300 detik | Session web dicek ulang ke Gudang; user nonaktif/token dicabut → logout |
| `GUDANG_REVOKED_TOKEN_TTL_DAYS` | 30 | Lama token yang di-logout tetap ditolak |
| `BILLING_API_PERMISSIONS` | kosong (hanya baca) | Hak akses header `X-API-Key` |
| `SESSION_ENCRYPT` | **disarankan `true`** | Isi session (termasuk token Gudang) terenkripsi di tabel `sessions` |
| `SESSION_SECURE_COOKIE` | **`true` di production (HTTPS)** | Cookie session hanya lewat HTTPS |

Login dibatasi 10 request/menit per IP dan 5 kali gagal per email + IP.
Mengubah `SESSION_ENCRYPT` membuat semua user perlu login ulang satu kali.

### Audit trail

- Dicatat otomatis: login/gagal/logout, ganti password, CRUD customer/layanan/paket/katalog,
  arsip & pulihkan, generate, suspend/toleransi, pembayaran, konfigurasi, notifikasi manual,
  perubahan role & akses user. Generate dari scheduler tercatat sebagai pelaksana **Sistem**.
- Lihat di **Riwayat Aktivitas** dan **Riwayat Login** (permission `audit.view`).
- Tabel `audit_logs` menolak UPDATE/DELETE di level database. Pengguna database dengan hak
  `DROP TRIGGER` (mis. `root`) tetap bisa mem-bypass; untuk production gunakan user database
  aplikasi tanpa hak `TRIGGER`/`SUPER`, dan backup tabel ini secara berkala.
- Tidak ada pembersihan otomatis. Perkiraan ukuran kecil (ratusan–ribuan baris/bulan); bila nanti
  perlu diarsipkan, lakukan lewat backup + migrasi khusus, bukan dari aplikasi.
