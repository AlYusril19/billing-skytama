# Arsitektur Skytama Billing

Dokumen ini menjelaskan bagaimana kode disusun. Tujuannya supaya developer bisa cepat menemukan tempat yang harus diubah, baik untuk menambah fitur maupun saat mencari penyebab error.

Rincian lain ada di dokumen terpisah:

- Daftar URL web dan API per modul: [ROUTES.md](ROUTES.md)
- Cara menambah fitur, konvensi, dan menjalankan test: [DEVELOPMENT.md](DEVELOPMENT.md)
- Langkah saat ada error: [TROUBLESHOOTING.md](TROUBLESHOOTING.md)
- Tabel database: [DATABASE.md](DATABASE.md)
- Kontrak API untuk frontend: [API.md](API.md)
- Alasan di balik keputusan desain: [DECISIONS.md](DECISIONS.md)
- Skema lengkap & ERD (otomatis): [database/SCHEMA.md](database/SCHEMA.md), [database/ERD.md](database/ERD.md)
- Aturan bisnis per modul: [modules/BUSINESS-LOGIC.md](modules/BUSINESS-LOGIC.md)
- Role & permission: [permissions/README.md](permissions/README.md)

---

## 1. Gambaran besar

Skytama Billing adalah aplikasi **Laravel 12** (PHP 8.2+, MySQL/MariaDB) dengan satu basis kode.

Versi terpasang (diperiksa 29 Nov 2026 dari `composer.lock` dan `package.json`):

| Paket | Versi |
|---|---|
| Laravel | 12.x (12.74.0) |
| PHP dev | 8.2.12 (XAMPP) |
| MariaDB dev | 10.4.32 |
| spatie/laravel-permission | 6.25 |
| openspout/openspout (import Excel) | 4.28 |
| laravel/breeze (dasar login, diubah ke Gudang) | 2.4 |
| PHPUnit / Pint | 11.5 / 1.30 |
| Vite / Tailwind (halaman login) | 7 / 3 |
| Select2 (salinan lokal di `public/assets/vendor/libs/select2`) | 4.1.0-rc.0 |
| Capacitor (APK kolektif, `mobile/kolektif`) | 7 |

```mermaid
flowchart LR
  subgraph Pengguna
    Staf[Staf ISP<br/>browser]
    Petugas[Petugas kolektif<br/>PWA / APK]
    Pelanggan[Pelanggan]
    Publik[Calon pelanggan]
    FE[Frontend / server lain]
  end
  subgraph Billing["Skytama Billing (Laravel)"]
    Web[Web admin Blade]
    API[API v1]
    Portal[Portal pelanggan]
    Landing[Modul landing/]
    Svc[Services<br/>aturan bisnis]
    Sched[Scheduler + antrian network]
    DB[(MariaDB)]
  end
  Gudang[(Gudang<br/>login & user)]
  Duitku[Duitku]
  Router[MikroTik RouterOS]
  WA[Fonnte WA / Telegram]

  Staf --> Web
  Petugas -->|sinkron offline| API
  Pelanggan --> Portal
  Publik --> Landing
  FE --> API
  Web --> Svc
  API --> Svc
  Portal --> Svc
  Landing --> Svc
  Sched --> Svc
  Svc --> DB
  Web -. token .-> Gudang
  API -. token .-> Gudang
  Svc --> Duitku
  Duitku -->|callback| API
  Sched --> Router
  Sched --> WA
```

Aplikasi ini punya beberapa "pintu masuk":

| Pintu | Pengguna | Autentikasi | File route |
|---|---|---|---|
| **Web admin** (Blade + Sneat) | Staf ISP | Session guard `web`. Login memakai akun Gudang. | `routes/web.php`, `routes/auth.php` |
| **API v1** `/api/v1/...` | Frontend terpisah dan server lain | `Authorization: Bearer <token Gudang>` atau `X-API-Key` | `routes/api.php` |
| **Portal pelanggan** `/portal/...` dan `/api/v1/portal/...` | Pelanggan | Guard `customer` (session) atau token portal | `routes/web.php`, `routes/api.php` |
| **Landing page** domain `LANDING_DOMAIN` (dev: `/site`) dan `/api/v1/landing/public/...`, `/api/v1/public/...` | Calon pelanggan, frontend situs | Tanpa login (rate limit per IP) | `landing/routes/*` — lihat [LANDING.md](LANDING.md) |
| **Aplikasi petugas kolektif** `/kolektif/app` (PWA) dan APK `mobile/kolektif` | Petugas penagihan lapangan | Login Gudang, hanya petugas aktif. Data offline disinkronkan ke `/api/v1/collection/my/offline/*` atau `/kolektif/app/api/*` | `routes/collection.php`, `routes/api.php` — lihat [COLLECTION.md](COLLECTION.md) bagian 10 |
| **Publik** `/bayar/...` dan callback Duitku | Pelanggan tanpa login, server Duitku | Signed URL atau signature HMAC | `routes/web.php`, `routes/api.php` |

