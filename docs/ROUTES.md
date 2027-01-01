# Peta Route Web & API

Ini daftar lengkap URL aplikasi, dikelompokkan per **pintu masuk** dan **modul**. Untuk tiap URL dicantumkan nama route, permission, rate limiter, dan controller yang menanganinya.

- Penjelasan arsitektur dan alur: [ARCHITECTURE.md](ARCHITECTURE.md)
- Format request dan respons API untuk frontend: [API.md](API.md)

> **Tabel ini dibuat otomatis dari `php artisan route:list`.** Setelah menambah atau mengubah route, buat ulang dengan:
>
> ```powershell
> python docs/tools/gen_routes.py --php C:\xampp\php\php.exe
> ```
>
> Kalau `php` sudah ada di PATH, opsi `--php` tidak perlu. Jangan mengedit tabel di bawah secara manual, karena perubahannya akan hilang saat file dibuat ulang. Ubah `docs/tools/routes_head.md` (bagian atas) atau `docs/tools/gen_routes.py` (pengelompokan modul).
>
> Isi file ini juga bisa dicek langsung ke aplikasi, misalnya `php artisan route:list --path=api/v1/network` atau `php artisan route:list --name=customers.`.

## Cara membaca tabel

| Kolom | Arti |
|---|---|
| **Nama route** | Dipakai di Blade dan test: `route('customers.show', $customer)`. Untuk API, nama selalu diawali `api.v1.`. |
| **Permission** | Middleware `perm:...`. Kalau ada `a / b`, cukup salah satu. Kalau ada `a + b`, keduanya wajib. Teks *miring* berarti route itu tidak memakai permission, hanya syarat login atau signature. |
| **Throttle** | Nama rate limiter dari `AppServiceProvider` (lihat ARCHITECTURE.md bagian 4). Semua route API admin juga terkena `api` (60/menit). |
| **Controller@method** | Lokasi berkas mengikuti pintu masuknya. **Web admin:** `app/Http/Controllers/<Nama>Controller.php`. **Web portal:** `app/Http/Controllers/Portal/`. **API:** `app/Http/Controllers/Api/V1/` (callback Duitku ada di `Api/`). |

## Middleware tiap pintu masuk

| Pintu masuk | Middleware yang selalu ada |
|---|---|
| Web admin | `web` (session, CSRF, `LogoutIdleSession`, `EnsureGudangSessionValid`), `auth`, `billing.access` |
| Web portal | `web`. Halaman setelah login juga memakai `portal.auth` dan `throttle:portal`. |
| Web publik `/bayar` | `web`, `throttle:public-pay`. Halaman tagihan dan checkout memakai `signed`. |
| API admin `/api/v1` | `api` (`ForceJsonResponse`), `api.auth`, `throttle:api` |
| API portal `/api/v1/portal` | `api`. Endpoint setelah login juga memakai `portal.api` dan `throttle:portal`. |
| Landing page publik (domain `LANDING_DOMAIN`, dev `/site`) | `web`, `throttle:landing-site`. Form daftar memakai `throttle:landing-register`. Admin landing `/landing-page` memakai middleware web admin. Lihat [LANDING.md](LANDING.md). |

## Urutan route itu penting

Laravel mencocokkan route dari atas ke bawah. Route statis harus ditulis **sebelum** route berparameter dengan awalan yang sama. Contohnya `customers/import`, `customers/archived`, dan `customers/create` harus ada di atas `customers/{customer}`. Kalau urutannya terbalik, `import` akan dianggap sebagai ID customer dan hasilnya 404.

---

## Web — Admin

### Login & profil

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| GET | `/login` | login | _belum login_ |  | AuthenticatedSession@create |
| POST | `/login` |  | _belum login_ | login | AuthenticatedSession@store |
| POST | `/logout` | logout | _login_ |  | AuthenticatedSession@destroy |
| PUT | `/password` | password.update | _login_ | sensitive | Password@update |
| GET | `/profile` | profile.edit | _login_ |  | Profile@edit |
| PUT | `/profile` | profile.update | _login_ | action | Profile@update |
| POST | `/profile/photo` | profile.photo | _login_ | action | Profile@updatePhoto |
| POST | `/session/ping` | session.ping | _login_ | 60,1 | AuthenticatedSession@ping |

### Customer

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| POST | `/customers` | customers.store | customers.create |  | Customer@store |
| GET | `/customers` | customers.index | customers.view |  | Customer@index |
| GET | `/customers/archived` | customers.archived | customers.archive |  | Customer@archived |
| GET | `/customers/create` | customers.create | customers.create |  | Customer@create |
| GET | `/customers/import` | customers.import | customers.create |  | CustomerImport@create |
| POST | `/customers/import` | customers.import.store | customers.create | sensitive | CustomerImport@store |
| POST | `/customers/import/preview` | customers.import.preview | customers.create | action | CustomerImport@preview |
| GET | `/customers/import/template` | customers.import.template | customers.create |  | CustomerImport@template |
| DELETE | `/customers/{customer}` | customers.destroy | customers.archive |  | Customer@destroy |
| PUT/PATCH | `/customers/{customer}` | customers.update | customers.update |  | Customer@update |
| GET | `/customers/{customer}` | customers.show | customers.view |  | Customer@show |
| GET | `/customers/{customer}/edit` | customers.edit | customers.update |  | Customer@edit |
| PATCH | `/customers/{customer}/restore` | customers.restore | customers.archive |  | Customer@restore |

### Layanan pelanggan

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| GET | `/customers/{customer}/services` | customers.services.index | services.view |  | CustomerService@index |
| POST | `/customers/{customer}/services` | customers.services.store | services.create |  | CustomerService@store |
| GET | `/customers/{customer}/services/create` | customers.services.create | services.create |  | CustomerService@create |
| PUT/PATCH | `/customers/{customer}/services/{service}` | customers.services.update | services.update |  | CustomerService@update |
| DELETE | `/customers/{customer}/services/{service}` | customers.services.destroy | services.delete |  | CustomerService@destroy |
| GET | `/customers/{customer}/services/{service}/change-package` | customers.services.change-package | services.change-package |  | CustomerService@changePackage |
| POST | `/customers/{customer}/services/{service}/change-package` | customers.services.change-package.store | services.change-package | action | CustomerService@storePackageChange |
| POST | `/customers/{customer}/services/{service}/change-package/preview` | customers.services.change-package.preview | services.change-package |  | CustomerService@previewPackageChange |
| GET | `/customers/{customer}/services/{service}/edit` | customers.services.edit | services.update |  | CustomerService@edit |
| POST | `/customers/{customer}/services/{service}/package-changes/{change}/cancel` | customers.services.package-changes.cancel | services.change-package |  | CustomerService@cancelPackageChange |
| GET | `/services` | services.index | services.view |  | CustomerService@all |
| POST | `/services` | services.store | services.create |  | CustomerService@storeAny |
| GET | `/services/create` | services.create | services.create |  | CustomerService@createAny |

### Paket & katalog

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| GET | `/service-catalogs` | service-catalogs.index | catalog.view / catalog.manage |  | ServiceCatalog@index |
| POST | `/service-catalogs` | service-catalogs.store | catalog.manage |  | ServiceCatalog@store |
| GET | `/service-catalogs/create` | service-catalogs.create | catalog.manage |  | ServiceCatalog@create |
| PUT/PATCH | `/service-catalogs/{service_catalog}` | service-catalogs.update | catalog.manage |  | ServiceCatalog@update |
| DELETE | `/service-catalogs/{service_catalog}` | service-catalogs.destroy | catalog.manage |  | ServiceCatalog@destroy |
| GET | `/service-catalogs/{service_catalog}/edit` | service-catalogs.edit | catalog.manage |  | ServiceCatalog@edit |
| GET | `/service-packages` | service-packages.index | catalog.view / catalog.manage |  | ServicePackage@index |
| POST | `/service-packages` | service-packages.store | catalog.manage |  | ServicePackage@store |
| GET | `/service-packages/create` | service-packages.create | catalog.manage |  | ServicePackage@create |
| PUT/PATCH | `/service-packages/{service_package}` | service-packages.update | catalog.manage |  | ServicePackage@update |
| DELETE | `/service-packages/{service_package}` | service-packages.destroy | catalog.manage |  | ServicePackage@destroy |
| GET | `/service-packages/{service_package}/edit` | service-packages.edit | catalog.manage |  | ServicePackage@edit |

### Periode billing

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| GET | `/billing-periods` | billing-periods.index | billing-periods.view / billing-periods.manage |  | BillingPeriod@index |
| POST | `/billing-periods` | billing-periods.store | billing-periods.manage |  | BillingPeriod@store |
| GET | `/billing-periods/create` | billing-periods.create | billing-periods.manage |  | BillingPeriod@create |
| POST | `/billing-periods/{billing_period}/generate` | billing-periods.generate | billing-periods.manage |  | BillingPeriod@generate |

### Tagihan, laporan & suspend

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| GET | `/billings` | billings.index | billings.view |  | Billing@index |
| GET | `/billings/dashboard` | billings.dashboard | _login + role Billing_ |  | Billing@dashboard |
| GET | `/billings/receivable-aging` | billings.receivable-aging | reports.view |  | Billing@receivableAging |
| GET | `/billings/receivables` | billings.receivables | reports.view |  | Billing@receivables |
| GET | `/billings/report` | billings.report | reports.view |  | Billing@report |
| GET | `/billings/suspension-review` | billings.suspension-review | billings.suspension |  | Billing@suspensionReview |
| POST | `/billings/suspension-review` | billings.suspension-review.process | billings.suspension |  | Billing@processSuspensionReview |
| GET | `/billings/{billing}` | billings.show | billings.view |  | Billing@show |
| GET | `/billings/{billing}/invoice` | billings.invoice | billings.view |  | Billing@invoice |
| GET | `/customers/{customer}/billing-history` | customers.billing-history | customers.view |  | Billing@customerBillingHistory |
| GET | `/customers/{customer}/outstanding` | customers.outstanding | customers.view |  | Billing@customerOutstanding |
| GET | `/payments/report` | payments.report | payments.view / reports.view |  | Billing@paymentReport |

### Pembayaran

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| POST | `/billings/{billing}/payments` | billings.payments.store | payments.create |  | Payment@store |
| GET | `/billings/{billing}/payments/create` | billings.payments.create | payments.create |  | Payment@create |
| GET | `/kasir` | cashier.index | cashier.operate |  | Cashier@index |
| POST | `/kasir/bayar` | cashier.store | cashier.operate | action | Cashier@store |
| GET | `/kasir/kwitansi/{receipt}` | cashier.receipt | cashier.operate / cashier.report / payments.view / billings.view |  | Cashier@receipt |
| GET | `/kasir/laporan` | cashier.report | cashier.operate / cashier.report |  | Cashier@report |
| GET | `/kasir/pelanggan` | cashier.customers | cashier.operate | 120,1 | Cashier@customers |
| GET | `/online-payments` | online-payments.index | payments.online |  | OnlinePayment@index |
| POST | `/online-payments/{onlinePayment}/check` | online-payments.check | payments.online | sensitive | OnlinePayment@check |
| PUT | `/online-payments/{onlinePayment}/fee` | online-payments.fee | payments.online |  | OnlinePayment@updateFee |
| POST | `/payments/verify-bulk` | payments.verify-bulk | payments.reconcile | action | PaymentAdmin@bulkVerify |
| PUT | `/payments/{payment}` | payments.update | payments.manage | action | PaymentAdmin@update |
| GET | `/payments/{payment}/edit` | payments.edit | payments.manage |  | PaymentAdmin@edit |
| POST | `/payments/{payment}/unverify` | payments.unverify | payments.verify | action | PaymentAdmin@unverify |
| POST | `/payments/{payment}/verify` | payments.verify | payments.verify | action | PaymentAdmin@verify |

