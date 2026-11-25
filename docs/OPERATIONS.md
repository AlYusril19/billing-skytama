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

## Kinerja & server untuk banyak user

Diukur pada data uji 1.500 customer, 1.650 layanan, 19.800 tagihan, 17.325 pembayaran (MySQL XAMPP):
semua halaman < 0,4 detik, sebagian besar < 0,1 detik. Ringkasan dashboard, laporan, piutang, umur
piutang, dan review suspend dihitung dengan SUM/COUNT di database (tidak memuat semua tagihan ke
memori), dan daftar panjang dipaginasi.

### 1. Jangan pakai `php artisan serve` untuk uji banyak user / production

Di Windows, `php artisan serve` (server bawaan PHP) **memproses satu request per waktu**. Satu halaman
memuat ±12 file CSS/JS, jadi beberapa user/tab sekaligus — atau satu request yang menunggu Gudang —
membuat semua request lain antre (terukur: 8 request bersamaan selesai berurutan, yang terakhir
menunggu ±2,7 detik). Gejala: halaman "tidak mau reload", tampilan setengah jadi tanpa CSS.

Pakai **Apache XAMPP** (sudah multi-thread, `ThreadsPerChild 150`). Contoh virtual host di port 8081
(`C:\xampp\apache\conf\extra\httpd-vhosts.conf`):

```apache
Listen 8081
<VirtualHost *:8081>
    DocumentRoot "C:/xampp/htdocs/billing - by Claude/public"
    <Directory "C:/xampp/htdocs/billing - by Claude/public">
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog "logs/billing-error.log"
    CustomLog "logs/billing-access.log" common
</VirtualHost>
```

Lalu `.env`: `APP_URL=http://<alamat-server>:8081`, restart Apache dari XAMPP Control Panel.
Hal yang sama disarankan untuk aplikasi **Gudang** (`APP_URL_API`), karena setiap login & cek sesi
Billing memanggil Gudang.

### 2. Aktifkan OPcache (`C:\xampp\php\php.ini`)

Terukur: 292 ms → 51 ms per request (±6× lebih cepat). Hapus tanda `;` dan atur:

```ini
zend_extension=opcache
opcache.enable=1
opcache.memory_consumption=192
opcache.interned_strings_buffer=16
opcache.max_accelerated_files=20000
opcache.validate_timestamps=1
opcache.revalidate_freq=2
```

(`validate_timestamps=0` paling cepat untuk production, tetapi setiap update kode wajib restart Apache.)

### 3. MySQL (`C:\xampp\mysql\bin\my.ini`)

Default XAMPP `innodb_buffer_pool_size=16M` terlalu kecil. Untuk server dengan RAM ≥ 4 GB:

```ini
innodb_buffer_pool_size=512M
innodb_log_file_size=128M
```

Restart MySQL setelah mengubah.

### 4. Laravel production

```env
APP_ENV=production
APP_DEBUG=false
LOG_LEVEL=warning
SESSION_ENCRYPT=true
```

Setelah setiap update kode: `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`,
`php artisan optimize` (cache config, route, view, event). `public/build` tidak ikut git: jalankan
`npm ci && npm run build` di server (atau salin folder `public/build`).

### 5. Vite / `npm run dev`

`npm run dev` hanya untuk mengubah CSS halaman login (Tailwind). Selama berjalan, ia membuat file
`public/hot`: halaman login mengambil CSS dari server Vite, dan **browser me-reload sendiri setiap
file view berubah**. Saat Vite lambat/berhenti, halaman login tampil tanpa CSS (terlihat seperti
kode). Untuk uji coba biasa & production: hentikan `npm run dev` dan pastikan `public/hot` tidak ada.

## Pembayaran online (Duitku)

Pelanggan membayar tagihan lewat link dari aplikasi; Duitku menampilkan pilihan Virtual Account,
QRIS, e-wallet, kartu kredit, dan gerai retail. Pembayaran sukses **tercatat otomatis** ke tagihan
(metode "Duitku (online)"), lengkap dengan audit trail, notifikasi bukti bayar WhatsApp, dan info
Telegram ke admin.