Arah proyek adalah **API-first**. Frontend baru akan memakai API, tetapi view Blade tetap dipertahankan dan dipakai. Setiap fitur baru sebaiknya disediakan di **web dan API**, dengan logika bersama di satu *Service*.

### Sistem eksternal

| Sistem | Dipakai untuk | Kode |
|---|---|---|
| **Gudang** (aplikasi master user) | Login, validasi token, ganti password, foto profil | `app/Services/Auth/ApiAuthService.php`, env `APP_URL_API` |
| **Duitku** | Pembayaran online (tagihan dan isi saldo) | `app/Services/PaymentGateway/*` |
| **MikroTik RouterOS** | Isolir dan restore PPPoE, sinkronisasi secret | `app/Services/Network/*`, `app/Services/Network/RouterOs/*` |
| **Fonnte / Telegram** | Notifikasi WhatsApp ke pelanggan dan Telegram ke admin | `app/Services/Notification/Channels/*` |

---

## 2. Lapisan kode

```
Request
  │
  ├─ Middleware        auth, perm:..., throttle:..., billing.access
  ├─ Form Request      validasi input (app/Http/Requests)
  ├─ Controller        tipis: panggil service, pilih respons
  │     ├─ Web  → view Blade / redirect + flash 'success' / 'error'
  │     └─ API  → JsonResource / JSON {message}
  ├─ Service           semua aturan bisnis + DB::transaction  (app/Services)
  ├─ Model (Eloquent)  relasi, scope, konstanta status, trait Auditable
  └─ Database
```

Aturan yang dipegang di seluruh kode:

1. **Controller tidak berisi aturan bisnis.** Controller web dan controller API untuk fitur yang sama memanggil **service yang sama**. Kalau perilaku web dan API berbeda, kemungkinan besar ada logika yang tertinggal di controller.
2. **Aturan bisnis yang gagal melempar `DomainException`** dengan pesan berbahasa Indonesia yang siap ditampilkan:
   - Web menangkapnya lalu menjalankan `back()->with('error', $e->getMessage())`.
   - API menangkapnya lalu mengembalikan `response()->json(['message' => ...], 422)`. Untuk konflik status, kodenya `409`.
3. **Perubahan yang menyentuh lebih dari satu tabel dibungkus `DB::transaction()`** di dalam service.
4. **Uang** disimpan di kolom `decimal`, tidak pernah `float`. Di API, nominal dikirim sebagai string (`"150000.00"`).
5. **Audit.** Model dengan trait `Auditable` (lihat `app/Models/Concerns/Auditable.php`) otomatis tercatat saat dibuat, diubah, atau dihapus. Kejadian khusus dicatat lewat `AuditLogger::record('event', 'module', ...)`. Label event untuk tampilan ada di `AuditLog::EVENTS`.
6. **Nilai hitungan bukan kolom.** Kalau service menempelkan atribut sementara ke model untuk tampilan (misalnya `restore_outstanding`), tandai dengan `syncOriginalAttributes([...])`. Dengan begitu nilainya tidak ikut tersimpan saat model di-`update()`. Contohnya ada di `BillingStatsService::restoreCandidates`.

---

## 3. Peta folder