### Keuangan

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| POST | `/billings/{billing}/allocate-deposit` | billings.allocate-deposit | deposits.allocate | action | Deposit@allocate |
| GET | `/collection-targets` | collection-targets.index | collection-target.view |  | CollectionTarget@index |
| PUT | `/collection-targets/defaults` | collection-targets.defaults | collection-target.manage |  | CollectionTarget@updateDefaults |
| PUT | `/collection-targets/periods/{billingPeriod}` | collection-targets.period | collection-target.manage |  | CollectionTarget@updatePeriod |
| POST | `/compensations` | compensations.store | compensations.create | action | Compensation@store |
| GET | `/compensations` | compensations.index | compensations.view |  | Compensation@index |
| GET | `/compensations/create` | compensations.create | compensations.create |  | Compensation@create |
| POST | `/compensations/preview` | compensations.preview | compensations.create |  | Compensation@preview |
| GET | `/compensations/{compensation}` | compensations.show | compensations.view |  | Compensation@show |
| POST | `/compensations/{compensation}/approve` | compensations.approve | compensations.approve |  | Compensation@approve |
| POST | `/compensations/{compensation}/cancel` | compensations.cancel | compensations.approve |  | Compensation@cancel |
| POST | `/customers/{customer}/deposit-topup` | customers.deposit-topup | deposits.create + payments.online | sensitive | Deposit@topup |
| GET | `/customers/{customer}/deposits` | customers.deposits | deposits.view |  | Deposit@customer |
| POST | `/deposits` | deposits.store | deposits.create | action | Deposit@store |
| GET | `/deposits` | deposits.index | deposits.view |  | Deposit@index |
| GET | `/deposits/create` | deposits.create | deposits.create |  | Deposit@create |
| GET | `/deposits/{deposit}` | deposits.show | deposits.view |  | Deposit@show |
| POST | `/deposits/{deposit}/refund` | deposits.refund | deposits.refund | action | Deposit@refund |
| GET | `/refunds` | refunds.index | deposits.view |  | ServiceRefund@index |
| POST | `/refunds/{refund}/cancel` | refunds.cancel | deposits.refund |  | ServiceRefund@cancel |
| POST | `/refunds/{refund}/pay` | refunds.pay | deposits.refund | action | ServiceRefund@pay |
| POST | `/services/first-billing-preview` | first-billing.preview | services.create |  | Finance@firstBillingPreview |

### Notifikasi

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| POST | `/billings/{billing}/remind` | billings.remind | notifications.remind | action | Notification@remind |
| GET | `/notifications` | notifications.index | notifications.view |  | Notification@index |
| POST | `/notifications/dispatch` | notifications.dispatch | notifications.manage | sensitive | Notification@dispatch |
| POST | `/notifications/test` | notifications.test | notifications.manage | sensitive | Notification@test |
| POST | `/notifications/{notification}/resend` | notifications.resend | notifications.manage | action | Notification@resend |

### Jaringan MikroTik

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| GET | `/network` | network.dashboard | network.view |  | NetworkRouter@dashboard |
| GET | `/network/actions` | network.actions.index | network.view |  | NetworkAction@index |
| GET | `/network/actions/{action}` | network.actions.show | network.view |  | NetworkAction@show |
| POST | `/network/actions/{action}/approve` | network.actions.approve | network.actions.approve |  | NetworkAction@approve |
| POST | `/network/actions/{action}/cancel` | network.actions.cancel | network.actions.approve |  | NetworkAction@cancel |
| POST | `/network/actions/{action}/retry` | network.actions.retry | network.actions.approve |  | NetworkAction@retry |
| GET | `/network/mappings` | network.mappings.index | network.view |  | PppoeMapping@index |
| PUT | `/network/mappings/{service}` | network.mappings.update | network.mapping | action | PppoeMapping@update |
| DELETE | `/network/mappings/{service}` | network.mappings.destroy | network.mapping |  | PppoeMapping@destroy |
| GET | `/network/mappings/{service}/edit` | network.mappings.edit | network.mapping |  | PppoeMapping@edit |
| GET | `/network/restore-review` | network.restore-review | network.actions.request |  | NetworkAction@restoreReview |
| POST | `/network/restore-review` | network.restore-review.process | network.actions.request |  | NetworkAction@processRestore |
| POST | `/network/routers` | network.routers.store | network.routers.manage |  | NetworkRouter@store |
| GET | `/network/routers` | network.routers.index | network.view |  | NetworkRouter@index |
| GET | `/network/routers/create` | network.routers.create | network.routers.manage |  | NetworkRouter@create |
| PUT/PATCH | `/network/routers/{router}` | network.routers.update | network.routers.manage |  | NetworkRouter@update |
| DELETE | `/network/routers/{router}` | network.routers.destroy | network.routers.manage |  | NetworkRouter@destroy |
| GET | `/network/routers/{router}` | network.routers.show | network.view |  | NetworkRouter@show |
| GET | `/network/routers/{router}/edit` | network.routers.edit | network.routers.manage |  | NetworkRouter@edit |
| POST | `/network/routers/{router}/poll` | network.routers.poll | network.view | sensitive | NetworkRouter@poll |
| POST | `/network/routers/{router}/sync` | network.routers.sync | network.mapping | sensitive | NetworkRouter@sync |
| POST | `/network/routers/{router}/test` | network.routers.test | network.routers.manage | sensitive | NetworkRouter@test |

### Konfigurasi

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| GET | `/configurations` | configurations.index | configurations.manage |  | Configuration@index |
| PUT | `/configurations` | configurations.update | configurations.manage |  | Configuration@update |
| GET | `/configurations/struk` | configurations.receipt | configurations.manage |  | ReceiptDesign@edit |
| PUT | `/configurations/struk` | configurations.receipt.update | configurations.manage | action | ReceiptDesign@update |

### Hak akses & audit

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| GET | `/audit-logs` | audit-logs.index | audit.view |  | AuditLog@index |
| GET | `/audit-logs/logins` | audit-logs.logins | audit.view |  | AuditLog@logins |
| GET | `/audit-logs/{auditLog}` | audit-logs.show | audit.view |  | AuditLog@show |
| GET | `/roles` | roles.index | access.roles |  | Role@index |
| POST | `/roles` | roles.store | access.roles |  | Role@store |
| GET | `/roles/create` | roles.create | access.roles |  | Role@create |
| PUT/PATCH | `/roles/{role}` | roles.update | access.roles |  | Role@update |
| DELETE | `/roles/{role}` | roles.destroy | access.roles |  | Role@destroy |
| GET | `/roles/{role}/edit` | roles.edit | access.roles |  | Role@edit |
| GET | `/users` | users.index | access.users |  | UserAccess@index |
| GET | `/users/{user}/edit` | users.edit | access.users |  | UserAccess@edit |
| PUT | `/users/{user}/roles` | users.roles.update | access.users |  | UserAccess@update |

### Admin portal pelanggan

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| POST | `/customers/{customer}/portal-invite` | portal-admin.invite | portal.manage | action | CustomerPortal@invite |
| GET | `/portal-pelanggan` | portal-admin.index | portal.view |  | CustomerPortal@index |
| POST | `/portal-pelanggan/perubahan/{changeRequest}/approve` | portal-admin.changes.approve | portal.manage | action | CustomerPortal@approveChange |
| POST | `/portal-pelanggan/perubahan/{changeRequest}/reject` | portal-admin.changes.reject | portal.manage | action | CustomerPortal@rejectChange |
| POST | `/portal-pelanggan/{account}/disable` | portal-admin.disable | portal.manage | action | CustomerPortal@disable |
| POST | `/portal-pelanggan/{account}/enable` | portal-admin.enable | portal.manage | action | CustomerPortal@enable |
| POST | `/portal-pelanggan/{account}/reject` | portal-admin.reject | portal.manage | action | CustomerPortal@reject |

### Landing page

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| GET | `/landing-page` | landing.admin.index | landing.view |  | Overview@index |
| GET | `/landing-page/banners` | landing.admin.banners.index | landing.view |  | Banner@index |
| POST | `/landing-page/banners` | landing.admin.banners.store | landing.banners |  | Banner@store |
| GET | `/landing-page/banners/create` | landing.admin.banners.create | landing.banners |  | Banner@create |
| PUT | `/landing-page/banners/{landingBanner}` | landing.admin.banners.update | landing.banners |  | Banner@update |
| DELETE | `/landing-page/banners/{landingBanner}` | landing.admin.banners.destroy | landing.banners |  | Banner@destroy |
| GET | `/landing-page/banners/{landingBanner}/edit` | landing.admin.banners.edit | landing.banners |  | Banner@edit |
| POST | `/landing-page/editor-images` | landing.admin.editor-images.store | landing.posts / landing.services / landing.promos / landing.packages | action | EditorImage@store |
| GET | `/landing-page/gallery` | landing.admin.gallery.index | landing.view |  | Gallery@index |
| POST | `/landing-page/gallery` | landing.admin.gallery.store | landing.gallery |  | Gallery@store |
| PUT | `/landing-page/gallery/{landingGalleryItem}` | landing.admin.gallery.update | landing.gallery |  | Gallery@update |
| DELETE | `/landing-page/gallery/{landingGalleryItem}` | landing.admin.gallery.archive | landing.gallery |  | Gallery@archive |
| GET | `/landing-page/gallery/{landingGalleryItem}/edit` | landing.admin.gallery.edit | landing.gallery |  | Gallery@edit |
| DELETE | `/landing-page/gallery/{landingGalleryItem}/force` | landing.admin.gallery.force-delete | landing.gallery |  | Gallery@forceDelete |
| POST | `/landing-page/gallery/{landingGalleryItem}/restore` | landing.admin.gallery.restore | landing.gallery |  | Gallery@restore |
| GET | `/landing-page/packages` | landing.admin.packages.index | landing.view |  | Package@index |
| PUT | `/landing-page/packages/{servicePackage}` | landing.admin.packages.update | landing.packages |  | Package@update |
| GET | `/landing-page/packages/{servicePackage}/edit` | landing.admin.packages.edit | landing.packages |  | Package@edit |
| POST/PUT | `/landing-page/packages/{servicePackage}/preview` | landing.admin.packages.preview | landing.packages | action | Preview@previewPackage |
| GET | `/landing-page/posts` | landing.admin.posts.index | landing.view |  | Post@index |
| POST | `/landing-page/posts` | landing.admin.posts.store | landing.posts |  | Post@store |
| GET | `/landing-page/posts/create` | landing.admin.posts.create | landing.posts |  | Post@create |
| POST/PUT | `/landing-page/posts/preview` | landing.admin.posts.preview | landing.posts | action | Preview@previewPost |
| PUT | `/landing-page/posts/{landingPost}` | landing.admin.posts.update | landing.posts |  | Post@update |
| DELETE | `/landing-page/posts/{landingPost}` | landing.admin.posts.destroy | landing.posts |  | Post@destroy |
| GET | `/landing-page/posts/{landingPost}/edit` | landing.admin.posts.edit | landing.posts |  | Post@edit |
| POST/PUT | `/landing-page/posts/{landingPost}/preview` | landing.admin.posts.preview.edit | landing.posts | action | Preview@previewPost |
| POST | `/landing-page/posts/{landingPost}/status` | landing.admin.posts.status | landing.posts |  | Post@status |
| GET | `/landing-page/promos` | landing.admin.promos.index | landing.view |  | Promo@index |
| POST | `/landing-page/promos` | landing.admin.promos.store | landing.promos |  | Promo@store |
| GET | `/landing-page/promos/create` | landing.admin.promos.create | landing.promos |  | Promo@create |
| POST/PUT | `/landing-page/promos/preview` | landing.admin.promos.preview | landing.promos | action | Preview@previewPromo |
| PUT | `/landing-page/promos/{landingPromo}` | landing.admin.promos.update | landing.promos |  | Promo@update |
| DELETE | `/landing-page/promos/{landingPromo}` | landing.admin.promos.destroy | landing.promos |  | Promo@destroy |
| GET | `/landing-page/promos/{landingPromo}/edit` | landing.admin.promos.edit | landing.promos |  | Promo@edit |
| POST/PUT | `/landing-page/promos/{landingPromo}/preview` | landing.admin.promos.preview.edit | landing.promos | action | Preview@previewPromo |
| GET | `/landing-page/services` | landing.admin.services.index | landing.view |  | AddonService@index |
| POST | `/landing-page/services` | landing.admin.services.store | landing.services |  | AddonService@store |
| GET | `/landing-page/services/create` | landing.admin.services.create | landing.services |  | AddonService@create |
| POST/PUT | `/landing-page/services/preview` | landing.admin.services.preview | landing.services | action | Preview@previewService |
| PUT | `/landing-page/services/{landingService}` | landing.admin.services.update | landing.services |  | AddonService@update |
| DELETE | `/landing-page/services/{landingService}` | landing.admin.services.destroy | landing.services |  | AddonService@destroy |
| GET | `/landing-page/services/{landingService}/edit` | landing.admin.services.edit | landing.services |  | AddonService@edit |
| POST/PUT | `/landing-page/services/{landingService}/preview` | landing.admin.services.preview.edit | landing.services | action | Preview@previewService |
| PUT | `/landing-page/settings` | landing.admin.settings.update | landing.settings | action | Overview@update |

