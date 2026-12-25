# Konfigurasi

Konfigurasi ada di tiga tempat:

1. **`.env`**: alamat dan kredensial sistem luar, serta perilaku server. Dibaca lewat `config/*.php`; variabel khusus proyek ada di `config/services.php` dan `landing/config/landing.php`.
2. **Tabel `integration_settings`** (menu **Sistem → Koneksi API**, khusus superadmin): kredensial, alamat, timeout & status koneksi ke WhatsApp (Fonnte), Telegram, Duitku. **Menimpa `.env`**; field kosong = memakai `.env`. Lihat bagian 4. **Gudang (login) tetap hanya dari `.env`** — disiapkan programmer saat instalasi, tanpa campur tangan user.
3. **Tabel `configurations`**: aturan bisnis yang diubah admin dari menu **Konfigurasi** (permission `configurations.manage`). Dibaca lewat `ConfigurationService`. Nilai awalnya dari `ConfigurationSeeder`.

API key server lain yang mengambil data Billing diatur per project di **Sistem → Klien API** (tabel `api_clients`, bagian 5); `BILLING_API_KEY` di `.env` tetap berlaku sebagai cadangan.

> **Aturan keamanan**
> - `.env` **tidak pernah** di-commit dan tidak ditulis ke dokumen, chat, atau tiket.
> - Template aman ada di [`.env.example`](../../.env.example): semua kredensial kosong.
> - Setelah mengubah `.env` di production, jalankan `php artisan config:cache`.
> - Kredensial router MikroTik **tidak** ada di `.env`. Kredensial itu disimpan terenkripsi (cast `encrypted`, kunci `APP_KEY`) di tabel `network_routers`. Karena itu **mengganti `APP_KEY` membuat password router tidak bisa dibaca** dan semua session menjadi tidak valid.

## 1. Variabel `.env` khusus proyek

Kolom "Wajib" menandai variabel yang harus diisi agar fitur inti berjalan.

### Inti

| Variabel | Bawaan | Wajib | Fungsi |
|---|---|---|---|
| `APP_KEY` | – | ya | Kunci enkripsi (session, password router). Buat dengan `php artisan key:generate`, **sekali** saja per server. |
| `APP_URL` | – | ya | URL publik aplikasi. Dipakai untuk callback Duitku dan link bayar. |
| `APP_TIMEZONE` | `UTC` | disarankan | Isi `Asia/Jakarta` di server baru; jangan diganti di server yang sudah berisi data. Mempengaruhi jatuh tempo, overdue, dan jadwal. Lihat OPERATIONS.md bagian Zona waktu. |
| `APP_URL_API` | – | ya | Base URL Gudang untuk login (tanpa `/api`). Lihat bagian Gudang di bawah. |
| `DB_*` | – | ya | `.env.example` menyediakan tiga pilihan siap pakai: **A** MySQL/MariaDB XAMPP (aktif), **B** MySQL/MariaDB Debian dengan user khusus, **C** SQLite (hanya demo satu komputer). Aktifkan satu, beri `#` pada yang lain. |
| `SESSION_ENCRYPT` | `true` di example | disarankan | Mengenkripsi isi session, termasuk token Gudang. |
| `SESSION_SECURE_COOKIE` | – | ya di HTTPS | Cookie session hanya dikirim lewat HTTPS. |
| `SESSION_IDLE_TIMEOUT` | `10` menit | – | Logout otomatis bila user admin tidak beraktivitas (mouse, keyboard, sentuh, buka halaman) selama N menit. `0` = nonaktif. Polling halaman live tidak dihitung aktivitas. |
| `SESSION_IDLE_WARNING` | `60` detik | – | Peringatan hitung mundur muncul sekian detik sebelum logout otomatis. |
| `QUEUE_CONNECTION` | `database` | ya | Antrian `network` memakai tabel `jobs`. |

### Gudang (login & master user)

| Variabel | Bawaan | Fungsi |
|---|---|---|
| `APP_URL_API` | – (**wajib**) | Base URL API Gudang. Tanpa ini tidak ada yang bisa login. |
| `GUDANG_PUBLIC_URL` | kosong = `APP_URL_API` | Alamat Gudang yang bisa dibuka browser, untuk foto profil. |
| `GUDANG_CONNECT_TIMEOUT` / `GUDANG_TIMEOUT` | 5 / 10 detik | Batas waktu request ke Gudang. |
| `GUDANG_SESSION_CHECK_INTERVAL` | 300 detik | Jeda cek ulang session web ke Gudang. |
| `GUDANG_REVOKED_TOKEN_TTL_DAYS` | 30 | Lama token yang sudah logout tetap ditolak. |

### API