```
app/
├─ Console/Commands/      perintah artisan terjadwal (billing, notifikasi, pembayaran, jaringan)
├─ Helpers/CodeGenerator  pembuat kode CUS000001 dan SVC000001
├─ Http/
│  ├─ Controllers/        controller WEB admin
│  │  ├─ Auth/            login/logout admin (Breeze yang diubah ke Gudang)
│  │  ├─ Portal/          controller WEB portal pelanggan
│  │  └─ Api/
│  │     ├─ DuitkuCallbackController   callback publik Duitku
│  │     └─ V1/           controller API v1 (admin + portal)
│  ├─ Middleware/         lihat bagian 4
│  ├─ Requests/           Form Request (dipakai web & API)
│  └─ Resources/          JsonResource: bentuk JSON API
├─ Jobs/ExecuteNetworkAction   job antrian "network" (eksekusi ke router)
├─ Models/                Eloquent; Concerns/Auditable, HasAuditUsers
├─ Providers/AppServiceProvider   binding, rate limiter, Gate::before superadmin
├─ Rules/                 rule validasi khusus (UniqueCustomerContact)
├─ Services/              aturan bisnis per domain (lihat bagian 6)
├─ Support/Permissions    daftar permission & role bawaan
└─ View/Components/       komponen layout Blade berbasis kelas

resources/views/
├─ layouts/               app (admin), portal, public (halaman bayar), guest/auth
│  └─ partials/           sidebar, navbar, head, scripts, footer
├─ components/            komponen Blade: x-table, x-filter, x-page-header, x-form.*, x-button.*, x-status-badge ...
└─ <modul>/               satu folder per modul (customers, billings, network, portal, ...)

routes/  web.php · collection.php (web kolektif, di-require dari web.php) · api.php · auth.php · console.php (jadwal scheduler)
landing/                  modul landing page (routes, src, views, config, migrations sendiri) — LANDING.md
mobile/kolektif/          sumber PWA/APK petugas (Capacitor); tidak dipakai server, di-export-ignore
config/services.php       konfigurasi Gudang, Duitku, RouterOS, notifikasi, billing_api
database/migrations · seeders (ConfigurationSeeder, RolePermissionSeeder)
tests/Feature/            test per modul (lihat DEVELOPMENT.md)
docs/                     dokumentasi ini (README.md = indeks; tools/ = generator ROUTES, SCHEMA, PERMISSIONS)
```

---

## 4. Middleware dan alurnya

Alias middleware didaftarkan di `bootstrap/app.php`.

| Middleware | Alias / grup | Fungsi |
|---|---|---|
| `LogoutIdleSession` | grup `web` (selalu, sebelum cek Gudang) | Logout otomatis bila user web tidak aktif selama `SESSION_IDLE_TIMEOUT` menit (+60 detik kelonggaran). Waktu aktivitas terakhir disimpan di session `last_activity_at`. Request pasif (header `X-Live-Refresh`, `live/summary`) tidak memperbaruinya. Browser (`assets/js/idle.js`) memberi peringatan 1 menit sebelumnya, mengirim `POST session/ping` saat mouse/keyboard bergerak, dan logout dengan `reason=idle`. Event audit: `auth.idle_logout`. |
| `EnsureGudangSessionValid` | grup `web` (selalu) | Setiap beberapa menit, token Gudang di session diperiksa ulang. Kalau akun dinonaktifkan di Gudang, user di-logout. Kalau Gudang tidak bisa dihubungi, session tetap dibiarkan jalan. |
| `ForceJsonResponse` | grup `api` (selalu) | Semua respons `/api` berupa JSON, termasuk 404 dan 422. |
| `EnsureHasBillingAccess` | `billing.access` | User Gudang yang belum punya role Billing melihat halaman "Belum ada akses". |
| `RequirePermission` | `perm:a.b` atau `perm:a,b` | Cek permission (cukup salah satu). Superadmin selalu lolos. API key hanya mendapat izin dari `BILLING_API_PERMISSIONS` (default: semua `.view` kecuali audit). |
| `AuthenticateApi` | `api.auth` | API admin: cek `X-API-Key` dulu, lalu Bearer token Gudang. Untuk API key, `$request->user()` bernilai **null**. |
| `EnsurePortalCustomer` | `portal.auth` | Session portal web. Akun harus aktif, customer tidak diarsipkan, dan password belum diganti. |
| `AuthenticatePortalApi` | `portal.api` | Bearer token portal (disimpan sebagai hash). Token ini tidak berlaku untuk API admin, begitu juga sebaliknya. |

### Rate limiter (`throttle:<nama>`)