### Penagihan kolektif

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| GET | `/kolektif/app` | collection.app | collection.tasks |  | OfflineApp@shell |
| POST | `/kolektif/app/api/heartbeat` | collection.app.heartbeat | collection.tasks | collection-sync | CollectionSync@heartbeat |
| POST | `/kolektif/app/api/items` | collection.app.items | collection.tasks | collection-sync | CollectionSync@items |
| GET | `/kolektif/app/api/session` | collection.app.session | collection.tasks |  | OfflineApp@session |
| GET | `/kolektif/app/api/snapshot` | collection.app.snapshot | collection.tasks |  | CollectionSync@snapshot |
| POST | `/kolektif/app/api/sync` | collection.app.sync | collection.tasks + collection.visit / collection.receive-payment | collection-sync | CollectionSync@store |
| GET | `/kolektif/app/manifest.webmanifest` | collection.app.manifest | _publik_ |  | OfflineApp@manifest |
| GET | `/kolektif/app/sw.js` | collection.app.sw | _publik_ |  | OfflineApp@serviceWorker |
| GET | `/kolektif/desa` | collection.villages.index | collection.view |  | Village@index |
| POST | `/kolektif/desa/pic` | collection.villages.store | collection.assign | action | Village@store |
| POST | `/kolektif/desa/pic/{pic}/akhiri` | collection.villages.end | collection.assign | action | Village@end |
| GET | `/kolektif/kwitansi/{visit}` | collection.kwitansi | _login + role Billing_ |  | MyCollection@kwitansi |
| GET | `/kolektif/laporan` | collection.reports.index | collection.report |  | Report@index |
| GET | `/kolektif/penugasan` | collection.assignments.index | collection.view |  | Assignment@index |
| POST | `/kolektif/penugasan` | collection.assignments.assign | collection.assign / collection.reassign | action | Assignment@assign |
| GET | `/kolektif/penugasan/{assignment}` | collection.assignments.show | collection.view |  | Assignment@show |
| POST | `/kolektif/penugasan/{assignment}/keluarkan` | collection.assignments.exclude | collection.assign | action | Assignment@exclude |
| POST | `/kolektif/penugasan/{assignment}/pindah` | collection.assignments.move | collection.reassign | action | Assignment@move |
| POST | `/kolektif/periode/{billingPeriod}/generate` | collection.assignments.generate | collection.assign | action | Assignment@generate |
| GET | `/kolektif/peta` | collection.locations.index | collection.location |  | LocationMap@index |
| GET | `/kolektif/peta/data` | collection.locations.data | collection.location |  | LocationMap@data |
| GET | `/kolektif/petugas` | collection.collectors.index | collection.view / collection.collectors |  | Collector@index |
| POST | `/kolektif/petugas` | collection.collectors.store | collection.collectors |  | Collector@store |
| PUT | `/kolektif/petugas/{collector}` | collection.collectors.update | collection.collectors |  | Collector@update |
| POST | `/kolektif/petugas/{collector}/nonaktifkan` | collection.collectors.deactivate | collection.collectors |  | Collector@deactivate |
| GET | `/kolektif/setoran` | collection.receipts.index | collection.view / collection.approve-payment |  | Receipt@index |
| GET | `/kolektif/setoran/{receipt}/bukti` | collection.receipts.proof | _login + role Billing_ |  | Receipt@proof |
| POST | `/kolektif/setoran/{receipt}/sahkan` | collection.receipts.approve | collection.approve-payment | action | Receipt@approve |
| POST | `/kolektif/setoran/{receipt}/tolak` | collection.receipts.reject | collection.approve-payment | action | Receipt@reject |
| GET | `/kolektif/sinkronisasi` | collection.sync.index | collection.view / collection.approve-payment |  | SyncMonitor@index |
| GET | `/kolektif/sinkronisasi/{item}/bukti` | collection.sync.proof | collection.view / collection.approve-payment |  | SyncMonitor@proof |
| POST | `/kolektif/sinkronisasi/{item}/periksa` | collection.sync.resolve | collection.approve-payment | action | SyncMonitor@resolve |
| PUT | `/kolektif/target/periode/{billingPeriod}` | collection.targets.update | collection.target-manage |  | Report@updateTarget |
| DELETE | `/kolektif/target/{target}` | collection.targets.reset | collection.target-manage |  | Report@resetTarget |
| POST | `/kolektif/tim` | collection.teams.store | collection.collectors |  | Collector@storeTeam |
| PUT | `/kolektif/tim/{team}` | collection.teams.update | collection.collectors |  | Collector@updateTeam |
| GET | `/kolektif/tugas-saya` | collection.my.index | collection.tasks |  | MyCollection@index |
| GET | `/kolektif/tugas-saya/riwayat` | collection.my.history | collection.tasks |  | MyCollection@history |
| GET | `/kolektif/tugas-saya/{assignment}` | collection.my.show | collection.tasks |  | MyCollection@show |
| POST | `/kolektif/tugas-saya/{assignment}/laporan` | collection.my.report | collection.tasks + collection.visit / collection.receive-payment | action | MyCollection@report |

