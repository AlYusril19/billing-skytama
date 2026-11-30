# Role & Permission

Matriks lengkap (setiap permission × role, jumlah route, ketergantungan, paket) dibuat otomatis di [PERMISSIONS.md](PERMISSIONS.md). Untuk memperbaruinya:

```bash
php docs/tools/gen_permissions.php
```

Jalankan perintah ini setiap kali `app/Support/Permissions.php`, isi role, atau middleware `perm:` berubah. Dokumen ini menjelaskan konsepnya.

## 1. Dua jenis "role"

| Sumber | Kolom / tabel | Dipakai untuk |
|---|---|---|
| **Gudang** (aplikasi master user) | `users.role`, disinkronkan saat login | Hanya satu hal: role Gudang `superadmin` otomatis menjadi superadmin Billing. Nilai lain (di database dev saat ini: `admin`, `staff`) **tidak memberi akses apa pun** di Billing. |
| **Billing** (spatie/laravel-permission) | `roles`, `model_has_roles`, `role_has_permissions` | Semua hak akses Billing. Diatur di menu **Hak Akses & Audit**. |

User Gudang yang belum diberi role Billing akan melihat halaman *Belum ada akses* (middleware `billing.access`). User baru muncul di daftar Akses User setelah login pertama.

> **Teknisi / Gudang.** Brief serah-terima menyebut role "Teknisi" dan "Gudang". **Keduanya tidak ada sebagai role Billing.** Kode Billing juga tidak memeriksa nilai `users.role` selain `superadmin`. Bila staf teknisi atau gudang butuh akses Billing, buat role baru di halaman Role, misalnya dengan grup Jaringan (`network.*`). Daftar role yang ada di Gudang tidak bisa diverifikasi dari repo ini.

## 2. Role sistem (`Permissions::SYSTEM_ROLES`)

| Role | Untuk siapa | Isi bawaan (`Permissions::DEFAULTS`) |
|---|---|---|
| `superadmin` | Pemilik / pengelola sistem | Semua, lewat `Gate::before`. Satu-satunya yang mengelola role & akses user. Tidak bisa diubah atau dihapus. |
| `admin` | Admin kantor | Semua operasional dan keuangan, konfigurasi, audit, landing page, administrasi kolektif, verifikasi dan rekonsiliasi. **Tanpa** permission petugas kolektif dan tanpa kelola role/akses. |
| `operator` | Kasir / CS | Customer & layanan (lihat/tambah/ubah), tagihan, catat pembayaran & online, deposit (lihat/catat), kompensasi (lihat/ajukan), portal, ajukan tindakan jaringan, **sahkan setoran kolektif**, `payments.view`. |
| `kolektif` | Petugas penagihan lapangan | Hanya `collection.tasks`, `collection.visit`, `collection.receive-payment`: tugas sendiri, tanpa akses data customer atau tagihan lain. |

Isi role admin dan operator bisa diubah lewat halaman Role. Isi aktual di database dev tercantum di [PERMISSIONS.md](PERMISSIONS.md) (tanda ✓).

### Finance

**Finance tidak dibuat sebagai role sistem** (keputusan pemilik, 28 Nov 2026). Untuk membuatnya, buat role baru dan pilih **paket "Finance (Verifikasi & Rekonsiliasi)"** di form role. Paket lain yang tersedia:

- Petugas Kolektif
- Admin Penagihan
- Kasir / Pencatat Pembayaran
- Pengesah Setoran Kolektif

Isi tiap paket ada di [PERMISSIONS.md](PERMISSIONS.md#paket-permission-permissionspackages).

## 3. PIC kolektif vs administrator

- **PIC kolektif** adalah user yang terdaftar aktif di **Petugas & Tim** (`collection_collectors`). Hanya PIC yang melihat **Tugas Saya** dan boleh memakai `api/v1/collection/my/*`.
  - Memiliki permission saja tidak cukup.
  - Superadmin juga tidak otomatis menjadi PIC.
- **Admin, operator, dan superadmin tidak bisa ditunjuk sebagai petugas.** Mereka mencatat pembayaran langsung tanpa persetujuan siapa pun. Setoran petugas wajib disahkan orang lain.
- Aturannya ditegakkan di dua tempat:
  - `AccessControlService`: role atau gabungan role satu user tidak boleh memegang `FIELD_COLLECTOR` bersama `PAYMENT_AUTHORITY`.
  - `CollectorService::ineligibleReason()`: user dengan hak pembayaran atau pengesahan ditolak sebagai petugas.

Rincian: [../PAYMENTS.md](../PAYMENTS.md) bagian 2–3 dan [../COLLECTION.md](../COLLECTION.md) bagian 7.

## 4. Cara pengecekan di kode

| Tempat | Mekanisme |
|---|---|
| Route | Middleware `perm:a.b` atau `perm:a,b` (cukup salah satu), lihat `RequirePermission` |
| Controller / service | `$user->can('...')`, `Gate::allows` |
| Blade | `@can('...')` |
| Superadmin | `Gate::before` di `AppServiceProvider` |
| API key (`X-API-Key`) | Tanpa user. Hak akses dari env `BILLING_API_PERMISSIONS`; kosong berarti semua `*.view` kecuali `audit.view` |
| Portal pelanggan | Guard `customer` dan token portal, terpisah total dari permission staf |

Dua permission tidak dipasang di route, tetapi dicek di kode:

- `services.first-billing`: `ConfigurationController`, `CustomerServiceService`, form layanan.
- `billing.prorate`: konfigurasi prorata.

## 5. Menambah permission baru

Langkah yang sama ada di checklist [../DEVELOPMENT.md](../DEVELOPMENT.md).

1. Tambahkan ke `Permissions::GROUPS`. Bila perlu, tambahkan juga ke `DEFAULTS`, `REQUIRES`, `PACKAGES`, `FIELD_COLLECTOR`, atau `PAYMENT_AUTHORITY`.
2. Pasang `perm:` di route web **dan** API.
3. Buat migration yang menyinkronkan permission ke database, mengikuti pola migration permission yang sudah ada. Jangan mengandalkan seeder di production.
4. Jalankan `php docs/tools/gen_permissions.php` dan `python docs/tools/gen_routes.py`.