Rate limiter didefinisikan di `AppServiceProvider::boot`. Jangan memakai `throttle:N,1`, karena kuncinya dipakai bersama oleh semua route.

| Nama | Batas | Kunci |
|---|---|---|
| `login` | 10/menit | route + IP |
| `api` | 60/menit | user (atau IP) |
| `sensitive` / `notify` / `action` | 10 / 20 / 30 per menit | route + user |
| `public-pay` | 30/menit | IP |
| `gateway-callback` | 120/menit | IP |
| `portal` / `portal-sensitive` / `portal-status` | 120 / 10 / 30 per menit | akun portal |
| `portal-auth` / `portal-request` | 10/menit, 5 per 10 menit | IP |
| `collection-sync` | 180/menit | route + user (sinkron aplikasi kolektif) |
| `public-api` / `landing-site` / `landing-register` | 60 / 120 per menit, form daftar dibatasi khusus | IP (lihat LANDING.md) |

### Alur login admin

```
Form login / POST /api/v1/auth/login
  → ApiAuthService::attempt()  ── HTTP ──> Gudang /api/auth/login
  → user lokal disinkronkan (tabel users, kolom uid)
  → web: Auth::login + token Gudang di session
    API: token Gudang dikembalikan ke frontend (Bearer)
Request berikutnya (API): AuthenticateApi → ApiAuthService::userFromToken() (di-cache)
```

Role dan permission disimpan **di Billing** (spatie/laravel-permission), bukan di Gudang. Role sistem: `superadmin`, `admin`, `operator`, `kolektif`. Akun dengan role Gudang `mitra` bukan staf: tidak diberi role Billing, ditautkan ke mitra reseller (`customers.mitra_user_id`), dan hanya membuka Halaman Mitra (`/akun-mitra`, API `GET /api/v1/mitra/me`). Akun mitra yang belum pernah login disalin dari Gudang `GET /api/get-user-mitra` saat admin membuka form Mitra Reseller / Akses User (`ApiAuthService::syncMitraAccounts`, lihat DECISIONS). Daftar lengkap permission ada di `app/Support/Permissions.php`. Matriksnya ada di [permissions/PERMISSIONS.md](permissions/PERMISSIONS.md).

---

## 5. Hubungan data utama

```
Customer (CUS000001)  ── 1 customer = 1 layanan aktif
  └─ CustomerService (SVC000001)  → ServicePackage → ServiceCatalog
        ├─ ServiceConnection       → NetworkRouter (pemetaan PPPoE)
        ├─ Billing (invoice)       → BillingPeriod
        │     ├─ Payment           (manual / online / deposit)
        │     ├─ OnlinePayment     (transaksi Duitku)
        │     ├─ DepositAllocation (saldo dipakai bayar)
        │     └─ CompensationApplication
        ├─ ServicePackageChange    (upgrade / downgrade)
        ├─ ServiceRefund           (layanan diputus, bayar di awal)
        └─ NetworkAction           (suspend / restore ke router) → NetworkActionLog
  ├─ CustomerDeposit / DepositRefund (saldo)
  ├─ CustomerCompensation
  └─ CustomerAccount (portal) → CustomerAccountToken, CustomerChangeRequest
```

Status customer ada di `Customer::STATUSES`: `prospect`, `active`, `inactive`. Status layanan ada di `CustomerService::STATUSES`: `pending`, `active`, `suspended`, `terminated`. Tipe tagihan: `regular`, `prorate`, `restore`, `final`. Status overdue pada tagihan **dihitung**, tidak disimpan (lihat DECISIONS.md). Customer yang diarsipkan memakai *soft delete*, dan riwayat tagihannya tetap ada.

---

## 6. Modul: dari URL ke kode

Tabel ini dipakai untuk melacak satu fitur dari layar atau endpoint sampai ke service dan test-nya.

