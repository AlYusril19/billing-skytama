# Skytama Billing — Operasional Server

## Setelah update kode

Urutan lengkap (backup → update → cek → rollback) ada di [deployment/DEPLOYMENT.md](deployment/DEPLOYMENT.md). Daftar `.env` ada di [configuration/CONFIGURATION.md](configuration/CONFIGURATION.md).

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

### Folder `mobile/` tidak perlu ada di server

`mobile/` berisi kode sumber APK petugas kolektif (±0,3 MB di repo; `node_modules`, hasil build & APK
di-ignore). Server Billing tidak memakainya sama sekali. Agar tidak ikut ke hosting:

- **Deploy lewat `git archive` / unduhan ZIP GitHub**: sudah otomatis dikecualikan (`/mobile export-ignore` di `.gitattributes`).
- **Deploy lewat `git clone` / `git pull` di server**: pakai sparse-checkout sekali saja, setelah itu `git pull` biasa tidak akan menarik `mobile/` ke folder kerja:

```bash
# clone baru
git clone --filter=blob:none --no-checkout <url-repo> billing && cd billing
git sparse-checkout set --no-cone '/*' '!/mobile/'
git checkout main

# atau di clone yang sudah ada
git sparse-checkout set --no-cone '/*' '!/mobile/'   # folder mobile/ langsung hilang dari server
```

  (Di Git Bash Windows jalankan dengan `MSYS_NO_PATHCONV=1 git sparse-checkout ...` agar `/*` tidak diubah jadi path Windows. Di server Linux tidak perlu.)
- **Deploy lewat rsync/FTP**: tambahkan pengecualian `--exclude=/mobile/`.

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

Catatan: mengubah zona waktu juga menggeser tampilan jam data lama (`created_at` dsb.) sebesar 7 jam. Karena itu isi hanya di
server baru yang masih kosong; server yang sudah berisi data dibiarkan. Tanggal transaksi otomatis ke web finance tetap WIB di keduanya.

## Scheduler (generate billing otomatis)

Aktifkan di **Konfigurasi → Penagihan → Generate billing otomatis**, lalu pastikan scheduler Laravel berjalan.

Cara termudah di server Debian: buka **Sistem → Kesehatan Server** dari web produksi → **Panduan server** → tab
**Scheduler** → **Unduh pasang-scheduler.sh**, salin ke server, lalu `sudo bash pasang-scheduler.sh`. Skrip berisi folder,
PHP CLI, dan user web server itu; memasang `cron` bila perlu, baris crontab untuk user web (baris lama diganti), lalu
menguji sekali. Popup yang sama berisi letak direktori penting dan perintah Debian (paket, izin folder, Nginx, deploy).

Gudang, teknisi, dan billing di server yang sama aman dipasang bergantian: skrip hanya mengganti baris crontab milik
folder web ini. Tahan reboot: cron aktif saat boot dan baris `@reboot ... schedule:clear-cache` membersihkan kunci tugas
yang tertinggal. Skrip lama (sebelum 20 Des 2026) menghapus semua baris `schedule:run`; bila pernah dipakai, jalankan
ulang skrip baru dari halaman Kesehatan Server/Status Server ketiga web.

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

Jadwal: `services:apply-package-changes` setiap hari 00:30 WIB menerapkan jadwal ubah paket (downgrade
mulai siklus berikutnya) ke layanan; tagihan siklus baru sudah memakai harga baru walau perintah ini
belum berjalan.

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
| `notifications:tidy` | 02:45 WIB | pindahkan notifikasi lonceng yang selesai atau usang ke Riwayat (tidak dihapus) |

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
| kolektif | Petugas lapangan: hanya tugas sendiri (kunjungan & setoran yang menunggu pengesahan). Dibuat oleh migration penagihan kolektif. |

Sejak revisi pembayaran (Des 2026), operator juga bisa mengesahkan setoran kolektif dan melihat semua pembayaran. Admin dan operator **tidak bisa** dijadikan petugas kolektif. Isi role yang berlaku sekarang ada di [permissions/PERMISSIONS.md](permissions/PERMISSIONS.md), dan penjelasannya di [permissions/README.md](permissions/README.md).

Permission admin & operator dapat diubah; role lain dibuat di **Role & Permission**.

### Keamanan login & session

