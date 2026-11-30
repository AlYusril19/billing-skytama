# Database

Database dev: `by_claude_billing` (MariaDB/MySQL). Test memakai SQLite in-memory. Skema lengkap ada di `database/migrations/`. Untuk melihat struktur tabel secara langsung, jalankan `php artisan db:table <nama_tabel>`.

Rincian lengkap dibuat otomatis dari database (jangan edit manual, jalankan ulang generatornya):

- [database/SCHEMA.md](database/SCHEMA.md): semua tabel dengan kolom, tipe, nullable, default, PK, FK, index, dan soft delete.
- [database/ERD.md](database/ERD.md): diagram relasi (Mermaid) per kelompok modul.
- Generator: `php docs/tools/gen_schema.php` (membaca `information_schema` database di `.env`, jadi jalankan setelah `php artisan migrate`).

Diagram ringkas hubungan antar-model ada di [ARCHITECTURE.md](ARCHITECTURE.md) bagian 5. Alur transaksi uang dijelaskan di bagian [Alur transaksi](#alur-transaksi) di bawah dan di [modules/BUSINESS-LOGIC.md](modules/BUSINESS-LOGIC.md).

## Tabel per modul

| Modul | Tabel | Model | Catatan |
|---|---|---|---|
| User & akses | `users` | `User` | Disinkronkan dari Gudang (`uid`). Password lokal boleh kosong. |
| | `roles`, `permissions`, `model_has_roles`, `role_has_permissions`, `model_has_permissions` | spatie | Daftar permission ada di `app/Support/Permissions.php`. |
| | `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `password_reset_tokens` | – | Tabel bawaan Laravel. Antrian `network` juga memakai `jobs`. |
| Customer | `customers` | `Customer` | Soft delete berarti diarsipkan. `nik`, `phone`, dan `npwp` **unik**, termasuk yang sudah diarsipkan. |
| | `customer_files` | `CustomerFile` | Dokumen customer. |
| Katalog | `service_catalogs`, `service_packages` | `ServiceCatalog`, `ServicePackage` | Soft delete. |
| Layanan | `customer_services` | `CustomerService` | 1 customer = 1 layanan. `billing_term` berisi `prepaid` atau `postpaid`. Ada juga kolom toleransi suspend. |
| | `service_connections` | `ServiceConnection` | Pemetaan ke router dan PPPoE secret. |
| | `service_package_changes` | `ServicePackageChange` | Upgrade langsung, downgrade terjadwal. |
| Tagihan | `billing_periods` | `BillingPeriod` | Satu baris per bulan tagihan. |
| | `billings` | `Billing` | Nomor invoice, tipe (`regular`, `prorate`, `restore`, `final`), status (`unpaid`, `paid`, `cancelled`). Overdue **dihitung**, tidak disimpan. |
| | `payments` | `Payment` | Pembayaran manual, online, atau dari saldo. |
| | `online_payments` | `OnlinePayment` | Transaksi Duitku, untuk tagihan maupun isi saldo. |
| Keuangan | `customer_deposits`, `deposit_allocations`, `deposit_refunds` | `CustomerDeposit`, `DepositAllocation`, `DepositRefund` | Saldo pelanggan dan pemakaiannya. |
| | `customer_compensations`, `compensation_applications` | `CustomerCompensation`, `CompensationApplication` | Potongan karena gangguan layanan. |
| | `collection_targets` | `CollectionTarget` | Target 1 dan Target 2 per periode. |
| | `service_refunds` | `ServiceRefund` | Refund saat layanan bayar-di-awal diputus. |
| Notifikasi | `notification_logs` | `NotificationLog` | Antrian dan riwayat pesan: `pending`, `sending`, `sent`, `failed`. |
| Jaringan | `network_routers` | `NetworkRouter` | Password router disimpan terenkripsi (cast `encrypted`). |
| | `network_actions`, `network_action_logs` | `NetworkAction`, `NetworkActionLog` | Suspend/restore beserta log per langkah. |
| | `network_sync_logs` | `NetworkSyncLog` | Dihapus otomatis oleh `model:prune`. |
| Portal | `customer_accounts`, `customer_account_tokens`, `customer_change_requests` | `CustomerAccount`, `CustomerAccountToken`, `CustomerChangeRequest` | Login pelanggan (guard `customer`). |
| Penagihan kolektif | `collection_collectors`, `collection_teams`, `collection_village_pics`, `collection_assignments`, `collection_assignment_billings`, `collection_visits`, `collection_receipts`, `collection_collector_targets` | model `Collection*` di `app/Models` | Lihat [COLLECTION.md](COLLECTION.md). Kwitansi lapangan hanya dihitung setelah disahkan. |
| | `collection_sync_items`, `collection_sync_states` | `CollectionSyncItem`, `CollectionSyncState` | Sinkronisasi aplikasi kolektif offline (dalam uji coba). |
| Landing page | tabel `landing_*` | `landing/src/Models/*` | Isi website publik. Data pendaftar **tidak** disimpan. |
| Sistem | `configurations` | `Configuration` | Pengaturan bisnis yang bisa diubah admin. Nilai awalnya dari `ConfigurationSeeder`. |
| | `audit_logs` | `AuditLog` | Append-only. Tidak boleh diubah atau dihapus. |

## Aturan

- **Perubahan skema selalu lewat migration baru.** Migration yang sudah dijalankan di server tidak boleh diedit.
- **Migration yang mengubah data** harus dicatat ke audit, dan backup diambil sebelum dijalankan. Contohnya ada di migration `add_unique_nik_to_customers_table` dan `add_unique_phone_npwp_to_customers_table`.
- **Uang** memakai kolom `decimal` (umumnya `12,2` atau `15,2`), tidak pernah `float`.
- **Seeder:**
  - `ConfigurationSeeder` mengisi konfigurasi bawaan.
  - `RolePermissionSeeder` mengisi role dan permission.
  - `DatabaseSeeder` menjalankan keduanya.

## Alur transaksi

Semua perubahan uang dibungkus `DB::transaction()` dengan baris yang dikunci (`lockForUpdate`) dan dicatat ke `audit_logs`.

| Kejadian | Tabel yang ditulis | Service |
|---|---|---|
| Generate tagihan periode | `billing_periods` (status `generated`), `billings`, `collection_targets` (snapshot), lalu `compensation_applications` / `payments` metode `deposit` + `deposit_allocations` bila ada kompensasi atau saldo, `notification_logs` | `BillingService::generate` |
| Pembayaran manual (admin/operator) | `payments`; `billings.status` → `paid` bila lunas; kelebihan → tagihan lain lalu `customer_deposits` (sumber `overpayment`) | `PaymentService::record` / `recordWithExcess` |
| Pembayaran online | `online_payments` (checkout), lalu saat callback valid: `payments` + `billings` (atau `customer_deposits` untuk isi saldo) | `OnlinePaymentService::checkoutUrl` / `handleCallback` / `settle` |
| Bayar dari saldo | `deposit_allocations`, `payments` metode `deposit` | `DepositService::allocate` |
| Kwitansi kolektif | `collection_visits`, `collection_receipts` (status menunggu). Baru saat disahkan: `payments` | `FieldService::report` / `approve` |
| Kompensasi disetujui | `customer_compensations`, `compensation_applications`, `billings.discount` / `total_amount` | `CompensationService::approve` / `applyPendingTo` |
| Suspend / restore / putus | `customer_services`, `audit_logs` (riwayat status, dibaca `ServiceStatusHistory`), `billings` (dihitung ulang), `network_actions` | `ServiceBillingLifecycle`, `NetworkActionService` |
| Refund putus layanan | `service_refunds`, lalu `deposit_refunds` saat dibayar | `ServiceRefundService` |