| Modul | Controller web | Controller API v1 | Service utama | View | Test |
|---|---|---|---|---|---|
| Login & profil | `Auth/AuthenticatedSessionController`, `Auth/PasswordController`, `ProfileController` | `AuthController` | `Auth/ApiAuthService`, `Auth/LoginRateLimiter` | `auth/`, `profile/` | `Auth/*`, `Api/AuthApiTest` |
| Customer | `CustomerController` | `CustomerController` | `Customer/CustomerService` | `customers/` | `WebFormsTest`, `CustomerArchiveTest`, `Api/CustomerApiTest` |
| Import customer | `CustomerImportController` | `CustomerImportController` | `Customer/CustomerImportService` | `customers/import` | `CustomerImportTest` |
| Layanan pelanggan | `CustomerServiceController` | (lewat `CustomerController` + `PackageChangeController`) | `CustomerService/CustomerServiceService`, `FirstBillingService`, `PackageChangeService` | `customer-services/` | `CustomerServiceFlowTest`, `CustomerServiceScopeTest`, `Finance/PackageChangeTest` |
| Paket & katalog | `ServicePackageController`, `ServiceCatalogController` | – | `ServicePackage/*`, `ServiceCatalog/*` | `service-packages/`, `service-catalogs/` | `PageSmokeTest` |
| Periode & generate tagihan | `BillingPeriodController` | `BillingPeriodController` | `BillingPeriod/BillingPeriodService`, `Billing/BillingService`, `Billing/BillingCycleService` | `billing-periods/` | `BillingAutomationTest`, `Api/BillingApiTest` |
| Tagihan, dashboard, laporan | `BillingController` | `BillingController` | `Billing/BillingQueryService`, `Billing/BillingStatsService` | `billings/` | `BillingStatsTest`, `ReportTest` |
| Suspend / toleransi | `BillingController@suspensionReview` | – | `Billing/BillingStatsService`, `Network/NetworkActionService` | `billings/suspension-review` | `Network/NetworkActionTest` |
| Pembayaran manual, verifikasi & rekonsiliasi | `PaymentController`, `PaymentAdminController` | `PaymentController` | `Payment/PaymentService`, `PaymentQueryService` | `payments/` | `PaymentTest`, `PaymentAuthorizationTest` — lihat [PAYMENTS.md](PAYMENTS.md) |
| Pembayaran online | `OnlinePaymentController`, `PayController` (publik) | `OnlinePaymentController`, `Api/DuitkuCallbackController` | `PaymentGateway/OnlinePaymentService`, `DuitkuClient` | `online-payments/`, `pay/` | `OnlinePaymentTest` |
| Deposit / saldo | `DepositController` | `FinanceController` | `Deposit/DepositService` | `deposits/` | `Finance/DepositTest`, `Finance/FinanceApiTest` |
| Kompensasi | `CompensationController` | `FinanceController` | `Compensation/CompensationService` | `compensations/` | `Finance/CompensationTest` |
| Target penagihan | `CollectionTargetController` | `FinanceController` | `Billing/CollectionTargetService` | `collection-targets/` | `Finance/CollectionTargetTest` |
| Refund layanan diputus | `ServiceRefundController` | `FinanceController` | `Refund/ServiceRefundService`, `Billing/ServiceBillingLifecycle` | `refunds/` | `Finance/BillingTermRefundTest` |
| Notifikasi | `NotificationController` | `NotificationController` | `Notification/NotificationService`, `BillingNotifier`, `NotificationSettings` | `notifications/` | `NotificationTest` |
| Jaringan MikroTik | `NetworkRouterController`, `PppoeMappingController`, `NetworkActionController` | `NetworkRouterController`, `NetworkActionController` | `Network/*` (lihat bagian 7) | `network/` | `Network/*` |
| Portal pelanggan | `Portal/AuthController`, `Portal/PortalController` | `PortalController` | `Portal/*` | `portal/`, `layouts/portal` | `Portal/*` |
| Admin portal | `CustomerPortalController` | `PortalAdminController` | `Portal/CustomerAccountService`, `ChangeRequestService` | `portal-admin/` | `Portal/CustomerPortalTest` |
| Konfigurasi | `ConfigurationController` | – | `Configuration/ConfigurationService` | `configurations/` | `WebFormsTest` |
| Hak akses | `RoleController`, `UserAccessController` | `AccessController` | `Access/AccessControlService` | `roles/`, `users/` | `AccessControlTest` |
| Penagihan kolektif | `Collection/*Controller` | `CollectionController`, `CollectionSyncController` | `Collection/*` (Assignment, Field, Performance, Collector, OfflineSync) | `collection/` | `Collection/*` — lihat [COLLECTION.md](COLLECTION.md) |
| Landing page (modul `landing/`) | `Landing\Http\Controllers\Admin\*`, `Site\SiteController` | `Landing\...\Api\*`, `Api/V1/PublicCatalogController` | `landing/src/Services/*`, `PublicCatalog/PublicCatalogService` | `landing/resources/views/*` | `Landing/*` |
| Notification Center (in-app) | `NotificationCenterController` | – | `NotificationCenter/NotificationCenter`, `InboxService`, `ApprovalSources` + `Sources/*`; event `Events/NotificationCenter/*`, listener `Listeners/NotificationCenter/*` | `notifications/center`, `_item`, `_dropdown` | `NotificationCenterTest` — lihat [NOTIFICATION_CENTER.md](NOTIFICATION_CENTER.md) |
| Diskusi & Pesan | `CommentController`, `ChatController` | – | `Discussion/CommentSubjects`, `Discussion/CommentService`, `Chat/ChatService`, `Chat/ChatImageCompressor`, `Chat/ChatFileCipher`, `Chat/ChatVoiceNote`, `Support/Presence`; middleware `TrackPresence`, `PrivateNoStore` | `comments/show`, `components/comments`, `components/comment-link`, `chat/index` | `DiscussionAndChatTest` — lihat [NOTIFICATION_CENTER.md](NOTIFICATION_CENTER.md) bagian 13–14 |
| Audit | `AuditLogController` | `AuditLogController` | `Audit/AuditLogger`, `AuditLogQueryService` | `audit-logs/` | `AuditTrailTest` |