| Variabel | Bawaan | Fungsi |
|---|---|---|
| `BILLING_API_KEY` | kosong = hanya key project | Key lama header `X-API-Key` (cadangan). Integrasi baru memakai key per project dari *Sistem → Klien API*. |
| `BILLING_API_PERMISSIONS` | kosong = semua `*.view` kecuali `audit.view` | Hak key lama, dipisah koma. |
| `FINANCE_API_REQUIRE_HTTPS` | `true` | API finance menolak HTTP di production. `false` bila proxy tidak meneruskan status HTTPS. |
| `FINANCE_API_PER_MINUTE` | `120` | Batas permintaan API finance per klien per menit. |

### Notifikasi

| Variabel | Bawaan | Fungsi |
|---|---|---|
| `WHATSAPP_DRIVER` | `log` | `log` (hanya ditulis ke `laravel.log`) atau `fonnte`. |
| `FONNTE_TOKEN` | – | Token Fonnte (rahasia). |
| `FONNTE_URL` | `https://api.fonnte.com/send` | Endpoint Fonnte. |
| `TELEGRAM_DRIVER` | `log` | `log` atau `telegram`. |
| `TELEGRAM_BOT_TOKEN` | – | Token bot (rahasia). Chat ID admin diatur di menu Konfigurasi. |

### Duitku (pembayaran online)

| Variabel | Bawaan | Fungsi |
|---|---|---|
| `DUITKU_ENABLED` | `false` | Saklar fitur. |
| `DUITKU_SANDBOX` | `true` | `true` memakai server uji Duitku. |
| `DUITKU_MERCHANT_CODE` / `DUITKU_API_KEY` | – | Kredensial dari dashboard Duitku (rahasia). |
| `DUITKU_EXPIRY_MINUTES` | 1440 | Masa berlaku invoice Duitku. |
| `DUITKU_VERIFY_CALLBACK_IP` | `false` | Tolak callback dari IP di luar daftar resmi. Daftar IP ada di `config/services.php`. Aktifkan di production bila server tidak di belakang proxy. |
| `DUITKU_TIMEOUT` | 15 detik | Batas waktu request ke Duitku. |

Callback Duitku dikirim ke `{APP_URL}/api/payments/duitku/callback` dan harus bisa diakses publik.

### MikroTik / jaringan

| Variabel | Bawaan | Fungsi |
|---|---|---|
| `ROUTEROS_VERIFY_TLS` | `false` | Verifikasi sertifikat API-SSL. Router umumnya memakai sertifikat self-signed. |
| `NETWORK_QUEUE` | `network` | Nama antrian job tindakan jaringan. |
| `NETWORK_SCHEDULER_WORKER` | `true` | Scheduler ikut menjalankan worker antrian tiap menit. Matikan bila worker dijalankan oleh systemd/supervisor. |
| `NETWORK_MAX_ATTEMPTS` | 3 | Jumlah percobaan bila router tidak bisa dihubungi. |
| `NETWORK_PERSISTENT_MONITOR` | `true` | `network:monitor` memakai satu koneksi API tetap per router (±1 login per jam di log MikroTik). `false` = `network:health` & `network:sync` terjadwal, login setiap kali jalan. |
| `NETWORK_OFFLINE_ALERT_MINUTES` | 10 | Router dianggap mati setelah sekian menit tidak terlihat (notifikasi web + Telegram). |
| `NETWORK_CLIENT_DOWN_GRACE_MINUTES` | 5 | PPPoE pelanggan terputus selama ini baru dihitung down di Monitoring Client. |
| `NETWORK_OUTAGE_MIN_CLIENTS` | 3 | Dugaan gangguan massal per desa / router: minimal jumlah client down. |
| `NETWORK_OUTAGE_MIN_PERCENT` | 30 | ... dan minimal persentase client terpantau yang down. |
| `NETWORK_REQUIRE_MAPPING` | `false` | `true` menolak suspend layanan yang belum dipetakan PPPoE. |

### Penagihan kolektif & landing page

| Variabel | Bawaan | Fungsi |
|---|---|---|
| `COLLECTION_OFFLINE_MAX_HOURS` | 24 | Aplikasi kolektif offline menolak input baru bila belum sinkron selama sekian jam. |
| `LANDING_DOMAIN` | kosong = `{APP_URL}/site` | Domain situs publik. |
| `LANDING_PORTAL_URL` | kosong = `{APP_URL}/portal/login` | Tujuan tombol "Login Pelanggan" di situs publik. |

Variabel bawaan Laravel lainnya (`MAIL_*`, `REDIS_*`, `AWS_*`, `CACHE_*`, `LOG_*`) tidak dipakai khusus oleh proyek ini. Biarkan sesuai `.env.example`, kecuali server membutuhkannya.

## 2. Pengaturan di menu Konfigurasi (tabel `configurations`)