| `.env` | Default | Fungsi |
|---|---|---|
| `GUDANG_TIMEOUT` / `GUDANG_CONNECT_TIMEOUT` | 10 / 5 detik | Gudang mati → pesan jelas, bukan menggantung |
| `GUDANG_SESSION_CHECK_INTERVAL` | 300 detik | Session web dicek ulang ke Gudang; user nonaktif/token dicabut → logout |
| `GUDANG_REVOKED_TOKEN_TTL_DAYS` | 30 | Lama token yang di-logout tetap ditolak |
| `BILLING_API_PERMISSIONS` | kosong (hanya baca) | Hak akses key lama `BILLING_API_KEY` (header `X-API-Key`); key per project diatur di *Sistem → Klien API* |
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

> **Sandbox di server production** (`APP_ENV=production` + `DUITKU_SANDBOX=true`, mis. selama akun Duitku
> masih diverifikasi): link bayar online **disembunyikan dari pelanggan** (`{link_bayar}` WhatsApp kosong,
> tombol Bayar di portal & halaman `/bayar` mati) dan transaksi sandbox yang "dibayar" **tidak melunasi tagihan**
> (ditandai *Perlu dicek*, audit `payment.online_sandbox_ignored`). Staf yang login tetap bisa mencoba alur bayar.
> Halaman Pembayaran Online & Kesehatan Server menampilkan peringatan. Saat live: `DUITKU_SANDBOX=false`,
> kredensial produksi, `DUITKU_VERIFY_CALLBACK_IP=true`, lalu `php artisan config:cache`.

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
- Biaya transaksi Duitku ditanggung merchant (pelanggan membayar persis sisa tagihan). Bila akun
  Duitku disetel biaya dibayar pelanggan, isi `DUITKU_FEE_BEARER=customer` agar uang bersih benar.
- Biaya admin per transaksi: callback tidak membawanya, jadi `payments:sync-gateway-fees` (menit 15 & 45
  tiap jam, maks. 20 transaksi) mengambilnya dari API cek status Duitku. Bila tetap kosong, admin
  mengisinya di halaman Pembayaran Online (tombol *Biaya admin*).

Uji di sandbox: pakai nomor VA/kartu uji dari dokumentasi Duitku (menu Testing).

## Foto profil user

Foto diambil dari aplikasi Gudang (field `photo` = path di disk public Gudang, mis. `photos/abc.jpg`)
dan ditampilkan dari `{Gudang}/storage/photos/abc.jpg` di navbar, halaman **Profil Saya**, dan
**Akses User**. Foto diperbarui saat login dan saat validasi sesi berkala (±5 menit).
Sejak Des 2026 user bisa mengganti foto, biodata, dan ID Telegram dari **Profil Saya** (tab Akun / Notifikasi /
Keamanan, tata letak sama dengan web Teknisi & Gudang; klik foto = popup). Foto dipotong persegi 600 px JPEG
(`Auth\ProfilePhoto`) lalu dikirim ke Gudang `PUT /api/user/profile-update`; biodata lewat `PUT /api/user/update`
(`ApiAuthService::updateProfile/updatePhoto`). Email tetap hanya bisa diubah di Gudang.

**Popup profil rekan (Des 2026):** klik foto/nama di komentar (`components/comments`, termasuk portal mitra) dan
header chat → popup foto, nama, role, status, email, no HP (+ WhatsApp). Komponen `<x-profil-rekan :user>` +
modal `layouts/partials/profil-rekan` (dimuat di `layouts/app`). Data dari tabel `users` lokal; karena itu
`CommentService::thread` dan `ChatService` (buka percakapan) ikut memuat kolom email/nohp/role/status.
Alamat, tanggal lahir, ID Telegram tidak dikirim ke halaman.
Tanpa foto (atau foto gagal dimuat) → inisial nama.

Bila `APP_URL_API` adalah alamat internal (mis. `127.0.0.1`) yang tidak bisa dibuka dari browser user,
isi `GUDANG_PUBLIC_URL` dengan alamat Gudang yang bisa diakses user. Gudang juga harus sudah menjalankan
`php artisan storage:link`.

## MikroTik / PPPoE (Phase 11)

Billing memutus (isolir) dan memulihkan pelanggan PPPoE langsung di router MikroTik lewat
**API RouterOS** (berlaku untuk RouterOS v6 dan v7). Tidak perlu paket atau ekstensi PHP
tambahan (cukup `openssl` untuk API-SSL).

### 1. Siapkan setiap router

Buat user khusus Billing dengan hak minimal dan batasi asal koneksinya ke IP server Billing
(sebaiknya IP VPN / jaringan manajemen, **bukan** IP publik):