Nama file controller API dan web sering sama, tetapi berada di namespace berbeda: `App\Http\Controllers\X` untuk web dan `App\Http\Controllers\Api\V1\X` untuk API. Sebelum mengubah file, cek dulu namespace-nya.

---

## 7. Alur proses penting

### Generate tagihan bulanan

```
scheduler 00:30  services:apply-package-changes   (downgrade terjadwal berlaku)
scheduler 01:00  billing:generate-monthly
  → BillingService::generate(period) → billService() per layanan
    idempoten: layanan yang sudah punya tagihan periode itu dilewati
  → BillingNotifier membuat notifikasi tagihan (antrian tabel notification_logs)
manual: Periode Billing → Generate  (BillingPeriodController@generate)
```

### Pembayaran

```
Manual:  PaymentController → PaymentService::record()  → status tagihan dihitung ulang
Online:  PayController / Portal → OnlinePaymentService::checkoutUrl() / depositCheckout() → DuitkuClient
         Duitku → POST /api/payments/duitku/callback → OnlinePaymentService::handleCallback()
         (signature + nominal diverifikasi; lunas lewat settle(); status HANYA berubah dari callback / cek status)
Cadangan: payments:sync-online → syncPending() (30 menit), payments:reconcile-online → reconcile() (03:15)
```

### Suspend dan restore jaringan

```
Review Suspend (billings/suspension-review) atau Review Restore (network/restore-review)
  → layanan sudah dipetakan PPPoE?
       ya   → NetworkActionService::request()  → NetworkAction (pending / approved)
              → Job ExecuteNetworkAction (antrian "network") → RouterOsApiClient
              → verifikasi profil di router → baru status layanan berubah
       tidak → status layanan diubah langsung di Billing (butuh izin approve),
              kecuali services.routeros.require_mapping = true (ditolak)
Retry otomatis: network:process-actions (tiap menit)
```

Dalam test, router dipalsukan lewat `RouterOsClient` (lihat `tests/Feature/Network/NetworkTestCase.php`).

### Notifikasi

Notifikasi tidak dikirim langsung. Pesan dibuat sebagai baris `notification_logs` (status `pending`). Lalu `notifications:dispatch`, yang berjalan tiap menit antara 07:00 dan 21:00, mengirimnya lewat driver (`log`, `fonnte`, atau `telegram`). Pengingat jatuh tempo dibuat oleh `notifications:send-reminders` pukul 08:00.

Notifikasi **in-app** untuk user Billing (lonceng header & Pusat Notifikasi) terpisah dari alur di atas: service modul memicu event `ApprovalRequested` / `ApprovalDecided` / `ActivityOccurred` (`ShouldDispatchAfterCommit`), listener menulis `user_notifications` untuk penerima yang dipilih dari permission. Lihat [NOTIFICATION_CENTER.md](NOTIFICATION_CENTER.md).