### Lain-lain

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| GET | `/akun-mitra` | mitra-portal.index | _login_ |  | MitraPortal@index |
| GET | `/akun-mitra/cashback` | mitra-portal.shares | _login_ |  | MitraPortal@shares |
| GET | `/akun-mitra/diskusi` | mitra-portal.discussions | _login_ |  | MitraPortal@discussions |
| GET | `/akun-mitra/invoices/{billing}` | mitra-portal.invoice | _login_ |  | MitraPortal@invoice |
| POST | `/akun-mitra/konfirmasi-bayar/{confirmation}/batal` | mitra-portal.confirmations.cancel | _login_ | action | MitraPortal@cancelConfirmation |
| GET | `/akun-mitra/konfirmasi-bayar/{confirmation}/bukti` | mitra-portal.confirmations.proof | _login_ |  | MitraPortal@proof |
| GET | `/akun-mitra/panduan` | mitra-portal.guide | _login_ |  | MitraPortal@guide |
| GET | `/akun-mitra/tagihan` | mitra-portal.billings.index | _login_ |  | MitraPortal@billings |
| GET | `/akun-mitra/tagihan/{billing}` | mitra-portal.billings.show | _login_ |  | MitraPortal@billing |
| POST | `/akun-mitra/tagihan/{billing}/konfirmasi-bayar` | mitra-portal.confirmations.store | _login_ | action | MitraPortal@storeConfirmation |
| GET | `/bank-accounts` | bank-accounts.index | bank-accounts.manage |  | CompanyBankAccount@index |
| POST | `/bank-accounts` | bank-accounts.store | bank-accounts.manage |  | CompanyBankAccount@store |
| GET | `/bank-accounts/create` | bank-accounts.create | bank-accounts.manage |  | CompanyBankAccount@create |
| PUT/PATCH | `/bank-accounts/{bank_account}` | bank-accounts.update | bank-accounts.manage |  | CompanyBankAccount@update |
| DELETE | `/bank-accounts/{bank_account}` | bank-accounts.destroy | bank-accounts.manage |  | CompanyBankAccount@destroy |
| GET | `/bank-accounts/{bank_account}/edit` | bank-accounts.edit | bank-accounts.manage |  | CompanyBankAccount@edit |
| GET | `/billings/payment-matrix` | billings.payment-matrix | reports.view / collection.view / collection.report / collection.tasks |  | PaymentMatrix@index |
| GET | `/billings/payment-matrix/export` | billings.payment-matrix.export | reports.view / collection.view / collection.report / collection.tasks | action | PaymentMatrix@export |
| GET | `/billings/{billing}/koreksi` | billings.correction | billings.takedown / billings.takedown-request |  | BillingCorrection@create |
| POST | `/billings/{billing}/koreksi` | billings.correction.store | billings.takedown / billings.takedown-request | action | BillingCorrection@store |
| POST | `/billings/{billing}/koreksi/pratinjau` | billings.correction.preview | billings.takedown / billings.takedown-request |  | BillingCorrection@preview |
| GET | `/billings/{billing}/kwitansi` | billings.receipt | billings.view / payments.view / cashier.report |  | PaymentReceipt@latest |
| GET | `/cari` | search | _login_ | search | GlobalSearch |
| GET | `/configurations/aplikasi-kolektif` | configurations.kolektif-app | configurations.manage |  | KolektifApp@edit |
| PUT | `/configurations/aplikasi-kolektif` | configurations.kolektif-app.update | configurations.manage | action | KolektifApp@update |
| GET | `/configurations/kantor-kasir` | configurations.cashier-offices | configurations.manage |  | CashierOffice@index |
| POST | `/configurations/kantor-kasir` | configurations.cashier-offices.store | configurations.manage | action | CashierOffice@store |
| PUT | `/configurations/kantor-kasir/{office}` | configurations.cashier-offices.update | configurations.manage | action | CashierOffice@update |
| DELETE | `/configurations/kantor-kasir/{office}` | configurations.cashier-offices.destroy | configurations.manage | action | CashierOffice@destroy |
| GET | `/customers/alias` | customers.alias | customers.update |  | CustomerAlias@create |
| POST | `/customers/alias` | customers.alias.store | customers.update | sensitive | CustomerAlias@store |
| POST | `/customers/alias/preview` | customers.alias.preview | customers.update | action | CustomerAlias@preview |
| GET | `/customers/alias/template` | customers.alias.template | customers.update |  | CustomerAlias@template |
| DELETE | `/komentar/hapus/{comment}` | comments.destroy | _login_ | action | Comment@destroy |
| GET | `/komentar/{type}/{id}` | comments.show | _login_ |  | Comment@show |
| POST | `/komentar/{type}/{id}` | comments.store | _login_ | action | Comment@store |
| GET | `/komentar/{type}/{id}/pengguna` | comments.mentionable | _login_ | 120,1 | Comment@mentionable |
| GET | `/kwitansi/cetak-ulang` | receipts.reprint-requests.index | receipts.reprint |  | ReceiptReprint@index |
| POST | `/kwitansi/cetak-ulang/minta` | receipts.reprint-requests.store | _login + role Billing_ | action | ReceiptReprint@store |
| POST | `/kwitansi/cetak-ulang/{reprintRequest}/setujui` | receipts.reprint-requests.approve | receipts.reprint |  | ReceiptReprint@approve |
| POST | `/kwitansi/cetak-ulang/{reprintRequest}/tolak` | receipts.reprint-requests.reject | receipts.reprint |  | ReceiptReprint@reject |
| GET | `/laporan/pendapatan-bersih` | reports.net-revenue | payments.reconcile |  | NetRevenue |
| GET | `/live/summary` | live.summary | _login_ |  | Live@summary |
| GET | `/mitras` | mitras.index | mitras.view |  | Mitra@index |
| POST | `/mitras` | mitras.store | mitras.manage | action | Mitra@store |
| GET | `/mitras/create` | mitras.create | mitras.manage |  | Mitra@create |
| GET | `/mitras/konfirmasi-bayar/{confirmation}/bukti` | mitras.confirmations.proof | mitras.view |  | MitraPaymentConfirmation@proof |
| POST | `/mitras/konfirmasi-bayar/{confirmation}/terima` | mitras.confirmations.approve | mitras.view + payments.create | action | MitraPaymentConfirmation@approve |
| POST | `/mitras/konfirmasi-bayar/{confirmation}/tolak` | mitras.confirmations.reject | mitras.view + payments.create | action | MitraPaymentConfirmation@reject |
| POST | `/mitras/take-down/{takedown}/setujui` | mitras.takedowns.approve | mitras.invoices.takedown | action | Mitra@approveTakedown |
| POST | `/mitras/take-down/{takedown}/tolak` | mitras.takedowns.reject | mitras.invoices.takedown | action | Mitra@rejectTakedown |
| PUT | `/mitras/{service}` | mitras.update | mitras.manage | action | Mitra@update |
| GET | `/mitras/{service}` | mitras.show | mitras.view |  | Mitra@show |
| POST | `/mitras/{service}/bandwidth` | mitras.bandwidth.store | mitras.manage | action | Mitra@storeBandwidth |
| POST | `/mitras/{service}/bandwidth/lanjutkan` | mitras.bandwidth.carry-over | mitras.manage | action | Mitra@carryOverBandwidth |
| PUT | `/mitras/{service}/bandwidth/{change}` | mitras.bandwidth.update | mitras.manage | action | Mitra@updateBandwidth |
| DELETE | `/mitras/{service}/bandwidth/{change}` | mitras.bandwidth.destroy | mitras.manage | action | Mitra@destroyBandwidth |
| GET | `/mitras/{service}/edit` | mitras.edit | mitras.manage |  | Mitra@edit |
| POST | `/mitras/{service}/invoices` | mitras.invoices.store | mitras.manage | action | Mitra@invoice |
| GET | `/mitras/{service}/invoices/preview` | mitras.invoices.preview | mitras.manage |  | Mitra@preview |
| PUT | `/mitras/{service}/invoices/{billing}` | mitras.invoices.update | mitras.manage | action | Mitra@reviseInvoice |
| POST | `/mitras/{service}/invoices/{billing}/take-down` | mitras.invoices.takedown | mitras.manage | action | Mitra@requestTakedown |
| GET | `/money-proof/{id}` | money-proof | _login + role Billing_ |  | MoneyProof |
| PUT | `/network/dedicated/{service}` | network.dedicated.update | network.mapping | action | DedicatedMonitor@update |
| GET | `/network/dedicated/{service}/edit` | network.dedicated.edit | network.mapping |  | DedicatedMonitor@edit |
| GET | `/network/mapping-suggestions` | network.mappings.suggestions | network.mapping |  | PppoeMatch@index |
| POST | `/network/mapping-suggestions` | network.mappings.suggestions.store | network.mapping | sensitive | PppoeMatch@store |
| GET | `/network/monitoring` | network.monitoring.index | network.view / network.monitoring.view |  | NetworkMonitoring@index |
| GET | `/opening-balances` | opening-balances.index | billing.opening-balance |  | OpeningBalance@index |
| POST | `/opening-balances` | opening-balances.store | billing.opening-balance | sensitive | OpeningBalance@store |
| POST | `/opening-balances/preview` | opening-balances.preview | billing.opening-balance | action | OpeningBalance@preview |
| GET | `/opening-balances/template` | opening-balances.template | billing.opening-balance |  | OpeningBalance@template |
| GET | `/opening-balances/{openingBalance}` | opening-balances.show | billing.opening-balance |  | OpeningBalance@show |
| POST | `/opening-balances/{openingBalance}/revert` | opening-balances.revert | billing.opening-balance | sensitive | OpeningBalance@revert |
| GET | `/panduan` | guide.index | _login + role Billing_ |  | UserGuide@index |
| GET | `/panduan/cari` | guide.search | _login + role Billing_ | guide | UserGuide@search |
| GET | `/panduan/indeks` | guide.search-index | _login + role Billing_ | guide | UserGuide@searchIndex |
| GET | `/panduan/{guide}` | guide.show | _login + role Billing_ |  | UserGuide@show |
| GET | `/payments/{payment}/batalkan` | payments.cancel | payments.manage / payments.cancel-approve |  | PaymentCancellation@create |
| POST | `/payments/{payment}/batalkan` | payments.cancel.store | payments.manage / payments.cancel-approve | action | PaymentCancellation@store |
| GET | `/payments/{payment}/kwitansi` | payments.receipt | billings.view / payments.view / cashier.report |  | PaymentReceipt@show |
| GET | `/pembatalan-pembayaran` | payment-cancellations.index | payments.manage / payments.cancel-approve |  | PaymentCancellation@index |
| POST | `/pembatalan-pembayaran/{cancellation}/setujui` | payment-cancellations.approve | payments.manage / payments.cancel-approve | action | PaymentCancellation@approve |
| POST | `/pembatalan-pembayaran/{cancellation}/tolak` | payment-cancellations.reject | payments.manage / payments.cancel-approve | action | PaymentCancellation@reject |
| GET | `/pembatalan/{jenis}/{id}` | cancellations.create | payments.manage / payments.cancel-approve |  | PaymentCancellation@createFor |
| POST | `/pembatalan/{jenis}/{id}` | cancellations.store | payments.manage / payments.cancel-approve | action | PaymentCancellation@storeFor |
| GET | `/pesan` | chat.index | _login + role Billing_ |  | Chat@index |
| GET | `/pesan/cari-pengguna` | chat.users | _login + role Billing_ | 120,1 | Chat@users |
| POST | `/pesan/mulai/{user}` | chat.start | _login + role Billing_ | action | Chat@start |
| GET | `/pesan/{conversation}` | chat.show | _login + role Billing_ |  | Chat@show |
| POST | `/pesan/{conversation}` | chat.send | _login + role Billing_ | 60,1 | Chat@send |
| GET | `/pesan/{conversation}/baru` | chat.poll | _login + role Billing_ | 240,1 | Chat@poll |
| GET | `/pesan/{conversation}/gambar/{message}` | chat.image | _login + role Billing_ |  | Chat@image |
| GET | `/pesan/{conversation}/suara/{message}` | chat.voice | _login + role Billing_ |  | Chat@voice |
| GET | `/pusat-notifikasi` | inbox.index | _login_ |  | NotificationCenter@index |
| POST | `/pusat-notifikasi/baca-semua` | inbox.read-all | _login_ | action | NotificationCenter@readAll |
| GET | `/pusat-notifikasi/lonceng` | inbox.dropdown | _login_ | 120,1 | NotificationCenter@dropdown |
| POST | `/pusat-notifikasi/{notification}/arsip` | inbox.archive | _login_ | action | NotificationCenter@archive |
| POST | `/pusat-notifikasi/{notification}/baca` | inbox.read | _login_ | action | NotificationCenter@read |
| POST | `/pusat-notifikasi/{notification}/belum-dibaca` | inbox.unread | _login_ | action | NotificationCenter@unread |
| GET | `/pusat-notifikasi/{notification}/buka` | inbox.open | _login_ |  | NotificationCenter@open |
| POST | `/pusat-notifikasi/{notification}/pulihkan` | inbox.restore | _login_ | action | NotificationCenter@restore |
| GET | `/revenue-shares` | revenue-shares.index | revenue-shares.view |  | RevenueShare@index |
| GET | `/revenue-shares/{revenueShare}` | revenue-shares.show | revenue-shares.view |  | RevenueShare@show |
| PUT | `/revenue-shares/{revenueShare}` | revenue-shares.update | revenue-shares.manage | action | RevenueShare@update |
| POST | `/revenue-shares/{revenueShare}/cancel` | revenue-shares.cancel | revenue-shares.manage | action | RevenueShare@cancel |
| GET | `/revenue-shares/{revenueShare}/document` | revenue-shares.document | revenue-shares.view |  | RevenueShare@document |
| POST | `/revenue-shares/{revenueShare}/pay` | revenue-shares.pay | revenue-shares.manage | action | RevenueShare@pay |
| GET | `/sistem/kesehatan-server` | system.server-health | _login + role Billing_ |  | ServerHealth |
| GET | `/sistem/kesehatan-server/pasang-scheduler.sh` | system.server-health.skrip-scheduler | _login + role Billing_ |  | ServerHealth@skripScheduler |
| GET | `/sistem/klien-api` | system.api-clients.index | _login + role Billing_ |  | ApiClient@index |
| POST | `/sistem/klien-api` | system.api-clients.store | _login + role Billing_ |  | ApiClient@store |
| GET | `/sistem/klien-api/create` | system.api-clients.create | _login + role Billing_ |  | ApiClient@create |
| PUT/PATCH | `/sistem/klien-api/{apiClient}` | system.api-clients.update | _login + role Billing_ |  | ApiClient@update |
| DELETE | `/sistem/klien-api/{apiClient}` | system.api-clients.destroy | _login + role Billing_ |  | ApiClient@destroy |
| GET | `/sistem/klien-api/{apiClient}/edit` | system.api-clients.edit | _login + role Billing_ |  | ApiClient@edit |
| POST | `/sistem/klien-api/{apiClient}/ganti-key` | system.api-clients.regenerate | _login + role Billing_ | sensitive | ApiClient@regenerate |
| POST | `/sistem/klien-api/{apiClient}/status` | system.api-clients.toggle | _login + role Billing_ |  | ApiClient@toggle |
| GET | `/sistem/koneksi-api` | system.integrations.index | _login + role Billing_ |  | Integration@index |
| PUT | `/sistem/koneksi-api/{service}` | system.integrations.update | _login + role Billing_ | sensitive | Integration@update |
| DELETE | `/sistem/koneksi-api/{service}` | system.integrations.reset | _login + role Billing_ | sensitive | Integration@reset |
| POST/PUT | `/sistem/koneksi-api/{service}/tes` | system.integrations.test | _login + role Billing_ | sensitive | Integration@test |
| GET | `/tagihan-manual` | manual-billings.index | billings.manual-request / billings.manual-approve |  | ManualBilling@index |
| PUT | `/tagihan-manual/batas-waktu` | manual-billings.settings | billings.manual-approve | action | ManualBilling@settings |
| GET | `/tagihan-manual/pelanggan/{customer}` | manual-billings.customer | billings.manual-request / billings.manual-approve |  | ManualBilling@customer |
| POST | `/tagihan-manual/pelanggan/{customer}` | manual-billings.store | billings.manual-request / billings.manual-approve | action | ManualBilling@store |
| POST | `/tagihan-manual/{manualBilling}/setujui` | manual-billings.approve | billings.manual-approve | action | ManualBilling@approve |
| POST | `/tagihan-manual/{manualBilling}/tolak` | manual-billings.reject | billings.manual-approve | action | ManualBilling@reject |
| GET | `/take-down-tagihan` | billing-takedowns.index | billings.takedown / billings.takedown-request |  | BillingTakedownRequest@index |
| POST | `/take-down-tagihan/{takedown}/setujui` | billing-takedowns.approve | billings.takedown | action | BillingTakedownRequest@approve |
| POST | `/take-down-tagihan/{takedown}/tolak` | billing-takedowns.reject | billings.takedown | action | BillingTakedownRequest@reject |
| GET | `/terima-tunai` | cash-handover.index | payments.verify / payments.create / deposits.create / collection.approve-payment / cashier.operate |  | CashHandover@index |
| POST | `/terima-tunai` | cash-handover.receive | payments.verify / payments.create / deposits.create / collection.approve-payment / cashier.operate | action | CashHandover@receive |
| POST | `/terima-tunai/batal` | cash-handover.undo | payments.verify / payments.create / deposits.create / collection.approve-payment / cashier.operate | action | CashHandover@undo |
| PUT | `/theme` | theme.update | _login_ | theme | Theme@update |
| GET | `/unduh/kolektif` | kolektif.download | _publik_ | public-api | KolektifApp@download |