### 1. Siapkan akun Duitku

1. Daftar / login di dashboard Duitku, buat **Proyek**. Catat **Merchant Code** dan **API Key**.
2. Di pengaturan proyek, isi:
   - **Callback URL**: `{APP_URL}/api/payments/duitku/callback`
   - **Return URL**: tidak perlu (aplikasi mengirim return URL per transaksi).
3. Callback hanya bisa diterima bila server dapat diakses publik (port 80/443, sebaiknya HTTPS).
   Untuk uji coba di komputer lokal gunakan tunnel (mis. ngrok/cloudflared) dan set `APP_URL` ke alamat tunnel.

### 2. `.env`

```env
APP_URL=https://billing.domainanda.com   # dipakai untuk link bayar & callback
DUITKU_ENABLED=true
DUITKU_SANDBOX=true                      # false setelah uji coba selesai (production)
DUITKU_MERCHANT_CODE=DXXXX
DUITKU_API_KEY=xxxxxxxxxxxxxxxx
DUITKU_EXPIRY_MINUTES=1440               # masa berlaku satu invoice Duitku (menit)
DUITKU_VERIFY_CALLBACK_IP=false          # true: hanya terima callback dari IP resmi Duitku
```

Lalu `php artisan config:clear` (atau `php artisan optimize` di production). Kredensial tidak
disimpan di database dan tidak tampil di aplikasi.

> `DUITKU_VERIFY_CALLBACK_IP=true` hanya bila server menerima IP asli pengirim (tidak di belakang
> proxy/CDN). Callback selalu diverifikasi signature HMAC-SHA256 walau opsi ini mati.

### 3. Cara pakai

- **Detail billing → Pembayaran Online**: salin **Link bayar untuk pelanggan** dan kirim ke pelanggan.
  Link tetap berlaku sampai tagihan lunas; invoice Duitku baru dibuat otomatis bila yang lama kedaluwarsa.
- **WhatsApp otomatis**: tambahkan kode `{link_bayar}` ke template pesan di **Konfigurasi → Notifikasi**,
  mis. `Bayar online: {link_bayar}`. Kosong otomatis bila Duitku nonaktif / tagihan lunas.
- **Menu Pembayaran Online**: semua transaksi, status, metode bayar, dan tombol **Cek Status**.
  Permission: `payments.online` (bawaan: superadmin, admin, operator).
- **Perlu dicek**: bila pelanggan membayar online padahal tagihan sudah dilunasi manual (atau sebagian),
  transaksi ditandai *Perlu dicek* dan admin mendapat Telegram — lakukan refund/pengalihan secara manual.

### 4. Keamanan & keandalan

- Status hanya berubah dari **callback bertanda tangan** atau **API cek status Duitku**; parameter
  `resultCode` di URL kembali tidak pernah dipercaya.
- Callback diulang Duitku (sampai 5×) aman: pembayaran hanya tercatat sekali.
- Nominal callback harus sama dengan nominal invoice.
- Cadangan bila callback tidak sampai: `payments:sync-online` (scheduler, tiap 30 menit, maks. 20
  transaksi; API cek status Duitku dibatasi frekuensinya, jangan dijalankan lebih sering).
- Biaya transaksi Duitku ditanggung merchant (pelanggan membayar persis sisa tagihan).

Uji di sandbox: pakai nomor VA/kartu uji dari dokumentasi Duitku (menu Testing).

## Foto profil user

Foto diambil dari aplikasi Gudang (field `photo` = path di disk public Gudang, mis. `photos/abc.jpg`)
dan ditampilkan dari `{Gudang}/storage/photos/abc.jpg` di navbar, halaman **Profil Saya**, dan
**Akses User**. Foto diperbarui saat login dan saat validasi sesi berkala (±5 menit).
Tanpa foto (atau foto gagal dimuat) → inisial nama.

Bila `APP_URL_API` adalah alamat internal (mis. `127.0.0.1`) yang tidak bisa dibuka dari browser user,
isi `GUDANG_PUBLIC_URL` dengan alamat Gudang yang bisa diakses user. Gudang juga harus sudah menjalankan
`php artisan storage:link`.