---

## 8. Jadwal (scheduler)

Semua jadwal ada di `routes/console.php`. Server wajib menjalankan `php artisan schedule:run` setiap menit (lihat OPERATIONS.md).

| Perintah | Jadwal | File |
|---|---|---|
| `services:apply-package-changes` | 00:30 | `ApplyPackageChanges` |
| `billing:generate-monthly` | 01:00 | `GenerateMonthlyBilling` |
| `notifications:send-reminders` | 08:00 | `SendBillingReminders` |
| `notifications:dispatch` | tiap menit, 07:00–21:00 | `DispatchNotifications` |
| `payments:sync-online` | 30 menit | `SyncOnlinePayments` |
| `payments:reconcile-online` | 03:15 | `ReconcileOnlinePayments` |
| `network:monitor` (koneksi API tetap; health 2 menit + sync 15 menit) | tiap menit, satu proses ±60 menit | `NetworkMonitor` |
| `network:health` / `network:sync` (bila `NETWORK_PERSISTENT_MONITOR=false`, atau manual) | 2 / 15 menit | `NetworkHealth`, `NetworkSync` |
| `network:process-actions` | tiap menit | `ProcessNetworkActions` |
| `queue:work --queue=network` | tiap menit, kalau `services.routeros.scheduler_worker` aktif | – |
| `model:prune` (NetworkSyncLog) | 02:30 | – |

---

## 9. Konfigurasi

- **`.env`** berisi alamat dan kunci layanan luar: `APP_URL_API` (Gudang), `BILLING_API_KEY`, `BILLING_API_PERMISSIONS`, `DUITKU_*`, `WHATSAPP_DRIVER`, `FONNTE_TOKEN`, `TELEGRAM_*`, `GUDANG_*`. File ini dibaca lewat `config/services.php`. **Jangan pernah meng-commit `.env`.**
- **Tabel `configurations`** berisi pengaturan bisnis yang bisa diubah admin dari menu Konfigurasi, misalnya hari suspend, prorata, dan template pesan. Dibaca lewat `ConfigurationService` dan `NotificationSettings`. Nilai awalnya diisi oleh `ConfigurationSeeder`.
- Di production, setelah `.env` diubah, jalankan `php artisan config:cache`.

---

## 10. Tampilan dinamis (live) & panduan pengguna

Sistem ini tidak memakai websocket, sehingga tidak perlu server tambahan di XAMPP/Debian. Pembaruan dilakukan dengan **polling ringan yang me-render ulang bagian halaman dari Blade yang sama**:

```
<x-live-indicator interval="15" />          → penanda ● Live, tombol perbarui / jeda
<div data-live-region="nama"> … </div>      → bagian yang boleh diganti
        │  tiap N detik (hanya saat tab terlihat & online; jeda makin panjang bila gagal)
        ▼
GET URL yang sama + header X-Live-Refresh: 1
        → layouts/app.blade.php hanya merender @yield('content') (tanpa menu/aset)
        → live.js mengganti region yang isinya berubah; angka [data-live-value] disorot
```