## Web — Portal pelanggan

### Portal pelanggan

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| GET | `/portal` | portal.dashboard | _login portal_ | portal | Portal@dashboard |
| GET | `/portal/aktivasi` | portal.request | _publik_ |  | Auth@showRequest |
| POST | `/portal/aktivasi` | portal.request.store | _publik_ | portal-request | Auth@storeRequest |
| GET | `/portal/aktivasi/{token}` | portal.activate | _publik_ | portal-auth | Auth@showActivate |
| POST | `/portal/aktivasi/{token}` | portal.activate.store | _publik_ | portal-auth | Auth@activate |
| GET | `/portal/layanan` | portal.service | _login portal_ | portal | Portal@service |
| GET | `/portal/login` | portal.login | _publik_ |  | Auth@showLogin |
| POST | `/portal/login` | portal.login.store | _publik_ | portal-auth | Auth@login |
| POST | `/portal/logout` | portal.logout | _publik_ |  | Auth@logout |
| GET | `/portal/lupa-password` | portal.password.request | _publik_ |  | Auth@showForgot |
| POST | `/portal/lupa-password` | portal.password.email | _publik_ | portal-request | Auth@forgot |
| GET | `/portal/pembayaran` | portal.payments | _login portal_ | portal | Portal@payments |
| GET | `/portal/profil` | portal.profile | _login portal_ | portal | Portal@profile |
| PUT | `/portal/profil/email` | portal.profile.email | _login portal_ | portal | Portal@updateEmail |
| PUT | `/portal/profil/password` | portal.profile.password | _login portal_ | portal, portal-sensitive | Portal@updatePassword |
| POST | `/portal/profil/permintaan` | portal.profile.change | _login portal_ | portal, portal-sensitive | Portal@submitChange |
| POST | `/portal/profil/permintaan/{changeRequest}/batal` | portal.profile.change.cancel | _login portal_ | portal | Portal@cancelChange |
| GET | `/portal/reset-password/{token}` | portal.password.reset | _publik_ | portal-auth | Auth@showReset |
| POST | `/portal/reset-password/{token}` | portal.password.update | _publik_ | portal-auth | Auth@reset |
| POST | `/portal/saldo/isi` | portal.topup | _login portal_ | portal, portal-sensitive | Portal@topup |
| GET | `/portal/tagihan` | portal.billings.index | _login portal_ | portal | Portal@billings |
| GET | `/portal/tagihan/{invoice}` | portal.billings.show | _login portal_ | portal | Portal@billing |
| POST | `/portal/tagihan/{invoice}/bayar` | portal.billings.pay | _login portal_ | portal, portal-sensitive | Portal@pay |
| GET | `/portal/tagihan/{invoice}/invoice` | portal.billings.invoice | _login portal_ | portal | Portal@invoice |
| GET | `/portal/transaksi/kembali` | portal.transactions.return | _login portal_ | portal | Portal@transactionReturn |
| GET | `/portal/transaksi/{order}` | portal.transactions.show | _login portal_ | portal | Portal@transaction |
| GET | `/portal/transaksi/{order}/status` | portal.transactions.status | _login portal_ | portal, portal-status | Portal@transactionStatus |

## Web — Publik

### Pembayaran

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| GET | `/bayar/saldo/{order}/selesai` | pay.topup.return | _publik_ | public-pay | Pay@topupFinish |
| GET | `/bayar/{billing}` | pay.show | _signed URL_ | public-pay | Pay@show |
| POST | `/bayar/{billing}/checkout` | pay.checkout | _signed URL_ | public-pay, sensitive | Pay@checkout |
| GET | `/bayar/{billing}/selesai` | pay.return | _publik_ | public-pay | Pay@finish |

## Landing page — Publik

### Landing page

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| GET | `/api/v1/landing/public/gallery` | api.v1.landing.public.gallery | _publik_ | landing-site | PublicContent@gallery |
| GET | `/api/v1/landing/public/home` | api.v1.landing.public.home | _publik_ | landing-site | PublicContent@home |
| GET | `/api/v1/landing/public/packages` | api.v1.landing.public.packages | _publik_ | landing-site | PublicContent@packages |
| GET | `/api/v1/landing/public/packages/{slug}` | api.v1.landing.public.packages.show | _publik_ | landing-site | PublicContent@package |
| GET | `/api/v1/landing/public/posts` | api.v1.landing.public.posts | _publik_ | landing-site | PublicContent@posts |
| GET | `/api/v1/landing/public/posts/{slug}` | api.v1.landing.public.posts.show | _publik_ | landing-site | PublicContent@post |
| GET | `/api/v1/landing/public/promos` | api.v1.landing.public.promos | _publik_ | landing-site | PublicContent@promos |
| POST | `/api/v1/landing/public/registrations` | api.v1.landing.public.registrations.store | _publik_ | landing-register | PublicContent@register |
| GET | `/api/v1/landing/public/services` | api.v1.landing.public.services | _publik_ | landing-site | PublicContent@services |
| GET | `/api/v1/public/company` | api.v1.public.company | _publik_ | public-api | PublicCatalog@company |
| GET | `/api/v1/public/packages` | api.v1.public.packages | _publik_ | public-api | PublicCatalog@packages |
| GET | `/site` | landing.site.home | _publik_ | landing-site | Site@home |
| GET | `/site/berita` | landing.site.posts | _publik_ | landing-site | Site@posts |
| GET | `/site/berita/{slug}` | landing.site.post | _publik_ | landing-site | Site@post |
| GET | `/site/daftar` | landing.site.register | _publik_ | landing-site | Site@register |
| POST | `/site/daftar` | landing.site.register.submit | _publik_ | landing-register | Site@submit |
| GET | `/site/daftar/terima-kasih` | landing.site.register.thanks | _publik_ | landing-site | Site@thanks |
| GET | `/site/galeri` | landing.site.gallery | _publik_ | landing-site | Site@gallery |
| GET | `/site/layanan` | landing.site.services | _publik_ | landing-site | Site@services |
| GET | `/site/layanan/{slug}` | landing.site.service | _publik_ | landing-site | Site@service |
| GET | `/site/paket` | landing.site.packages | _publik_ | landing-site | Site@packages |
| GET | `/site/paket/{slug}` | landing.site.package | _publik_ | landing-site | Site@package |
| GET | `/site/promo/{slug}` | landing.site.promo | _publik_ | landing-site | Site@promo |
| GET | `/site/robots.txt` | landing.site.robots | _publik_ | landing-site | Site@robots |
| GET | `/site/sitemap.xml` | landing.site.sitemap | _publik_ | landing-site | Site@sitemap |

## API — Admin & integrasi

### Login & profil

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| POST | `/api/v1/auth/login` | api.v1.auth.login | _publik_ | login | Auth@login |
| POST | `/api/v1/auth/logout` | api.v1.auth.logout | _token admin / API key_ | api | Auth@logout |
| GET | `/api/v1/auth/me` | api.v1.auth.me | _token admin / API key_ | api | Auth@me |
| PUT | `/api/v1/auth/password` | api.v1.auth.password | _token admin / API key_ | api | Auth@changePassword |

### Customer

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| GET | `/api/v1/customers` | api.v1.customers.index | customers.view | api | Customer@index |
| POST | `/api/v1/customers` | api.v1.customers.store | customers.create | api | Customer@store |
| POST | `/api/v1/customers/import` | api.v1.customers.import.store | customers.create | api, sensitive | CustomerImport@store |
| GET | `/api/v1/customers/import/columns` | api.v1.customers.import.columns | customers.create | api | CustomerImport@columns |
| POST | `/api/v1/customers/import/preview` | api.v1.customers.import.preview | customers.create | api, action | CustomerImport@preview |
| GET | `/api/v1/customers/import/template` | api.v1.customers.import.template | customers.create | api | CustomerImport@template |
| GET | `/api/v1/customers/stats` | api.v1.customers.stats | customers.view | api | Customer@stats |
| GET | `/api/v1/customers/{customer}` | api.v1.customers.show | customers.view | api | Customer@show |
| PUT/PATCH | `/api/v1/customers/{customer}` | api.v1.customers.update | customers.update | api | Customer@update |

### Layanan pelanggan

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| POST | `/api/v1/package-changes/{change}/cancel` | api.v1.package-changes.cancel | services.change-package | api | PackageChange@cancel |
| GET | `/api/v1/services/{service}/package-changes` | api.v1.services.package-changes.index | services.view | api | PackageChange@index |
| POST | `/api/v1/services/{service}/package-changes` | api.v1.services.package-changes.store | services.change-package | api, action | PackageChange@store |
| POST | `/api/v1/services/{service}/package-changes/preview` | api.v1.services.package-changes.preview | services.change-package | api | PackageChange@preview |