```routeros
/user group add name=billing-api policy=read,write,api,!local,!telnet,!ssh,!ftp,!reboot,!policy,!test,!winbox,!password,!web,!sniff,!sensitive,!romon
/user add name=billing-api group=billing-api password="PASSWORD-KUAT" address=10.10.0.5/32
# Disarankan: API-SSL (8729) dengan sertifikat, API biasa dimatikan
/ip service set api-ssl disabled=no address=10.10.0.0/24
/ip service set api disabled=yes
```

Untuk API-SSL, router butuh sertifikat (mis. `/certificate add name=api ...` lalu `sign`,
kemudian `/ip service set api-ssl certificate=api`). Sertifikat self-signed tidak diverifikasi
secara default (`ROUTEROS_VERIFY_TLS=false`); aman bila koneksi lewat VPN.
Bila terpaksa memakai API biasa (8728, tanpa TLS), **wajib** hanya lewat VPN.

Pastikan profile isolir ada di setiap router, mis. `/ppp profile` bernama **`expired`**
(mengarahkan pelanggan ke halaman pembayaran / membatasi akses).

### 2. Daftarkan router di Billing

Menu **Jaringan → Router MikroTik → Tambah Router**: host, port (8729 + centang API-SSL),
user/password API, profile isolir (`expired`). Password tersimpan terenkripsi `APP_KEY`.
Klik **Tes Koneksi** (cek login, versi RouterOS, dan profile isolir ada), lalu **Sinkronkan PPPoE**.

> `APP_KEY` jangan diganti setelah router didaftarkan: password router tidak bisa dibuka lagi
> (isi ulang password setiap router bila terpaksa mengganti `APP_KEY`).

### 3. Petakan layanan

Menu **Pemetaan PPPoE**: pilih layanan → router → username secret (saran diambil dari secret
yang belum dipetakan pada sinkronisasi terakhir). Secret dicek langsung ke router saat disimpan.
Layanan yang belum dipetakan tetap bisa disuspend seperti sebelumnya (hanya status Billing),
kecuali `NETWORK_REQUIRE_MAPPING=true`.

### 4. Alur suspend & restore

- **Review Suspend** → pilih layanan → Suspend. Layanan terpetakan dibuatkan *tindakan jaringan*;
  admin dengan `network.actions.approve` langsung menyetujui, user lain menunggu persetujuan.
  Eksekusi: baca secret → ganti profile ke `expired` (atau disable bila router tanpa profile isolir)
  → putus sesi aktif → **baca ulang untuk verifikasi** → baru status layanan menjadi *Suspend*.
  Router mati / tidak merespons = gagal (dicoba ulang 3× untuk gangguan koneksi), status tetap *Aktif*.
- Pembayaran **tidak** memulihkan layanan otomatis. **Review Restore** menampilkan layanan suspend;
  yang sudah tidak menunggak bisa direstore, yang masih menunggak hanya dengan alasan.
  Restore mengembalikan profile asal yang dicatat saat suspend.
- Toleransi yang diberikan setelah suspend disetujui tetap dihormati (tindakan dibatalkan otomatis).
- Arsip customer membuat permintaan suspend yang **menunggu persetujuan** (tidak langsung dieksekusi).
- Riwayat & log per langkah: menu **Tindakan Jaringan**. Gagal → tombol **Ulangi**.

### 5. Worker antrian & jadwal

Tindakan jaringan dijalankan oleh antrian `network` (`QUEUE_CONNECTION=database`).
Jadwal (butuh `schedule:run` setiap menit): `network:monitor` (health tiap 2 menit + monitoring client, sync secret
tiap 15 menit, hanya baca), `network:process-actions` tiap menit (retry/pemulihan), pangkas log sync > 90 hari.

`network:monitor` adalah satu proses yang berjalan ±60 menit dengan **koneksi API tetap** ke setiap router, lalu
dimulai ulang oleh scheduler pada menit berikutnya (`withoutOverlapping`, latar belakang). Akibatnya router hanya
mencatat ±1 login API per jam (*user … logged in via api*), bukan ±34 login per jam seperti saat `network:health`
dan `network:sync` dijalankan terpisah. Koneksi yang putus (router reboot / timeout) otomatis login ulang pada
putaran berikutnya; mengubah host/port/user/password router juga memicu login ulang. Login tambahan hanya terjadi
saat suspend/restore, tes koneksi, sinkron manual, atau tombol **Cek sekarang**. Kembali ke cara lama:
`NETWORK_PERSISTENT_MONITOR=false` (lalu `php artisan config:cache` bila memakai cache config).
Setelah deploy kode baru, proses lama tetap berjalan sampai ±60 menit. Untuk langsung memakai kode baru, hentikan
prosesnya (`pkill -f "artisan network:monitor"` di Debian); scheduler memulai proses baru pada menit berikutnya.
Statusnya terlihat di **Sistem → Kesehatan Server** (baris *Pemantau jaringan* dan *Router terakhir dicek*).