| Berkas | Isi |
|---|---|
| `public/assets/js/live.js` | Halaman live, waktu relatif (`<x-time>`), badge menu dan toast (`GET /live/summary` tiap 60 detik), UX form (spinner submit, `data-auto-submit`, alert sukses hilang sendiri), aksi cepat `data-live-action` (POST AJAX) |
| `public/assets/js/live-charts.js` | Grafik ApexCharts (lokal). Data JSON ada di region kecil sendiri, jadi grafik diperbarui halus tanpa berkedip. |
| `public/assets/css/live.css` | Indikator, toast, sorotan perubahan, kartu router |
| `public/assets/css/appearance.css` | Tampilan dasar semua layout (kartu, tabel, tombol, bar atas, menu samping, panel Atur tampilan). Warna lewat variabel `--th-*`. Dimuat `media="screen"`, jadi cetakan tidak berubah |
| `public/assets/css/theme.css` | Tema pilihan pengguna, **dibuat otomatis** oleh `php artisan theme:css`. Hanya dimuat pengguna yang memilih selain bawaan |
| `public/assets/js/theme.js` | Tombol mengambang dan panel Atur tampilan (`PUT /theme`), serta tombol ciutkan menu samping. Event `theme:changed` menggambar ulang grafik |
| `app/Services/Appearance/ThemeService.php` | Pilihan tema per pengguna (tabel `user_themes`), atribut `<html>`, dan warna turunan yang dijamin terbaca |
| `App\Services\Search\GlobalSearchService` + `GlobalSearchController` | Pencarian menyeluruh di bar atas (`GET /cari`, JSON atau halaman). Tiap kelompok dicek permission-nya dan memakai query halaman daftarnya. Menu dicari di browser oleh `public/assets/js/search.js` dari menu samping |
| `App\Services\Live\LiveSummaryService` | Angka "perlu perhatian" per permission: tindakan jaringan, router offline, setoran pending, konflik sinkron, pembayaran online pending, permintaan portal, kompensasi pending. `approvals()` = subset approval yang bisa ditindak (Notification Center) |
| `public/assets/js/notifications.js` | Lonceng Notification Center: dropdown dimuat saat dibuka, badge dari `/live/summary` (`inbox.unread`, event `sky:live-summary`), polling cadangan, toast notifikasi baru; badge ikon Pesan (`chat.unread`) + toast pesan baru |
| `public/assets/js/chat.js`, `comments.js` | Chat privat (polling `pesan/{id}/baru` tiap 4 detik, kirim AJAX, tanda dibaca, kompres gambar, balas, data tertaut, rekam & putar pesan suara) dan autocomplete `@mention` di form komentar |
| `App\Support\UserGuides` + `UserGuideController` | Panduan pengguna `/panduan` dari `docs/user-guide/*.md`, disaring per permission |

Halaman live:

| Halaman | Interval |
|---|---|
| Dashboard | 30 detik |
| Dashboard Jaringan | 15 detik, plus tombol **Cek sekarang** → `POST network/routers/{id}/poll` (hanya membaca router) |
| Tindakan Jaringan | 10 detik |
| Pembayaran Online | 15 detik |
| Pengesahan Setoran | 20 detik |
| Sinkronisasi Offline | 20 detik |
| Notifikasi | 20 detik |

Aturan membuat halaman live ada di [DEVELOPMENT.md](DEVELOPMENT.md) bagian 7.

**Filter otomatis (tanpa tombol Cari).** Semua `<x-filter>` dan form filter GET lain diberi `data-live-filter`.

- Mengganti pilihan, tanggal, atau centang langsung memfilter. Mengetik memfilter setelah berhenti 450 ms.
- `live.js` meminta URL filter dengan header `X-Live-Refresh` + `X-Live-Filter`, lalu mengganti semua isi konten (`[data-live-content]`) di sekitar form. Form itu sendiri tidak diganti, jadi fokus dan ketikan tetap. Bagian `[data-filter-sync]` di dalam form (tombol Reset) ikut diperbarui.
- URL diperbarui (`history.replaceState`) tanpa nilai kosong dan tanpa `page`, jadi hasil filter tetap bisa di-bookmark atau dibagikan.
- Bila gagal atau struktur halaman berbeda, halaman dimuat penuh sebagai cadangan.
- Tombol submit tetap ada tapi tersembunyi (`visually-hidden`), untuk Enter, pembaca layar, dan bila JS mati.
- Setelah konten diganti, event `live:swapped` dikirim. Select2 (`collection/partials/select2`) diinisialisasi ulang lewat event ini.
- `X-Live-Filter` dihitung sebagai aktivitas oleh `LogoutIdleSession` (berbeda dengan polling live).
- `<x-filter :live="false">` (dashboard) memakai `data-auto-submit-form`: tetap tanpa tombol, tetapi memuat ulang penuh supaya grafik dan pemantauan live ikut periode baru.

**Periode bawaan dashboard.** Tanpa `billing_period_id` di URL, dashboard memakai periode bulan berjalan. Kalau belum ada, dipakai periode dengan jarak bulan terdekat (yang lalu didahulukan). Kalau belum ada periode sama sekali, periode bulan ini dibuat sebagai **draft tanpa tagihan** (hanya untuk user dengan `billing-periods.manage`). "Semua periode" tetap bisa dipilih (`billing_period_id` kosong).