### Periode billing

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| GET | `/api/v1/billing-periods` | api.v1.billing-periods.index | billing-periods.view / billing-periods.manage | api | BillingPeriod@index |
| POST | `/api/v1/billing-periods` | api.v1.billing-periods.store | billing-periods.manage | api | BillingPeriod@store |
| GET | `/api/v1/billing-periods/{billingPeriod}` | api.v1.billing-periods.show | billing-periods.view / billing-periods.manage | api | BillingPeriod@show |
| POST | `/api/v1/billing-periods/{billingPeriod}/generate` | api.v1.billing-periods.generate | billing-periods.manage | api | BillingPeriod@generate |

### Tagihan, laporan & suspend

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| GET | `/api/v1/billings` | api.v1.billings.index | billings.view | api | Billing@index |
| GET | `/api/v1/billings/{billing}` | api.v1.billings.show | billings.view | api | Billing@show |

### Pembayaran

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| POST | `/api/payments/duitku/callback` | payments.duitku.callback | _publik (signature HMAC)_ | gateway-callback | DuitkuCallback |
| GET | `/api/v1/billings/{billing}/payment-link` | api.v1.billings.payment-link | payments.online | api | OnlinePayment@link |
| GET | `/api/v1/billings/{billing}/payments` | api.v1.billings.payments.index | billings.view | api | Payment@index |
| POST | `/api/v1/billings/{billing}/payments` | api.v1.billings.payments.store | payments.create | api | Payment@store |
| GET | `/api/v1/cashier/customers` | api.v1.cashier.customers | cashier.operate | api, 120,1 | Cashier@customers |
| GET | `/api/v1/cashier/customers/{customer}` | api.v1.cashier.customer | cashier.operate | api | Cashier@customer |
| POST | `/api/v1/cashier/location` | api.v1.cashier.location | cashier.operate | api, 120,1 | Cashier@location |
| POST | `/api/v1/cashier/payments` | api.v1.cashier.pay | cashier.operate | api, action | Cashier@pay |
| GET | `/api/v1/cashier/payments/{uuid}` | api.v1.cashier.payments.uuid | cashier.operate | api | Cashier@byUuid |
| GET | `/api/v1/cashier/receipts/{receipt}` | api.v1.cashier.receipt | cashier.operate / cashier.report | api | Cashier@receipt |
| GET | `/api/v1/cashier/report` | api.v1.cashier.report | cashier.operate / cashier.report | api | Cashier@report |
| GET | `/api/v1/online-payments` | api.v1.online-payments.index | payments.online | api | OnlinePayment@index |
| POST | `/api/v1/online-payments/{onlinePayment}/check` | api.v1.online-payments.check | payments.online | api, sensitive | OnlinePayment@check |
| PUT | `/api/v1/online-payments/{onlinePayment}/fee` | api.v1.online-payments.fee | payments.online | api | OnlinePayment@updateFee |
| GET | `/api/v1/payments` | api.v1.payments.all | payments.view / reports.view | api | Payment@all |
| GET | `/api/v1/payments/gateway` | api.v1.payments.gateway | payments.view | api | OnlinePayment@gateway |
| PUT | `/api/v1/payments/{payment}` | api.v1.payments.update | payments.manage | api, action | Payment@update |
| POST | `/api/v1/payments/{payment}/verify` | api.v1.payments.verify | payments.verify | api, action | Payment@verify |

### Keuangan

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| POST | `/api/v1/billings/{billing}/allocate-deposit` | api.v1.billings.allocate-deposit | deposits.allocate | api, action | Finance@allocate |
| GET | `/api/v1/collection-targets` | api.v1.collection-targets.index | collection-target.view | api | Finance@collectionTarget |
| PUT | `/api/v1/collection-targets/defaults` | api.v1.collection-targets.defaults | collection-target.manage | api | Finance@updateTargetDefaults |
| PUT | `/api/v1/collection-targets/periods/{billingPeriod}` | api.v1.collection-targets.period | collection-target.manage | api | Finance@updatePeriodTarget |
| GET | `/api/v1/compensations` | api.v1.compensations.index | compensations.view | api | Finance@compensations |
| POST | `/api/v1/compensations` | api.v1.compensations.store | compensations.create | api, action | Finance@storeCompensation |
| POST | `/api/v1/compensations/preview` | api.v1.compensations.preview | compensations.create | api | Finance@previewCompensation |
| GET | `/api/v1/compensations/{compensation}` | api.v1.compensations.show | compensations.view | api | Finance@compensation |
| POST | `/api/v1/compensations/{compensation}/approve` | api.v1.compensations.approve | compensations.approve | api | Finance@approveCompensation |
| POST | `/api/v1/compensations/{compensation}/cancel` | api.v1.compensations.cancel | compensations.approve | api | Finance@cancelCompensation |
| GET | `/api/v1/customers/{customer}/balance` | api.v1.customers.balance | deposits.view | api | Finance@balance |
| POST | `/api/v1/customers/{customer}/deposit-topup` | api.v1.customers.deposit-topup | deposits.create + payments.online | api, sensitive | Finance@topup |
| GET | `/api/v1/deposits` | api.v1.deposits.index | deposits.view | api | Finance@deposits |
| POST | `/api/v1/deposits` | api.v1.deposits.store | deposits.create | api, action | Finance@storeDeposit |
| GET | `/api/v1/deposits/{deposit}` | api.v1.deposits.show | deposits.view | api | Finance@deposit |
| POST | `/api/v1/deposits/{deposit}/refund` | api.v1.deposits.refund | deposits.refund | api, action | Finance@refund |
| POST | `/api/v1/first-billing/preview` | api.v1.first-billing.preview | services.create | api | Finance@firstBillingPreview |
| GET | `/api/v1/refunds` | api.v1.refunds.index | deposits.view | api | Finance@refunds |
| POST | `/api/v1/refunds/{refund}/cancel` | api.v1.refunds.cancel | deposits.refund | api | Finance@cancelRefund |
| POST | `/api/v1/refunds/{refund}/pay` | api.v1.refunds.pay | deposits.refund | api, action | Finance@payRefund |

### Notifikasi

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| POST | `/api/v1/billings/{billing}/remind` | api.v1.billings.remind | notifications.remind | api, notify | Notification@remind |
| GET | `/api/v1/notifications` | api.v1.notifications.index | notifications.view | api | Notification@index |
| POST | `/api/v1/notifications/{notification}/resend` | api.v1.notifications.resend | notifications.manage | api, notify | Notification@resend |

### Jaringan MikroTik

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| GET | `/api/v1/network/actions` | api.v1.network.actions.index | network.view | api | NetworkAction@index |
| POST | `/api/v1/network/actions` | api.v1.network.actions.store | network.actions.request | api, action | NetworkAction@store |
| GET | `/api/v1/network/actions/{action}` | api.v1.network.actions.show | network.view | api | NetworkAction@show |
| POST | `/api/v1/network/actions/{action}/approve` | api.v1.network.actions.approve | network.actions.approve | api | NetworkAction@approve |
| POST | `/api/v1/network/actions/{action}/cancel` | api.v1.network.actions.cancel | network.actions.approve | api | NetworkAction@cancel |
| POST | `/api/v1/network/actions/{action}/retry` | api.v1.network.actions.retry | network.actions.approve | api | NetworkAction@retry |
| GET | `/api/v1/network/dashboard` | api.v1.network.dashboard | network.view | api | NetworkRouter@dashboard |
| GET | `/api/v1/network/mapping-suggestions` | api.v1.network.mapping-suggestions.index | network.mapping | api | NetworkRouter@mappingSuggestions |
| POST | `/api/v1/network/mapping-suggestions` | api.v1.network.mapping-suggestions.store | network.mapping | api, sensitive | NetworkRouter@applyMappingSuggestions |
| GET | `/api/v1/network/mappings` | api.v1.network.mappings.index | network.view | api | NetworkRouter@mappings |
| GET | `/api/v1/network/restore-candidates` | api.v1.network.restore-candidates | network.actions.request | api | NetworkAction@restoreCandidates |
| POST | `/api/v1/network/restore-review` | api.v1.network.restore-review | network.actions.request | api | NetworkAction@processRestore |
| GET | `/api/v1/network/routers` | api.v1.network.routers.index | network.view | api | NetworkRouter@index |
| POST | `/api/v1/network/routers` | api.v1.network.routers.store | network.routers.manage | api | NetworkRouter@store |
| GET | `/api/v1/network/routers/{router}` | api.v1.network.routers.show | network.view | api | NetworkRouter@show |
| PUT/PATCH | `/api/v1/network/routers/{router}` | api.v1.network.routers.update | network.routers.manage | api | NetworkRouter@update |
| DELETE | `/api/v1/network/routers/{router}` | api.v1.network.routers.destroy | network.routers.manage | api | NetworkRouter@destroy |
| POST | `/api/v1/network/routers/{router}/sync` | api.v1.network.routers.sync | network.mapping | api, sensitive | NetworkRouter@sync |
| POST | `/api/v1/network/routers/{router}/test` | api.v1.network.routers.test | network.routers.manage | api, sensitive | NetworkRouter@test |
| PUT | `/api/v1/services/{service}/network-mapping` | api.v1.services.network-mapping.update | network.mapping | api, action | NetworkRouter@map |
| DELETE | `/api/v1/services/{service}/network-mapping` | api.v1.services.network-mapping.destroy | network.mapping | api | NetworkRouter@unmap |

### Hak akses & audit

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| GET | `/api/v1/audit-logs` | api.v1.audit-logs.index | audit.view | api | AuditLog@index |
| GET | `/api/v1/audit-logs/{auditLog}` | api.v1.audit-logs.show | audit.view | api | AuditLog@show |
| GET | `/api/v1/permissions` | api.v1.permissions.index | access.roles | api | Access@permissions |
| GET | `/api/v1/roles` | api.v1.roles.index | access.roles / access.users | api | Access@roles |
| POST | `/api/v1/roles` | api.v1.roles.store | access.roles | api | Access@storeRole |
| PUT | `/api/v1/roles/{role}` | api.v1.roles.update | access.roles | api | Access@updateRole |
| DELETE | `/api/v1/roles/{role}` | api.v1.roles.destroy | access.roles | api | Access@destroyRole |
| GET | `/api/v1/users` | api.v1.users.index | access.users | api | Access@users |
| PUT | `/api/v1/users/{user}/roles` | api.v1.users.roles.update | access.users | api | Access@updateUserRoles |

### Admin portal pelanggan

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| POST | `/api/v1/customers/{customer}/portal-invite` | api.v1.portal-accounts.invite | portal.manage | api, action | PortalAdmin@invite |
| GET | `/api/v1/portal-accounts` | api.v1.portal-accounts.index | portal.view | api | PortalAdmin@index |
| POST | `/api/v1/portal-accounts/{account}/disable` | api.v1.portal-accounts.disable | portal.manage | api, action | PortalAdmin@disable |
| POST | `/api/v1/portal-accounts/{account}/enable` | api.v1.portal-accounts.enable | portal.manage | api, action | PortalAdmin@enable |
| POST | `/api/v1/portal-accounts/{account}/reject` | api.v1.portal-accounts.reject | portal.manage | api, action | PortalAdmin@reject |
| GET | `/api/v1/portal-change-requests` | api.v1.portal-change-requests.index | portal.view | api | PortalAdmin@changeRequests |
| POST | `/api/v1/portal-change-requests/{changeRequest}/approve` | api.v1.portal-change-requests.approve | portal.manage | api, action | PortalAdmin@approveChange |
| POST | `/api/v1/portal-change-requests/{changeRequest}/reject` | api.v1.portal-change-requests.reject | portal.manage | api, action | PortalAdmin@rejectChange |