**Production (Debian)** — jalankan worker sebagai service systemd lalu set `NETWORK_SCHEDULER_WORKER=false`:

```ini
# /etc/systemd/system/billing-network-worker.service
[Unit]
Description=Skytama Billing - network queue worker
After=network.target mysql.service

[Service]
User=www-data
WorkingDirectory=/var/www/billing
ExecStart=/usr/bin/php artisan queue:work --queue=network --tries=1 --timeout=120 --sleep=3 --max-time=3600
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now billing-network-worker
# setelah deploy kode baru:
php artisan queue:restart
```

Cron scheduler (Debian): `* * * * * www-data cd /var/www/billing && php artisan schedule:run >> /dev/null 2>&1`
(di `/etc/cron.d/billing`).

**XAMPP / uji coba** — biarkan `NETWORK_SCHEDULER_WORKER=true`: scheduler menjalankan worker tiap menit
(tindakan dieksekusi paling lambat ±1 menit setelah disetujui).

### 6. `.env` (opsional, ada default)

```dotenv
ROUTEROS_VERIFY_TLS=false          # true bila sertifikat router valid
NETWORK_QUEUE=network
NETWORK_SCHEDULER_WORKER=true      # false bila worker systemd sudah berjalan
NETWORK_MAX_ATTEMPTS=3             # percobaan bila router tidak dapat dihubungi
NETWORK_OFFLINE_ALERT_MINUTES=10   # notifikasi web + Telegram bila router mati selama ini
NETWORK_PERSISTENT_MONITOR=true    # koneksi API tetap (±1 login/jam per router); false = health/sync login tiap jalan
NETWORK_CLIENT_DOWN_GRACE_MINUTES=5 # PPPoE terputus selama ini baru dihitung down
NETWORK_OUTAGE_MIN_CLIENTS=3       # dugaan gangguan massal per desa/router: minimal N client down
NETWORK_OUTAGE_MIN_PERCENT=30      # ... dan minimal sekian persen client terpantau
NETWORK_REQUIRE_MAPPING=false      # true = layanan belum dipetakan tidak bisa disuspend
```

Router mati ≥ 10 menit (dan saat pulih) serta dugaan gangguan massal per desa / router dikirim ke
Pusat Notifikasi web dan Telegram. Penerima Telegram: **Konfigurasi → Notifikasi → Chat ID Telegram
jaringan** (grup NOC/teknisi); bila kosong memakai chat ID admin. Client yang down sendiri tidak
dikirim per orang, cukup tampil di **Jaringan → Monitoring Client** dan API monitoring.
Tindakan yang gagal tetap dikirim ke chat admin.

## Portal pelanggan & pembayaran online mandiri (Phase 12)

Alamat portal: `{APP_URL}/portal` (login pelanggan, terpisah dari login admin/Gudang).

### Mengaktifkan

1. `php artisan migrate --force` (tabel `customer_accounts`, `customer_account_tokens`,
   `customer_change_requests`, kolom `online_payments.source`, permission `portal.view` & `portal.manage`
   untuk role admin & operator, konfigurasi notifikasi baru).
2. Duitku: isi `.env` seperti bagian *Pembayaran online (Duitku)* di atas. Tanpa kredensial, portal tetap
   jalan (lihat tagihan, riwayat, profil) tetapi tombol bayar tidak muncul.
3. WhatsApp (Konfigurasi → Notifikasi) dipakai untuk link aktivasi, reset password, instruksi bayar,
   pembayaran gagal/kedaluwarsa, dan perubahan status layanan. Bila WhatsApp nonaktif, admin melihat
   link aktivasi sekali di layar untuk dikirim manual. Pengaturan baru:
   `notify_portal_transactions` dan `notify_service_status` (default aktif, hanya bila WhatsApp aktif).
4. Tambahkan `{link_portal}` ke template WhatsApp bila ingin menyertakan alamat portal.

### Alur akun

- **Undang**: Detail customer → kartu *Portal Pelanggan* → **Undang ke Portal**. Link (24 jam, sekali pakai)
  dikirim ke WhatsApp customer; pelanggan membuat password sendiri.