| Grup | Kunci | Fungsi |
|---|---|---|
| billing | `billing_mode` | `global` (jatuh tempo = tanggal tagih periode) atau `per_service` (`billing_day` layanan) |
| | `billing_day` | Tanggal tagih global |
| | `invoice_prefix` | Prefix nomor invoice (bawaan `INV`) |
| | `prorate_enabled` | Prorata aktivasi, suspend, dan restore. Diubah oleh pemegang `billing.prorate` |
| | `suspend_after_days` | Batas hari lewat jatuh tempo sebelum masuk kandidat suspend (bawaan 15) |
| | `auto_generate_enabled`, `auto_generate_day` | Generate tagihan otomatis mulai tanggal tertentu (1–28) |
| collection | `collection_target_1`, `collection_target_2` | Target penagihan global (%) |
| company | `company_name`, `company_short_name`, `company_address`, `company_phone`, `company_email`, `company_logo` | Identitas di invoice, kwitansi, pesan, dan landing page |
| general | `timezone` | Zona waktu tampilan |
| notification | `notification_whatsapp_enabled`, `notification_telegram_enabled` | Saklar global notifikasi |
| | `notify_invoice_issued`, `notify_payment_received`, `notify_portal_transactions`, `notify_service_status` | Jenis pesan yang dikirim |
| | `notify_due_reminder_days`, `notify_overdue_days` | Hari pengingat, dipisah koma |
| | `telegram_admin_chat_ids` | Chat ID Telegram admin |
| | `template_*` | Template pesan WhatsApp |
| customer | `customer_code_prefix`, `customer_code_format`, `customer_code_digits`, `customer_code_start`, `customer_code_reset` | Format kode pelanggan baru. Token pola: `{PREFIX}`, `{TAHUN}`, `{TH}`, `{BULAN}`, `{NOMOR}` (wajib). Nomor urut di tabel `code_sequences`, bisa diulang tiap tahun/bulan. Kode lama tidak berubah; maks. 30 karakter |
| service | `service_prefix` | ⚠️ Tersimpan, tetapi **tidak dipakai** kode. Nomor layanan selalu `SVC000001`. |

Pengaturan landing page (banner, teks, nomor WhatsApp, dan lainnya) ada di tabel `landing_settings`, dikelola dari menu Landing Page. Lihat [../LANDING.md](../LANDING.md) bagian 6.

## 3. Konfigurasi aplikasi mobile kolektif

Aplikasi PWA/APK di `mobile/kolektif` **tidak** menyimpan kredensial. Alamat server diisi di layar login, atau dikunci saat build rilis dengan `--lock-server`. Login memakai akun Gudang yang sama. Build rilis hanya mau terhubung ke server `https://`. Build dan konfigurasinya dijelaskan di `mobile/kolektif/README.md` dan [../COLLECTION.md](../COLLECTION.md) bagian 10.

## 4. Koneksi API dari web (tabel `integration_settings`)

Menu **Sistem → Koneksi API** (superadmin; API `GET/PUT/DELETE /api/v1/system/integrations`). Field yang bisa diatur:

| Koneksi | Field (key config) | Rahasia |
|---|---|---|
| WhatsApp | `driver` (`log`/`fonnte`), `fonnte_token`, `fonnte_url` | `fonnte_token` |
| Telegram | `driver` (`log`/`telegram`), `bot_token` | `bot_token` |
| Duitku | `enabled`, `sandbox`, `merchant_code`, `api_key`, `expiry_minutes`, `timeout`, `verify_callback_ip`, `fee_bearer` | `api_key` |

Aturan:

- **Urutan nilai**: nilai web → `.env` → bawaan `config/services.php`. Mengosongkan field / tombol *Kembalikan semua ke .env* menghapus nilai web.
- **Rahasia** dienkripsi dengan `APP_KEY` (`Crypt`), tidak pernah ditampilkan ulang utuh (hanya `abc••••••••xyz`), tidak tercatat di audit (hanya `[rahasia baru]`). Mengganti `APP_KEY` membuat rahasia web tidak terbaca → otomatis kembali ke `.env` (tercatat di log); isi ulang dari web.
- **Diterapkan saat runtime** oleh `IntegrationServiceProvider` (provider pertama) dengan cache `integration_settings:v1` yang di-flush setiap simpan, jadi tetap berlaku setelah `php artisan config:cache` (config cache tidak ikut membekukan nilai web). Tabel belum ada (migrate awal) → `.env`.
- **Gudang tidak termasuk**: `services.gudang.*` hanya dibaca dari `.env` (bagian 1), karena login semua user bergantung padanya dan alamatnya diisi programmer.
- Darurat dari server: `php artisan integrations:reset all --force` (atau `whatsapp`/`telegram`/`duitku`).

## 5. Klien API per project (tabel `api_clients`)

Menu **Sistem → Klien API** (superadmin; API `/api/v1/system/api-clients`). Tiap project punya `code` unik, API key sendiri
(`skb_…`, disimpan sebagai SHA-256, ditampilkan sekali), daftar permission (bawaan hanya baca), whitelist IP/CIDR opsional,
status aktif, dan *terakhir dipakai*. Detail pemakaian di [API.md](../API.md) bagian 1 & 8b.