### Landing page

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| GET | `/api/v1/landing/banners` | api.v1.landing.banners.index | landing.view | api | AdminContent@banners |
| POST | `/api/v1/landing/banners` | api.v1.landing.banners.store | landing.banners | api | AdminContent@storeBanner |
| PUT/POST | `/api/v1/landing/banners/{landingBanner}` | api.v1.landing.banners.update | landing.banners | api | AdminContent@updateBanner |
| DELETE | `/api/v1/landing/banners/{landingBanner}` | api.v1.landing.banners.destroy | landing.banners | api | AdminContent@destroyBanner |
| POST | `/api/v1/landing/editor-images` | api.v1.landing.editor-images.store | landing.posts / landing.services / landing.promos / landing.packages | api | EditorImage@store |
| GET | `/api/v1/landing/gallery` | api.v1.landing.gallery.index | landing.view | api | AdminContent@gallery |
| POST | `/api/v1/landing/gallery` | api.v1.landing.gallery.store | landing.gallery | api | AdminContent@uploadGallery |
| PUT/POST | `/api/v1/landing/gallery/{landingGalleryItem}` | api.v1.landing.gallery.update | landing.gallery | api | AdminContent@updateGalleryItem |
| DELETE | `/api/v1/landing/gallery/{landingGalleryItem}` | api.v1.landing.gallery.archive | landing.gallery | api | AdminContent@archiveGalleryItem |
| POST | `/api/v1/landing/gallery/{landingGalleryItem}/restore` | api.v1.landing.gallery.restore | landing.gallery | api | AdminContent@restoreGalleryItem |
| GET | `/api/v1/landing/packages` | api.v1.landing.packages.index | landing.view | api | AdminContent@packages |
| PUT | `/api/v1/landing/packages/{servicePackage}` | api.v1.landing.packages.update | landing.packages | api | AdminContent@updatePackage |
| GET | `/api/v1/landing/posts` | api.v1.landing.posts.index | landing.view | api | AdminContent@posts |
| POST | `/api/v1/landing/posts` | api.v1.landing.posts.store | landing.posts | api | AdminContent@storePost |
| PUT/POST | `/api/v1/landing/posts/{landingPost}` | api.v1.landing.posts.update | landing.posts | api | AdminContent@updatePost |
| DELETE | `/api/v1/landing/posts/{landingPost}` | api.v1.landing.posts.destroy | landing.posts | api | AdminContent@destroyPost |
| POST | `/api/v1/landing/posts/{landingPost}/status` | api.v1.landing.posts.status | landing.posts | api | AdminContent@postStatus |
| GET | `/api/v1/landing/promos` | api.v1.landing.promos.index | landing.view | api | AdminContent@promos |
| POST | `/api/v1/landing/promos` | api.v1.landing.promos.store | landing.promos | api | AdminContent@storePromo |
| PUT/POST | `/api/v1/landing/promos/{landingPromo}` | api.v1.landing.promos.update | landing.promos | api | AdminContent@updatePromo |
| DELETE | `/api/v1/landing/promos/{landingPromo}` | api.v1.landing.promos.destroy | landing.promos | api | AdminContent@destroyPromo |
| GET | `/api/v1/landing/services` | api.v1.landing.services.index | landing.view | api | AdminContent@services |
| POST | `/api/v1/landing/services` | api.v1.landing.services.store | landing.services | api | AdminContent@storeService |
| PUT/POST | `/api/v1/landing/services/{landingService}` | api.v1.landing.services.update | landing.services | api | AdminContent@updateService |
| DELETE | `/api/v1/landing/services/{landingService}` | api.v1.landing.services.destroy | landing.services | api | AdminContent@destroyService |
| GET | `/api/v1/landing/settings` | api.v1.landing.settings | landing.view | api | AdminContent@settings |
| PUT | `/api/v1/landing/settings` | api.v1.landing.settings.update | landing.settings | api | AdminContent@updateSettings |

### Penagihan kolektif

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| GET | `/api/v1/collection/assignments` | api.v1.collection.assignments.index | collection.view | api | Collection@assignments |
| POST | `/api/v1/collection/assignments` | api.v1.collection.assignments.assign | collection.assign / collection.reassign | api, action | Collection@assign |
| GET | `/api/v1/collection/locations` | api.v1.collection.locations.map | collection.location | api | CollectionLocation@map |
| POST | `/api/v1/collection/my/duty/end` | api.v1.collection.my.duty.end | collection.tasks | api, collection-sync | CollectionLocation@endDuty |
| POST | `/api/v1/collection/my/duty/start` | api.v1.collection.my.duty.start | collection.tasks | api, collection-sync | CollectionLocation@startDuty |
| POST | `/api/v1/collection/my/locations` | api.v1.collection.my.locations | collection.tasks | api, collection-sync | CollectionLocation@storePoints |
| POST | `/api/v1/collection/my/offline/heartbeat` | api.v1.collection.my.offline.heartbeat | collection.tasks | api, collection-sync | CollectionSync@heartbeat |
| POST | `/api/v1/collection/my/offline/items` | api.v1.collection.my.offline.items | collection.tasks | api, collection-sync | CollectionSync@items |
| GET | `/api/v1/collection/my/offline/snapshot` | api.v1.collection.my.offline.snapshot | collection.tasks | api | CollectionSync@snapshot |
| POST | `/api/v1/collection/my/offline/sync` | api.v1.collection.my.offline.sync | collection.tasks + collection.visit / collection.receive-payment | api, collection-sync | CollectionSync@store |
| GET | `/api/v1/collection/my/summary` | api.v1.collection.my.summary | collection.tasks | api | Collection@mySummary |
| GET | `/api/v1/collection/my/tasks` | api.v1.collection.my.tasks | collection.tasks | api | Collection@myTasks |
| GET | `/api/v1/collection/my/tasks/{assignment}` | api.v1.collection.my.task | collection.tasks | api | Collection@myTask |
| POST | `/api/v1/collection/my/tasks/{assignment}/receipts` | api.v1.collection.my.receipts | collection.tasks + collection.receive-payment | api, action | Collection@storeReceipt |
| POST | `/api/v1/collection/my/tasks/{assignment}/report` | api.v1.collection.my.report | collection.tasks + collection.visit / collection.receive-payment | api, action | Collection@reportTask |
| POST | `/api/v1/collection/my/tasks/{assignment}/visits` | api.v1.collection.my.visits | collection.tasks + collection.visit | api, action | Collection@storeVisit |
| POST | `/api/v1/collection/periods/{billingPeriod}/generate` | api.v1.collection.assignments.generate | collection.assign | api, action | Collection@generate |
| GET | `/api/v1/collection/receipts` | api.v1.collection.receipts.index | collection.view / collection.approve-payment | api | Collection@receipts |
| POST | `/api/v1/collection/receipts/{receipt}/approve` | api.v1.collection.receipts.approve | collection.approve-payment | api, action | Collection@approveReceipt |
| POST | `/api/v1/collection/receipts/{receipt}/reject` | api.v1.collection.receipts.reject | collection.approve-payment | api, action | Collection@rejectReceipt |
| GET | `/api/v1/collection/report` | api.v1.collection.report | collection.report | api | Collection@report |
| GET | `/api/v1/collection/sync/conflicts` | api.v1.collection.sync.conflicts | collection.view / collection.approve-payment | api | CollectionSync@conflicts |
| POST | `/api/v1/collection/sync/conflicts/{item}/resolve` | api.v1.collection.sync.resolve | collection.approve-payment | api, action | CollectionSync@resolve |
| GET | `/api/v1/collection/sync/status` | api.v1.collection.sync.status | collection.view / collection.approve-payment | api | CollectionSync@status |
| GET | `/api/v1/collection/villages` | api.v1.collection.villages.index | collection.view | api | Collection@villages |
| POST | `/api/v1/collection/villages/pic` | api.v1.collection.villages.pic | collection.assign | api, action | Collection@setVillagePic |
| GET | `/api/v1/mobile/notifications` | api.v1.mobile.notifications | _token admin / API key_ | api | Mobile@notifications |
| POST | `/api/v1/mobile/notifications/read` | api.v1.mobile.notifications.read | _token admin / API key_ | api | Mobile@markNotificationsRead |
| GET | `/api/v1/mobile/profile` | api.v1.mobile.profile | _token admin / API key_ | api | Mobile@profile |
| POST | `/api/v1/receipts/print` | api.v1.receipts.print | _token admin / API key_ | api, action | Mobile@printReceipt |
| POST | `/api/v1/receipts/reprint-requests` | api.v1.receipts.reprint-requests.store | _token admin / API key_ | api, action | Mobile@reprintRequest |