- **Aktivasi mandiri**: pelanggan isi No. Pelanggan + NIK + No. HP di `/portal/aktivasi`. Bila cocok,
  permintaan muncul di menu **Portal Pelanggan**; admin **Setujui & Kirim Link** atau **Tolak**.
- **Lupa password**: pelanggan meminta link reset (60 menit) ke WhatsApp terdaftar.
- **Nonaktifkan**: kartu Portal Pelanggan di detail customer. Sesi & token pelanggan langsung berakhir.
  Customer yang diarsipkan otomatis tidak bisa login.
- **Ubah No. HP / alamat**: pelanggan mengajukan dari Profil; admin menyetujui di menu Portal Pelanggan.
  Email bisa diubah langsung oleh pelanggan.

### Scheduler baru

```text
payments:reconcile-online   setiap hari 03:15 WIB
payments:sync-gateway-fees  menit 15 & 45 tiap jam (biaya admin Duitku transaksi lunas)
```

Rating pelanggan semu (prioritas gangguan & kandidat undian, lihat [modules/CUSTOMER-RATING.md](modules/CUSTOMER-RATING.md)):

```text
customers:rate              setiap hari 04:00 WIB   (manual: php artisan customers:rate [--customer=ID])
```

Mengecek ulang transaksi gagal/kedaluwarsa 3 hari terakhir ke API status Duitku (callback yang hilang)
dan menandai *Perlu dicek* transaksi dibayar yang tidak punya catatan pembayaran/saldo.

### Uji sandbox (tanpa uang sungguhan)

1. `.env`: `DUITKU_ENABLED=true`, `DUITKU_SANDBOX=true`, merchant code & API key **sandbox**.
2. `APP_URL` harus bisa diakses Duitku untuk callback (tunnel ngrok/cloudflared di lokal).
   Callback URL di dashboard Duitku: `{APP_URL}/api/payments/duitku/callback`.
3. Undang customer uji, aktivasi, login di `/portal`, buka tagihan → **Bayar Online** → **Pilih Metode & Bayar**
   (popup Duitku sandbox) → bayar dengan nomor VA / QRIS uji dari dokumentasi Duitku (menu Testing).
4. Pastikan: halaman transaksi berubah ke *Pembayaran berhasil*, tagihan *Lunas*, ada baris pembayaran
   metode Duitku, audit `payment.callback_received` & `payment.online_paid`.
5. Uji juga: tutup popup tanpa bayar (tetap *Menunggu*), biarkan kedaluwarsa (*Kedaluwarsa*, tidak ada
   pembayaran), dan isi saldo saat tidak ada tagihan.

Automated test memakai gateway palsu (`Http::fake`), tidak pernah menghubungi Duitku.

## Landing page SKYTAMA (Phase 13)

Langkah pemasangan (domain, `.env`, migrate, GD) ada di [LANDING.md](LANDING.md) bagian 11. Variabel `.env`:

| Variabel | Isi |
|---|---|
| `LANDING_DOMAIN` | Domain situs publik, mis. `skytama.com`. Kosong = situs di `/site` (dev). |
| `LANDING_PORTAL_URL` | Opsional. URL tombol "Login Pelanggan". Default `APP_URL/portal/login`. |

## Koneksi API dari web & klien API per project

### Setelah deploy

```bash
php artisan migrate --force          # tabel integration_settings & api_clients
php artisan config:cache             # aman: nilai dari web tetap dibaca saat runtime
```

Tidak ada yang perlu diubah di `.env`: WhatsApp, Telegram & Duitku tetap memakai `.env` sampai superadmin mengisi nilai di
**Sistem → Koneksi API**, dan `BILLING_API_KEY` lama tetap berlaku. **Gudang (login) tetap hanya dari `.env`**
(`APP_URL_API`, `GUDANG_*`) — diisi programmer saat instalasi.

Darurat (nilai web salah): `php artisan integrations:reset all --force` mengembalikan semua koneksi web ke `.env`.

### Memindahkan integrasi ke key per project

1. Superadmin membuat project di **Sistem → Klien API** (mis. `web-teknisi`), mencentang izin seperlunya, opsional whitelist IP server project.
2. Salin API key yang tampil (sekali) ke `.env` web project tersebut sebagai `X-API-Key`.
3. Pastikan kolom *Terakhir dipakai* terisi. Setelah semua project pindah, kosongkan `BILLING_API_KEY` di `.env` Billing lalu `php artisan config:cache`.
4. Key bocor → **Ganti API key** (key lama langsung ditolak) atau **Nonaktifkan** project.