### Lain-lain

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| GET | `/api/v1/bank-accounts` | api.v1.bank-accounts.index | payments.view / payments.create / deposits.create / bank-accounts.manage | api | BankAccount@index |
| POST | `/api/v1/bank-accounts` | api.v1.bank-accounts.store | bank-accounts.manage | api, action | BankAccount@store |
| PUT | `/api/v1/bank-accounts/{bankAccount}` | api.v1.bank-accounts.update | bank-accounts.manage | api, action | BankAccount@update |
| DELETE | `/api/v1/bank-accounts/{bankAccount}` | api.v1.bank-accounts.destroy | bank-accounts.manage | api, action | BankAccount@destroy |
| GET | `/api/v1/customer-ratings` | api.v1.customer-ratings.index | customer-ratings.view | api | CustomerRating@index |
| GET | `/api/v1/customer-ratings/raffle-candidates` | api.v1.customer-ratings.raffle-candidates | customer-ratings.view | api | CustomerRating@raffleCandidates |
| GET | `/api/v1/customers/{customer}/rating` | api.v1.customers.rating | customer-ratings.view | api | CustomerRating@show |
| GET | `/api/v1/finance/bukti/{id}` | api.v1.finance.proof | _signed URL_ | public-pay | FinanceFeed@proof |
| GET | `/api/v1/finance/rekening` | api.v1.finance.accounts | finance.read | finance-api | FinanceFeed@accounts |
| GET | `/api/v1/finance/ringkasan` | api.v1.finance.summary | finance.read | finance-api | FinanceFeed@summary |
| GET | `/api/v1/finance/uang-keluar` | api.v1.finance.outgoing.index | finance.read | finance-api | FinanceFeed@outgoing |
| GET | `/api/v1/finance/uang-keluar/{id}` | api.v1.finance.outgoing.show | finance.read | finance-api | FinanceFeed@showOutgoing |
| GET | `/api/v1/finance/uang-masuk` | api.v1.finance.incoming.index | finance.read | finance-api | FinanceFeed@incoming |
| GET | `/api/v1/finance/uang-masuk/{id}` | api.v1.finance.incoming.show | finance.read | finance-api | FinanceFeed@showIncoming |
| GET | `/api/v1/mitra/me` | api.v1.mitra.me | _token admin / API key_ | api | Mitra@me |
| GET | `/api/v1/mitra/me/bank-accounts` | api.v1.mitra.banks | _token admin / API key_ | api | MitraPortal@banks |
| GET | `/api/v1/mitra/me/dashboard` | api.v1.mitra.dashboard | _token admin / API key_ | api | MitraPortal@dashboard |
| GET | `/api/v1/mitra/me/invoices/{billing}` | api.v1.mitra.invoices.show | _token admin / API key_ | api | MitraPortal@invoice |
| POST | `/api/v1/mitra/me/invoices/{billing}/comments` | api.v1.mitra.comments.store | _token admin / API key_ | api, action | MitraPortal@storeMyComment |
| POST | `/api/v1/mitra/me/invoices/{billing}/payment-confirmations` | api.v1.mitra.confirmations.store | _token admin / API key_ | api, action | MitraPortal@storeConfirmation |
| POST | `/api/v1/mitra/me/payment-confirmations/{confirmation}/cancel` | api.v1.mitra.confirmations.cancel | _token admin / API key_ | api, action | MitraPortal@cancelConfirmation |
| GET | `/api/v1/mitra/me/payment-confirmations/{confirmation}/proof` | api.v1.mitra.confirmations.proof | _token admin / API key_ | api | MitraPortal@myProof |
| GET | `/api/v1/mitras` | api.v1.mitras.index | mitras.view | api | Mitra@index |
| POST | `/api/v1/mitras` | api.v1.mitras.store | mitras.manage | api, action | Mitra@store |
| GET | `/api/v1/mitras/payment-confirmations` | api.v1.mitras.confirmations.index | mitras.view | api | MitraPortal@index |
| POST | `/api/v1/mitras/payment-confirmations/{confirmation}/approve` | api.v1.mitras.confirmations.approve | mitras.view + payments.create | api, action | MitraPortal@approve |
| GET | `/api/v1/mitras/payment-confirmations/{confirmation}/proof` | api.v1.mitras.confirmations.proof | mitras.view | api | MitraPortal@proof |
| POST | `/api/v1/mitras/payment-confirmations/{confirmation}/reject` | api.v1.mitras.confirmations.reject | mitras.view + payments.create | api, action | MitraPortal@reject |
| GET | `/api/v1/mitras/take-downs` | api.v1.mitras.takedowns.index | mitras.view | api | Mitra@takedowns |
| POST | `/api/v1/mitras/take-downs/{takedown}/approve` | api.v1.mitras.takedowns.approve | mitras.invoices.takedown | api, action | Mitra@approveTakedown |
| POST | `/api/v1/mitras/take-downs/{takedown}/reject` | api.v1.mitras.takedowns.reject | mitras.invoices.takedown | api, action | Mitra@rejectTakedown |
| GET | `/api/v1/mitras/{service}` | api.v1.mitras.show | mitras.view | api | Mitra@show |
| PUT | `/api/v1/mitras/{service}` | api.v1.mitras.update | mitras.manage | api, action | Mitra@update |
| POST | `/api/v1/mitras/{service}/bandwidth` | api.v1.mitras.bandwidth.store | mitras.manage | api, action | Mitra@storeBandwidth |
| POST | `/api/v1/mitras/{service}/bandwidth/carry-over` | api.v1.mitras.bandwidth.carry-over | mitras.manage | api, action | Mitra@carryOverBandwidth |
| PUT | `/api/v1/mitras/{service}/bandwidth/{change}` | api.v1.mitras.bandwidth.update | mitras.manage | api, action | Mitra@updateBandwidth |
| DELETE | `/api/v1/mitras/{service}/bandwidth/{change}` | api.v1.mitras.bandwidth.destroy | mitras.manage | api, action | Mitra@destroyBandwidth |
| POST | `/api/v1/mitras/{service}/invoices` | api.v1.mitras.invoices.store | mitras.manage | api, action | Mitra@invoice |
| POST | `/api/v1/mitras/{service}/invoices/preview` | api.v1.mitras.invoices.preview | mitras.manage | api, action | Mitra@preview |
| PUT | `/api/v1/mitras/{service}/invoices/{billing}` | api.v1.mitras.invoices.update | mitras.manage | api, action | Mitra@reviseInvoice |
| GET | `/api/v1/mitras/{service}/invoices/{billing}/comments` | api.v1.mitras.comments.index | mitras.view | api | MitraPortal@comments |
| POST | `/api/v1/mitras/{service}/invoices/{billing}/comments` | api.v1.mitras.comments.store | mitras.view | api, action | MitraPortal@storeComment |
| POST | `/api/v1/mitras/{service}/invoices/{billing}/take-down` | api.v1.mitras.invoices.takedown | mitras.manage | api, action | Mitra@requestTakedown |
| GET | `/api/v1/network/monitoring/clients` | api.v1.network.monitoring.clients | network.monitoring.view / network.view | api | NetworkMonitoring@clients |
| GET | `/api/v1/network/monitoring/events` | api.v1.network.monitoring.events | network.monitoring.view / network.view | api | NetworkMonitoring@events |
| GET | `/api/v1/network/monitoring/groups` | api.v1.network.monitoring.groups | network.monitoring.view / network.view | api | NetworkMonitoring@groups |
| GET | `/api/v1/network/monitoring/routers` | api.v1.network.monitoring.routers | network.monitoring.view / network.view | api | NetworkMonitoring@routers |
| GET | `/api/v1/network/monitoring/summary` | api.v1.network.monitoring.summary | network.monitoring.view / network.view | api | NetworkMonitoring@summary |
| GET | `/api/v1/opening-balances` | api.v1.opening-balances.index | billing.opening-balance | api | OpeningBalance@index |
| POST | `/api/v1/opening-balances` | api.v1.opening-balances.store | billing.opening-balance | api, sensitive | OpeningBalance@store |
| POST | `/api/v1/opening-balances/preview` | api.v1.opening-balances.preview | billing.opening-balance | api, action | OpeningBalance@preview |
| GET | `/api/v1/opening-balances/template` | api.v1.opening-balances.template | billing.opening-balance | api | OpeningBalance@template |
| GET | `/api/v1/opening-balances/{openingBalance}` | api.v1.opening-balances.show | billing.opening-balance | api | OpeningBalance@show |
| POST | `/api/v1/opening-balances/{openingBalance}/revert` | api.v1.opening-balances.revert | billing.opening-balance | api, sensitive | OpeningBalance@revert |
| GET | `/api/v1/payments/transfers` | api.v1.payments.transfers | payments.view | api | BankAccount@transfers |
| GET | `/api/v1/revenue-shares` | api.v1.revenue-shares.index | revenue-shares.view | api | RevenueShare@index |
| GET | `/api/v1/revenue-shares/{revenueShare}` | api.v1.revenue-shares.show | revenue-shares.view | api | RevenueShare@show |
| PUT | `/api/v1/revenue-shares/{revenueShare}` | api.v1.revenue-shares.update | revenue-shares.manage | api, action | RevenueShare@update |
| POST | `/api/v1/revenue-shares/{revenueShare}/cancel` | api.v1.revenue-shares.cancel | revenue-shares.manage | api, action | RevenueShare@cancel |
| POST | `/api/v1/revenue-shares/{revenueShare}/pay` | api.v1.revenue-shares.pay | revenue-shares.manage | api, action | RevenueShare@pay |
| PUT | `/api/v1/services/{service}/ip-monitoring` | api.v1.services.ip-monitoring.update | network.mapping | api, action | NetworkMonitoring@configureIp |
| GET | `/api/v1/system/api-clients` | api.v1.system.api-clients.index | _token admin / API key_ | api | SystemIntegration@clients |
| POST | `/api/v1/system/api-clients` | api.v1.system.api-clients.store | _token admin / API key_ | api | SystemIntegration@storeClient |
| GET | `/api/v1/system/api-clients/{apiClient}` | api.v1.system.api-clients.show | _token admin / API key_ | api | SystemIntegration@showClient |
| PUT | `/api/v1/system/api-clients/{apiClient}` | api.v1.system.api-clients.update | _token admin / API key_ | api | SystemIntegration@updateClient |
| DELETE | `/api/v1/system/api-clients/{apiClient}` | api.v1.system.api-clients.destroy | _token admin / API key_ | api | SystemIntegration@destroyClient |
| POST | `/api/v1/system/api-clients/{apiClient}/regenerate` | api.v1.system.api-clients.regenerate | _token admin / API key_ | api, sensitive | SystemIntegration@regenerateClient |
| GET | `/api/v1/system/integrations` | api.v1.system.integrations.index | _token admin / API key_ | api | SystemIntegration@integrations |
| PUT | `/api/v1/system/integrations/{service}` | api.v1.system.integrations.update | _token admin / API key_ | api | SystemIntegration@updateIntegration |
| DELETE | `/api/v1/system/integrations/{service}` | api.v1.system.integrations.reset | _token admin / API key_ | api | SystemIntegration@resetIntegration |
| POST | `/api/v1/system/integrations/{service}/test` | api.v1.system.integrations.test | _token admin / API key_ | api, sensitive | SystemIntegration@testIntegration |

## API — Portal pelanggan

### Portal pelanggan

| Method | URL | Nama route | Permission | Throttle | Controller@method |
|---|---|---|---|---|---|
| POST | `/api/v1/portal/auth/activate` | api.v1.portal.auth.activate | _publik_ | portal-auth | Portal@activate |
| POST | `/api/v1/portal/auth/activation-request` | api.v1.portal.auth.activation-request | _publik_ | portal-request | Portal@requestActivation |
| POST | `/api/v1/portal/auth/forgot-password` | api.v1.portal.auth.forgot | _publik_ | portal-request | Portal@forgotPassword |
| POST | `/api/v1/portal/auth/login` | api.v1.portal.auth.login | _publik_ | portal-auth | Portal@login |
| POST | `/api/v1/portal/auth/logout` | api.v1.portal.auth.logout | _token portal_ | portal | Portal@logout |
| POST | `/api/v1/portal/auth/reset-password` | api.v1.portal.auth.reset | _publik_ | portal-auth | Portal@resetPassword |
| GET | `/api/v1/portal/billings` | api.v1.portal.billings | _token portal_ | portal | Portal@billings |
| GET | `/api/v1/portal/billings/{invoice}` | api.v1.portal.billings.show | _token portal_ | portal | Portal@billing |
| POST | `/api/v1/portal/billings/{invoice}/pay` | api.v1.portal.billings.pay | _token portal_ | portal, portal-sensitive | Portal@pay |
| GET | `/api/v1/portal/dashboard` | api.v1.portal.dashboard | _token portal_ | portal | Portal@dashboard |
| POST | `/api/v1/portal/deposit/topup` | api.v1.portal.topup | _token portal_ | portal, portal-sensitive | Portal@topup |
| GET | `/api/v1/portal/deposits` | api.v1.portal.deposits | _token portal_ | portal | Portal@deposits |
| GET | `/api/v1/portal/payments` | api.v1.portal.payments | _token portal_ | portal | Portal@payments |
| GET | `/api/v1/portal/profile` | api.v1.portal.profile | _token portal_ | portal | Portal@profile |
| POST | `/api/v1/portal/profile/change-requests` | api.v1.portal.profile.change | _token portal_ | portal, portal-sensitive | Portal@submitChange |
| PUT | `/api/v1/portal/profile/email` | api.v1.portal.profile.email | _token portal_ | portal | Portal@updateEmail |
| PUT | `/api/v1/portal/profile/password` | api.v1.portal.profile.password | _token portal_ | portal, portal-sensitive | Portal@changePassword |
| GET | `/api/v1/portal/service` | api.v1.portal.service | _token portal_ | portal | Portal@service |
| GET | `/api/v1/portal/transactions` | api.v1.portal.transactions | _token portal_ | portal | Portal@transactions |
| GET | `/api/v1/portal/transactions/{order}` | api.v1.portal.transactions.show | _token portal_ | portal, portal-status | Portal@transaction |
