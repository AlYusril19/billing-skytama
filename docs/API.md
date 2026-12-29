# Skytama Billing — API v1

Dokumentasi untuk frontend developer dan aplikasi integrasi.

- **Base URL:** `{APP_URL}/api/v1`
- **Format:** JSON. Semua response (termasuk error) selalu JSON.
- **Versi:** v1. Perubahan yang tidak kompatibel akan dibuat di `/api/v2`.
- **Daftar semua endpoint** beserta permission dan controller-nya: [ROUTES.md](ROUTES.md), bagian "API". Untuk struktur kode di balik API, lihat [ARCHITECTURE.md](ARCHITECTURE.md).

---

## 1. Autentikasi

Ada dua cara, untuk dua jenis klien:

| Klien | Cara | Header |
|---|---|---|
| **Frontend (user login)** | Token dari `POST /auth/login` | `Authorization: Bearer <token>` |
| **Server-to-server** (web / aplikasi lain) | API key **per project** dari menu *Sistem → Klien API* (disarankan), atau key lama dari `.env` (`BILLING_API_KEY`) | `X-API-Key: <key>` |

> API key **jangan pernah** dipakai di frontend/browser.

### API key per project (klien API)

Setiap web / aplikasi yang mengambil data Billing (mis. `web-teknisi`, `web-finance`) diberi API key sendiri oleh
superadmin di menu **Sistem → Klien API** (atau `POST /system/api-clients`, lihat bagian 8b):

- Key berbentuk `skb_` + 48 karakter acak, **ditampilkan sekali** saat dibuat / diganti; Billing hanya menyimpan hash SHA-256.
- Hak akses = daftar permission yang dicentang untuk project itu (bawaan **hanya baca**: semua `*.view` kecuali `audit.view`).
  Route di luar izinnya → `403`.
- Opsional **whitelist IP / CIDR**: request dari IP lain → `403` `IP ... tidak diizinkan untuk API key project ini.`
- Project dinonaktifkan / dihapus / key diganti → key lama langsung `401`.
- Aksi tulis lewat key project tercatat di audit dengan aktor `API <Nama> (<kode>)`; daftar project menampilkan
  *terakhir dipakai* (waktu & IP).

```http
GET /api/v1/customers HTTP/1.1
Host: billing.skytama.id
Accept: application/json
X-API-Key: skb_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
```

Contoh pembagian izin:

| Project | Izin yang disarankan |
|---|---|
| `web-teknisi` | `customers.view`, `services.view`, `network.view`, `network.monitoring.view` |
| `web-finance` | `billings.view`, `payments.view`, `reports.view` (sesuaikan dengan daftar permission di [PERMISSIONS.md](permissions/PERMISSIONS.md)) |

Key lama `BILLING_API_KEY` di `.env` **tetap berlaku** sebagai cadangan agar integrasi yang sudah jalan tidak putus
(hak aksesnya `BILLING_API_PERMISSIONS`). Setelah semua integrasi pindah ke key project, kosongkan `BILLING_API_KEY`.

**Hak akses (Phase 10).** Setiap endpoint dibatasi permission yang sama dengan menu web
(lihat bagian 8). User Bearer memakai role Billing miliknya. API key **default hanya baca**
(semua permission `*.view` kecuali audit). Key project memakai izin yang dicentang di *Klien API*; key `.env` lama
memakai `BILLING_API_PERMISSIONS` (dipisah koma, mis. `customers.view,customers.create`).

### Alur login frontend

Login memakai **akun Gudang** (email & password yang sama dengan login web billing / Gudang).

```
1. POST /auth/login {email, password}  → simpan data.token
2. Setiap request: Authorization: Bearer <token>
3. Response 401 → token tidak berlaku → arahkan user ke halaman login
4. POST /auth/logout saat user keluar
```

Catatan perilaku token:

- Token dikeluarkan oleh Gudang untuk aplikasi `billing` dan **tidak punya masa kedaluwarsa**; berakhir saat logout.
- **Satu sesi per user:** login baru (dari web billing maupun frontend) **membatalkan token billing sebelumnya** milik user tersebut.
- User yang dinonaktifkan di Gudang akan ditolak (401) paling lambat **5 menit** kemudian (begitu status lokal sudah `nonaktif`, token langsung ditolak). Role Gudang ikut diperbarui saat itu.
- User yang belum diberi role Billing tetap bisa login, tetapi semua endpoint data menjawab `403`.

### `POST /auth/login`

Tanpa autentikasi. Dibatasi 10 request per menit per IP, dan **5 kali gagal per email + IP**
(berikutnya `429` selama 1 menit). Login berhasil & gagal tercatat di audit trail.

Body:

```json
{ "email": "admin@skytama.co.id", "password": "rahasia" }
```

**APK Skytama Kolektif**: login & semua endpoint ber-token menolak APK di bawah versi minimum
(Konfigurasi → Aplikasi Kolektif) dengan `426` `{message, code: "app_update_required", current_version,
min_version, latest_version, download_url}`. APK mengirim header `X-Kolektif-Version`. Request non-APK
tidak terpengaruh. Profil `GET /mobile/profile` memuat `data.app` (`min_version`, `latest_version`,
`download_url`, `release_notes`).

`application` (opsional): `billing` (bawaan) atau `mobile`. Gudang menyimpan satu token per
pengguna per nama aplikasi dan mencabut token lama saat login ulang dengan nama yang sama.
APK Skytama Kolektif mengirim `mobile` agar login di web Billing tidak mencabut sesi HP (dan
sebaliknya). Nilai lain ditolak `422`.

`200 OK`:

```json
{
  "data": {
    "token": "12|xxxxxxxxxxxxxxxx",
    "token_type": "Bearer",
    "user": {
      "id": 3,
      "master_user_id": 501,
      "name": "Admin Billing",
      "email": "admin@skytama.co.id",
      "role": "admin",
      "status": "aktif",
      "photo": null,
      "nohp": "08123...",
      "is_superadmin": false,
      "billing_roles": ["operator"],
      "permissions": ["billings.view", "customers.view", "payments.create"],
      "last_sync_at": "2026-11-25T08:00:00.000000Z"
    }
  }
}
```

- `role` = role di **Gudang**; `billing_roles` = role di Billing; `permissions` = hak akses efektif
  (pakai untuk menampilkan/menyembunyikan menu & tombol di frontend).
- `is_superadmin` = true bila role Billing `superadmin` **atau** role Gudang `superadmin` (semua akses).

`401` — email/password salah. `403` — akun nonaktif (token Gudang yang terbit langsung dicabut). `422` — field kosong/format salah.
`429` — terlalu banyak percobaan gagal. `503` — server Gudang tidak dapat dihubungi.

### `GET /auth/me`

Data user yang sedang login (bentuk sama dengan `data.user` di atas, dibungkus `data`).
Jika dipanggil dengan API key → `403` (API key tidak mewakili user).

### `POST /auth/logout`

`200 OK` → `{ "message": "Logout berhasil." }`. Token langsung tidak berlaku.

### `PUT /auth/password`

Ganti password akun Gudang milik user yang login. Hanya untuk Bearer token
(API key → `403`). Password tersimpan di Gudang, jadi password baru langsung
berlaku untuk login billing maupun Gudang.

Body:

```json
{
  "current_password": "password-lama",
  "password": "password-baru",
  "password_confirmation": "password-baru"
}
```

| Field | Aturan |
|---|---|
| `current_password` | **wajib**; harus benar (diverifikasi ke Gudang) |
| `password` | **wajib**, min 8, harus sama dengan `password_confirmation`, berbeda dari password lama |

`200 OK`:

```json
{
  "message": "Password berhasil diganti.",
  "data": { "token": "13|yyyyyyyy", "token_type": "Bearer" }
}
```

> **Penting:** setelah berhasil, token lama **tidak berlaku lagi**. Ganti token
> yang disimpan frontend dengan `data.token`.

| Kode | Arti | Yang harus dilakukan frontend |
|---|---|---|
| `422` | `current_password` salah atau password baru tidak valid | Tampilkan `errors`; token lama tetap berlaku |
| `502` | Gudang gagal menyimpan password baru (password **belum** berubah) | Jika `data.token` ada, ganti token dengan itu; minta user mencoba lagi |

Lupa password (reset tanpa login) **tidak tersedia** di billing; dilakukan oleh admin di Gudang.

---

## 2. Konvensi umum

### Status code

| Kode | Arti |
|---|---|
| 200 | OK |
| 201 | Data berhasil dibuat |
| 401 | Belum login / token atau API key tidak valid |
| 403 | Tidak punya hak akses (permission) untuk endpoint ini, atau akun belum diberi role Billing |
| 404 | Data tidak ditemukan (termasuk customer yang diarsipkan, kecuali diminta) |
| 409 | Konflik status data (mis. generate periode yang sudah ditutup) |
| 422 | Validasi gagal |
| 502 | Gudang (server akun) tidak dapat memproses permintaan |
| 503 | Gudang tidak dapat dihubungi (login / validasi token) — coba lagi |
| 429 | Terlalu banyak request (60/menit, login 10/menit) |
| 500 | Kesalahan server |

### Format error

```json
{ "message": "Token tidak valid atau sudah kedaluwarsa." }
```

Validasi (`422`):

```json
{
  "message": "Nama customer wajib diisi. (and 1 more error)",
  "errors": {
    "name": ["Nama customer wajib diisi."],
    "address": ["Alamat wajib diisi."]
  }
}
```

### Pagination

Endpoint daftar mengembalikan `data`, `links`, dan `meta`:

```json
{
  "data": [ ... ],
  "links": { "first": "...", "last": "...", "prev": null, "next": "..." },
  "meta": { "current_page": 1, "last_page": 4, "per_page": 15, "total": 52 }
}
```

Parameter: `page`, `per_page` (1–100, default 15).

### Tipe data

- Tanggal: `YYYY-MM-DD`; waktu: ISO 8601 (`2026-11-24T10:15:00+07:00`).
- Nominal uang dikirim sebagai **string desimal** (`"150000.00"`) agar tidak kehilangan presisi — konversi di frontend.

---

## 3. Customer

Semua endpoint butuh autentikasi (Bearer atau API key).

**NIK dan NPWP tidak pernah dikirim** dalam response (tetap bisa diisi saat create/update).
Hapus/arsip customer **tidak tersedia** lewat API.

### Objek Customer

| Field | Tipe | Keterangan |
|---|---|---|
| `id` | int | |
| `customer_code` | string | Otomatis, contoh `CUS000001` |
| `name` | string | Nama sesuai KTP |
| `alias` | string\|null | Nama alias: nama yang dikenal di lapangan (maks. 150). Kirim kosong atau sama dengan `name` untuk mengosongkan. Juga ada di `customer` pada objek billing dan di data tugas kolektif. |
| `company`, `pic` | string\|null | |
| `email` | string\|null | |
| `phone` | string | |
| `village`, `address` | string | |
| `latitude`, `longitude` | string\|null | |
| `google_maps_url` | string | |
| `installation_location` | string\|null | |
| `installation_date` | date\|null | |
| `status` | string | `prospect` \| `active` \| `inactive` |
| `notes` | string\|null | |
| `is_archived` | bool | `true` jika customer diarsipkan |
| `archived_at` | datetime\|null | |
| `created_at`, `updated_at` | datetime | |
| `services` | array | Daftar layanan (lihat di bawah) |

Objek layanan (`services[]`):

| Field | Tipe | Keterangan |
|---|---|---|
| `id` | int | |
| `service_number` | string | contoh `SVC000001` |
| `package` | object | `id`, `package_code`, `name`, `download_speed`, `upload_speed` |
| `activation_date`, `billing_start_date` | date\|null | |
| `billing_day` | int\|null | |
| `monthly_price` | string | desimal |
| `status` | string | `pending` \| `active` \| `suspended` \| `terminated` |

### `GET /customers`

| Query | Keterangan |
|---|---|
| `search` | Cari di kode, nama KTP, nama alias, no. HP |
| `status` | `prospect` \| `active` \| `inactive` |
| `village` | Kunci desa dari `GET /customers/stats` (huruf kecil, spasi dirapikan; ejaan desa yang berbeda tetap satu desa). `-` = pelanggan tanpa desa |
| `package` | Filter layanan: ID paket, `catalog-{id}` (semua paket di katalog itu), atau `none` (belum punya layanan) |
| `include_archived` | `1` = ikut tampilkan customer yang diarsipkan |
| `per_page`, `page` | Pagination |

### `GET /customers/stats`

Jumlah pelanggan untuk dashboard (permission `customers.view`), sama dengan kartu *Pelanggan* di dashboard web.
Pelanggan diarsipkan dan mitra reseller tidak dihitung. Query opsional `village` (kunci desa) → `summary` hanya untuk desa itu;
`villages` selalu berisi semua desa (urut nama, *Tanpa desa* `-` paling akhir).

- `active`: status pelanggan `active`, **termasuk isolir**; `isolir`: bagian dari `active` yang punya layanan `suspended`.
- `inactive`: nonaktif / putus (tidak masuk angka utama); `prospect`: belum berlangganan; `total` = `active + inactive + prospect`.
- `new_this_month`: pelanggan aktif dengan tanggal pasang (`installation_date`) di bulan berjalan.

```json
{
  "data": {
    "village": "kalikatir",
    "summary": { "active": 114, "isolir": 0, "inactive": 4, "prospect": 0, "new_this_month": 1, "total": 118 },
    "villages": [
      { "key": "bangsri", "name": "Bangsri", "active": 0, "isolir": 0, "inactive": 1, "prospect": 0, "new_this_month": 0 },
      { "key": "-", "name": "(Tanpa desa)", "active": 3, "isolir": 0, "inactive": 2, "prospect": 0, "new_this_month": 0 }
    ]
  }
}
```

### `GET /customers/{id | customer_code}`

Menerima ID (`12`) atau kode (`CUS000012`). Query `include_archived=1` untuk membuka customer yang diarsipkan.

### `POST /customers` → `201`

### `PUT /customers/{id | customer_code}` → `200`

Body (validasi sama dengan form web; field wajib harus selalu dikirim, juga pada PUT/PATCH):

| Field | Aturan |
|---|---|
| `name` | **wajib**, maks 255 |
| `phone` | opsional, maks 20. Boleh kosong dan boleh sama dengan customer lain (sejak 2026-12-04) |
| `address` | **wajib** |
| `status` | **wajib**: `prospect` \| `active` \| `inactive` |
| `company`, `pic` | opsional, maks 255 |
| `nik` | **wajib**, 16 digit, unik (termasuk customer arsip) |
| `npwp` | opsional, maks 25, unik (angkanya saja), termasuk arsip; "-" = kosong |
| `email` | opsional, email valid, maks 255 |
| `village` | opsional, maks 100 |
| `latitude`, `longitude` | opsional, angka (latitude -90..90, longitude -180..180) |
| `google_maps_url` | **wajib**, URL valid, maks 2000 |
| `installation_location` | opsional, maks 255 |
| `installation_date` | opsional, tanggal |
| `notes` | opsional, maks 5000 |

Customer yang diarsipkan tidak dapat diubah (`404`).

Customer yang dibuat/diubah lewat **Bearer token** mencatat user tersebut sebagai `created_by` / `updated_by`. Lewat API key, kolom tersebut kosong.

### Import customer dari Excel (`customers.create`)

Hanya data customer (tanpa layanan). Alur 3 langkah, **semua atau tidak sama sekali**: bila satu baris
tidak valid, tidak ada yang disimpan. Aturan validasi sama dengan `POST /customers` (NIK & NPWP unik,
juga terhadap customer arsip dan baris lain di file).

| Endpoint | Keterangan |
|---|---|
| `GET /customers/import/template` | Unduh template `.xlsx` (lembar "Data Customer" + "Petunjuk"). Kolom NIK / No. HP / NPWP sudah berformat teks. |
| `GET /customers/import/columns` | Daftar kolom: `key`, `label`, `required`, `description`, `example` (untuk tampilan petunjuk di frontend). |
| `POST /customers/import/preview` | `multipart/form-data`, field `file` (.xlsx, maks 5 MB, maks 1000 baris). Hanya lembar pertama dibaca; baris 1 = judul kolom (huruf besar / `*` diabaikan). |
| `POST /customers/import` → `201` | `{ "token": "…" }` dari pratinjau. Token sekali pakai, berlaku 30 menit, hanya untuk pengunggahnya. |

Respons pratinjau (`200`):

```json
{
  "data": {
    "token": "40 karakter",
    "file": "pelanggan.xlsx",
    "total": 3,
    "valid": false,
    "expires_in_minutes": 30,
    "errors": [ { "row": 4, "messages": ["NIK sama dengan baris 2."] } ],
    "rows": [ { "row": 2, "name": "Andi", "phone": "0812…", "village": "Kalikatir", "status": "active", "valid": true } ]
  }
}
```

`row` = nomor baris di Excel. NIK / NPWP tidak dikembalikan. Respons simpan:
`{ "message": "3 customer berhasil diimpor.", "data": { "created": 3, "customers": [ { "id", "customer_code", "name" } ] } }`.
Error file (bukan .xlsx, kolom wajib tidak ada, lebih dari 1000 baris) dan token kedaluwarsa / ada baris
tidak valid saat disimpan → `422` dengan `message`.

Catatan nilai: Status boleh `Prospek` / `Aktif` / `Nonaktif` (atau `prospect` / `active` / `inactive`);
Tanggal Pemasangan `2026-11-01`, `01/11/2026`, atau sel tanggal Excel; NIK yang tersimpan sebagai **angka**
di Excel ditolak (Excel membulatkan angka > 15 digit); No. HP angka diberi nol depan kembali (`8123…` → `08123…`).

---

## 4. Periode Billing

Periode = satu bulan penagihan. Billing dibuat dengan **generate** periode.

### Objek Periode

| Field | Tipe | Keterangan |
|---|---|---|
| `id` | int | |
| `code` | string | `BP` + tahun + bulan, contoh `BP202611` |
| `month`, `year` | int | |
| `start_date`, `end_date` | date | Awal & akhir bulan |
| `billing_date` | date | Tanggal penagihan; jatuh tempo pada mode **global** |
| `status` | string | `draft` \| `generated` \| `closed` |
| `generated_at` | datetime\|null | Generate pertama |
| `billings_count` | int | Jumlah billing di periode ini |

### `GET /billing-periods`

Terbaru di atas. Query: `per_page`, `page`.

### `GET /billing-periods/{id}`

### `POST /billing-periods` → `201`

| Field | Aturan |
|---|---|
| `month` | **wajib**, 1–12; kombinasi bulan+tahun harus belum ada |
| `year` | **wajib**, 2000–2100 |
| `billing_date` | **wajib**, tanggal |

### `POST /billing-periods/{id}/generate` → `200`

Membuat billing untuk layanan yang:

- berstatus `active` dan customernya tidak diarsipkan,
- `billing_start_date` kosong atau ≤ akhir periode,
- **belum** punya billing di periode ini.

Aman dipanggil berulang: panggilan berikutnya hanya menagih layanan yang baru aktif.

Jatuh tempo mengikuti konfigurasi `billing_mode`:

- `global` → `billing_date` periode,
- `per_service` → tanggal `billing_day` layanan di bulan periode (maks. akhir bulan; tanpa `billing_day` → `billing_date`).

```json
{
  "message": "Billing berhasil digenerate untuk 12 layanan.",
  "data": { "created": 12, "billing_period": { "...": "objek periode" } }
}
```

`409` bila periode berstatus `closed`.

---

## 5. Billing (Tagihan)

### Objek Billing

| Field | Tipe | Keterangan |
|---|---|---|
| `id` | int | |
| `invoice_number` | string | contoh `INV261100001` (prefix dari konfigurasi) |
| `billing_period` | object | `id`, `code`, `month`, `year` |
| `customer` | object\|null | `id`, `customer_code`, `name`, `phone`, `is_archived` |
| `customer_service_id` | int | |
| `customer_name`, `service_number`, `package_name` | string | Snapshot saat billing dibuat |
| `monthly_price`, `installation_fee`, `discount`, `tax`, `total_amount` | string | desimal |
| `paid_amount` | string | Total pembayaran |
| `outstanding_amount` | string | Sisa tagihan (`0.00` bila lunas/dibatalkan) |
| `due_date` | date | Jatuh tempo |
| `status` | string | `unpaid` \| `paid` \| `cancelled` |
| `is_overdue` | bool | `true` bila `unpaid` dan hari ini **sudah lewat** `due_date` (jatuh tempo hari ini belum overdue) |
| `days_past_due` | int | Hari lewat jatuh tempo (0 bila tidak overdue) |
| `paid_at` | datetime\|null | |
| `notes` | string\|null | |
| `payments` | array | Hanya di endpoint detail (lihat Objek Pembayaran) |

> "Overdue" **bukan status tersimpan**; selalu dihitung dari tanggal. Untuk tampilan gunakan `is_overdue`.

### `GET /billings`

| Query | Keterangan |
|---|---|
| `search` | Cari nomor invoice, nama customer, atau nomor layanan |
| `status` | `unpaid` \| `paid` \| `cancelled` \| `overdue` |
| `billing_period_id` | Filter periode |
| `customer_id` | Filter customer (riwayat tagihan customer) |
| `billing_type` | `regular` \| `prorate` \| `restore` \| `final` \| `opening` |
| `due_from`, `due_to` | Rentang jatuh tempo (`YYYY-MM-DD`) |
| `per_page`, `page` | Pagination |

Urutan: jatuh tempo terbaru di atas.

### `GET /billings/{id | invoice_number}`

Detail billing beserta `payments`.

---

## 6. Pembayaran

### Objek Pembayaran

| Field | Tipe | Keterangan |
|---|---|---|
| `id` | int | |
| `billing_id` | int | |
| `amount` | string | desimal |
| `payment_date` | date | |
| `payment_method` | string\|null | bebas, mis. `cash`, `transfer`, `qris` |
| `reference_number` | string\|null | |
| `bank` | object\|null | bank **asal** transfer: `code`, `name`, `account_number`, `account_name`, `transfer_date` (null untuk non-transfer / data lama) |
| `destination_account` | object\|null | rekening **tujuan** (rekening perusahaan penerima): `id`, `bank_code`, `bank_name`, `account_number`, `account_name`, `label`, `is_active` (null untuk non-transfer / data lama) |
| `verification` | object | `verified`, `verified_at`, `verified_by`, `note` |
| `notes` | string\|null | |
| `created_by` | object\|null | `id`, `name` user yang mencatat (null bila lewat API key) |
| `created_at` | datetime | |

### `GET /billings/{id | invoice_number}/payments`

### `POST /billings/{id | invoice_number}/payments` → `201`

| Field | Aturan |
|---|---|
| `amount` | **wajib**, ≥ 1 dan ≤ sisa tagihan |
| `payment_date` | **wajib**, tanggal, tidak boleh di masa depan |
| `payment_method` | opsional, maks 50 |
| `reference_number` | opsional, maks 100 |
| `notes` | opsional, maks 1000 |
| `sender_bank` | **wajib bila** `payment_method = transfer`; kode bank asal (`BCA`, `BNI`, `BRI`, `MANDIRI`, …, `OTHER`) |
| `sender_bank_name` | wajib bila `sender_bank = OTHER` |
| `sender_account_number`, `sender_account_name`, `transfer_date` | opsional (info rekening pengirim) |
| `destination_account_id` | id rekening perusahaan (lihat `GET /bank-accounts?active=1`). **Wajib bila** `payment_method = transfer` **dan** sudah ada minimal satu rekening aktif; harus rekening aktif. Diabaikan untuk metode selain transfer |

Bila sisa tagihan menjadi 0, status billing otomatis `paid`. Billing `paid`/`cancelled` → `422`.
Pencatatan dikunci per billing, jadi dua kasir yang membayar bersamaan tidak bisa melebihi total.

```json
{
  "message": "Pembayaran berhasil dicatat.",
  "data": {
    "payment": { "...": "objek pembayaran" },
    "billing": { "...": "objek billing terbaru" }
  }
}
```

### Rekening Perusahaan & Pencocokan Mutasi

Rekening perusahaan = rekening **tujuan** transfer pelanggan. Dipilih saat mencatat pembayaran /
deposit transfer, lalu dipakai mencocokkan data billing dengan mutasi rekening (integrasi API
mutasi bank pihak ketiga belum dibuat; endpoint di bawah menyiapkan datanya).

| Endpoint | Permission | Keterangan |
|---|---|---|
| `GET /bank-accounts` | `payments.view` / `payments.create` / `deposits.create` / `bank-accounts.manage` (API key: ya) | daftar rekening; `?active=1` hanya yang aktif (isi pilihan form) |
| `POST /bank-accounts` → `201` | `bank-accounts.manage` (user login) | `bank_code` (kode bank, `OTHER` + `bank_name`), `account_number` (angka saja, unik per bank), `account_name`, `label?`, `is_active?`, `sort_order?` |
| `PUT /bank-accounts/{id}` | `bank-accounts.manage` | field sama. `422` bila mengubah bank/nomor rekening yang **sudah dipakai** transaksi — nonaktifkan & buat rekening baru |
| `DELETE /bank-accounts/{id}` | `bank-accounts.manage` | hanya rekening yang belum pernah dipakai (`422` bila sudah) |
| `GET /payments/transfers` | `payments.view` (API key: ya) | uang masuk via transfer untuk dicocokkan dengan mutasi |
| `GET /payments/gateway` | `payments.view` (API key: ya) | uang masuk via payment gateway (Duitku): nominal, biaya admin, uang bersih, tanggal settlement |

`GET /payments` (daftar pembayaran Finance) juga menerima filter `destination_account_id`
(id rekening, atau `none` = transfer tanpa rekening tujuan) dan `meta_summary.transfer.per_destination`
berisi rekap jumlah & nominal per rekening tujuan.

> **Untuk pembukuan web finance, pakai [API-FINANCE-V1.md](API-FINANCE-V1.md)** (`/finance/*`, izin `finance.read`): setiap uang
> tepat satu kali, termasuk yang dibatalkan. Endpoint di bawah tetap ada, tetapi datanya saling tumpang tindih.
>
> Isian opsional saat mencatat: `proof` (berkas, uang masuk); `source` (`bank-1`/`kas-1`),
> `recipient_bank`, `recipient_account_number`, `recipient_account_name`, `proof` (refund & revenue share). Semua tunai
> masuk ke Cash Finance; `cash_account_id` diabaikan. `POST /payments/{id}/verify` untuk tunai dari operator, kasir, atau owner hanya
> bisa oleh admin (`403`) dan berarti uangnya sudah diterima finance.
> `payout_method: deposit` di revenue share kini otomatis menambah saldo; jangan mencatat deposit terpisah.

#### `GET /payments/gateway`

Transaksi pembayaran online (Duitku) yang **sudah lunas**, untuk website finance. Hanya membaca.

| Parameter | Aturan |
|---|---|
| `start_date`, `end_date` | **wajib**, rentang maks. 92 hari |
| `date_field` | `paid_at` (default, waktu lunas) atau `settlement_date` (tanggal dana dicairkan Duitku ke rekening) |
| `fee_status` | `known` (biaya admin sudah diketahui) / `unknown` |
| `payment_code` | kode metode Duitku, mis. `BC`, `SP` |
| `purpose` | `billing` (bayar tagihan) / `deposit` (isi saldo) |

Tiap baris: `merchant_order_id`, `reference`, `purpose`, `payment_code`, `payment_method_label`,
`paid_at`, `settlement_date`, `amount` (nominal kotor yang dibayar pelanggan), `fee` (biaya admin
gateway), `net_amount` (uang bersih diterima perusahaan), `fee_known`, `fee_source` (`gateway` = dari
API cek status Duitku, `manual` = diisi admin), `invoice_number`, `deposit_number`, `customer`,
`payment_id`, `needs_review`. Nominal berupa string 2 desimal.

**Biaya admin bisa belum diketahui** (`fee`/`net_amount` = `null`, `fee_known: false`): callback
Duitku tidak membawa biaya admin, jadi biaya diambil terjadwal dari API cek status Duitku
(`payments:sync-gateway-fees`, menit 15 & 45 tiap jam, dicoba ulang tiap 6 jam selama 30 hari) atau
diisi admin. Baris seperti itu **tidak ikut** `meta.fee_total` / `meta.net_total`.

`meta`: `fee_bearer` (`merchant` = biaya dipotong dari dana diterima, `net_amount = amount − fee`;
`customer` = dibayar pelanggan di atas nominal, `net_amount = amount`), `count`, `gross_total`,
`fee_total`, `net_total`, `fee_known_count`, `fee_unknown_count`, `fee_unknown_gross`,
`per_payment_method[]` (`payment_code`, `label`, `count`, `gross_total`, `fee_total`, `net_total`).

#### `GET /payments/transfers`

| Parameter | Aturan |
|---|---|
| `start_date`, `end_date` | **wajib**, rentang maks. 92 hari |
| `destination_account_id` | opsional: id rekening, atau `none` (transfer tanpa rekening tujuan — data lama) |
| `date_field` | `payment_date` (default) atau `transfer_date` (pakai tanggal transfer bila diisi, jatuh ke tanggal bayar bila kosong — lebih dekat ke tanggal mutasi) |
| `verification` | `verified` / `unverified` (deposit tidak punya status verifikasi, jadi tidak ikut bila filter ini diisi) |

Isi: pembayaran tagihan dengan metode `transfer` (`type: payment`) + deposit tunai-baru dengan
metode `transfer` (`type: deposit`, termasuk sisa kelebihan bayar `deposit_source: overpayment`),
urut tanggal. **Satu transfer pelanggan bisa menjadi beberapa baris** (kelebihan bayar melunasi
tagihan lain lalu sisanya jadi deposit) — barisnya berbagi tanggal, rekening tujuan & `reference_number`,
jadi cocokkan mutasi dengan **jumlah** baris-baris tersebut. Hanya membaca; tandai cocok lewat
`POST /payments/{id}/verify`.

```json
{
  "data": [
    {
      "type": "payment",
      "id": 812,
      "payment_date": "2026-11-20",
      "transfer_date": "2026-11-19",
      "amount": "150000.00",
      "destination_account": { "id": 1, "bank_code": "BCA", "bank_name": "BCA", "account_number": "1234567890", "account_name": "PT Skytama", "label": "Operasional", "is_active": true },
      "sender": { "bank_code": "BRI", "bank_name": "BRI", "account_number": "555", "account_name": "Andi" },
      "reference_number": "TRX7",
      "invoice_number": "INV261100041",
      "deposit_number": null,
      "customer": { "id": 3, "name": "Andi", "service_number": "SKY-0003" },
      "deposit_source": null,
      "payment_id": null,
      "verified": false,
      "verified_at": null,
      "created_at": "2026-11-20T09:12:00+07:00"
    }
  ],
  "meta": {
    "start_date": "2026-11-01", "end_date": "2026-11-30", "date_field": "payment_date",
    "count": 3, "total": "375000.00",
    "per_account": [ { "account_id": 1, "label": "BCA · 1234567890 · a.n. PT Skytama (Operasional)", "count": 2, "total": "225000.00" } ]
  }
}
```

---

## 7. Notifikasi (WhatsApp / Telegram)

WhatsApp dikirim ke pelanggan (tagihan baru, pengingat, bukti bayar); Telegram ke admin
(pembayaran masuk, ringkasan generate). Pesan otomatis masuk antrian lalu dikirim scheduler
(07:00–21:00 WIB). Endpoint di bawah mengirim **langsung** tanpa menunggu antrian.

### Objek Notifikasi

```json
{
  "id": 12,
  "channel": "whatsapp",
  "type": "payment_received",
  "type_label": "Bukti pembayaran",
  "recipient": "6281234567890",
  "recipient_name": "Andi",
  "message": "Yth. Andi, ...",
  "status": "sent",
  "status_label": "Terkirim",
  "attempts": 1,
  "last_error": null,
  "driver": "fonnte",
  "sent_at": "2026-11-25T08:01:04+07:00",
  "customer_id": 3,
  "billing_id": 41,
  "payment_id": 7,
  "invoice_number": "INV261100041",
  "created_by": null,
  "created_at": "2026-11-25T07:59:30+07:00"
}
```

- `channel`: `whatsapp` | `telegram`
- `status`: `pending` | `sending` | `sent` | `failed` (gagal dicoba ulang otomatis maks. 3×, jeda 10 menit)
- `type`: `invoice_issued`, `due_reminder`, `overdue_reminder`, `manual_reminder`, `payment_received`,
  `admin_payment`, `admin_generate`, `test`
- `driver`: `log` berarti mode uji — pesan hanya dicatat di log server, tidak terkirim.

### `GET /notifications`

Filter: `status`, `channel`, `type`, `search` (nama/nomor/invoice), `billing_id`, `customer_id`,
`date_from`, `date_to`, `per_page` (1–100). Terbaru di atas. Tambahan `meta.status_counts`
berisi jumlah per status (`{"pending": 2, "sending": 0, "sent": 120, "failed": 1}`).

### `POST /notifications/{id}/resend` → `200`

Kirim sekarang pesan berstatus `pending`/`failed`. `409` bila sudah terkirim / sedang diproses,
`502` bila provider menolak (detail di `data.last_error`).

### `POST /billings/{id | invoice_number}/remind` → `201`

Kirim pengingat WhatsApp untuk tagihan belum lunas (template mengikuti status jatuh tempo).
`422` bila WhatsApp nonaktif, tagihan sudah lunas/dibatalkan, atau nomor pelanggan tidak valid.
`502` bila provider menolak.

---

## 8. Hak Akses & Audit (Phase 10)

### Permission

Daftar tetap (ditentukan di kode). Role bawaan: `superadmin` (semua, tidak dapat diubah),
`admin`, `operator`; role lain dibuat sendiri.

| Modul | Permission |
|---|---|
| Customer | `customers.view`, `customers.create`, `customers.update`, `customers.archive` |
| Layanan | `services.view`, `services.create`, `services.update`, `services.delete`, `services.first-billing` |
| Paket & katalog | `catalog.view`, `catalog.manage` |
| Billing | `billings.view`, `billing-periods.view`, `billing-periods.manage`, `billings.suspension`, `billing.prorate` |
| Pembayaran | `payments.create`, `payments.online` |
| Deposit | `deposits.view`, `deposits.create`, `deposits.allocate`, `deposits.refund` |
| Kompensasi | `compensations.view`, `compensations.create`, `compensations.approve` |
| Target penagihan | `collection-target.view`, `collection-target.manage` |
| Laporan | `reports.view` |
| Notifikasi | `notifications.view`, `notifications.remind`, `notifications.manage` |
| Konfigurasi | `configurations.manage` |
| Hak akses | `access.roles`, `access.users` |
| Audit | `audit.view` |

Permission per endpoint API: baca data → `*.view`; `POST /customers` → `customers.create`;
`PUT /customers/{id}` → `customers.update`; `POST /billing-periods` & `.../generate` → `billing-periods.manage`;
`POST /billings/{id}/payments` → `payments.create`; `POST /billings/{id}/remind` → `notifications.remind`;
`POST /notifications/{id}/resend` → `notifications.manage`.

### `GET /permissions` (`access.roles`)

```json
{ "data": [ { "module": "customers", "label": "Customer",
  "permissions": [ { "name": "customers.view", "label": "Lihat customer & riwayat tagihannya" } ] } ] }
```

### Role (`access.roles`; daftar juga boleh dengan `access.users`)

| Endpoint | Keterangan |
|---|---|
| `GET /roles` | `[{ id, name, is_system, editable, deletable, permissions: [...], users_count }]` |
| `POST /roles` → `201` | body `{ "name": "kasir", "permissions": ["billings.view", "payments.create"] }` |
| `PUT /roles/{id}` | body `{ "permissions": [...] }` (+ `name` untuk role kustom). `superadmin` → `422` |
| `DELETE /roles/{id}` | role bawaan atau masih dipakai user → `422` |

`name`: huruf kecil, angka, spasi, `-`, `_` (3–50), unik.

### User (`access.users`)

| Endpoint | Keterangan |
|---|---|
| `GET /users?search=&role=&status=&per_page=` | user yang pernah login (dari Gudang) + `billing_roles` & `permissions`. `status`: `aktif` (bawaan), `nonaktif`, atau `semua` |
| `PUT /users/{id}/roles` | body `{ "roles": ["operator"] }` — mengganti semua role user. Akun nonaktif hanya boleh dicabut role-nya; menambah role → `422` |

`422` bila mengubah role sendiri, atau memberi/mencabut `superadmin` tanpa menjadi superadmin.
Membutuhkan Bearer (API key → `403`).

### Audit trail (`audit.view`, hanya baca)

`GET /audit-logs` — filter `user_id`, `module`, `event`, `actor_type` (`user`|`api_key`|`system`|`guest`),
`date_from`, `date_to` (Y-m-d), `subject_type`, `subject_id`, `search`, `logins_only=1`, `per_page`.

`GET /audit-logs/{id}`:

```json
{
  "data": {
    "id": 88,
    "created_at": "2026-11-25T09:12:03+07:00",
    "actor": { "type": "user", "user_id": 2, "name": "Sukma" },
    "event": "updated", "event_label": "Diubah",
    "module": "customers", "module_label": "Customer",
    "description": "CUS000012 · Budi",
    "subject": { "type": "Customer", "id": 12 },
    "old_values": { "phone": "0812..." },
    "new_values": { "phone": "0899..." },
    "meta": null,
    "ip_address": "10.0.0.5", "user_agent": "Mozilla/5.0 ...",
    "method": "PUT", "url": "https://billing.example/customers/12"
  }
}
```

Modul: `auth`, `access`, `customers`, `services`, `catalog`, `billing`, `payments`, `notifications`,
`network`, `configurations`. Event utama: `auth.login`, `auth.failed`, `auth.logout`, `auth.forced_logout`, `auth.idle_logout`,
`auth.password_changed`, `created`, `updated`, `deleted`, `restored`, `billing.generated`,
`billing.suspension`, `payment.recorded`, `notification.*`, `configuration.updated`, `role.*`,
`user.roles_updated`, `network.*` (pemetaan & tindakan jaringan). Password/token tidak pernah disimpan; NIK/NPWP disamarkan.
Catatan audit tidak dapat diubah atau dihapus (tidak ada endpoint, ditolak juga oleh database).

---

## 8b. Koneksi API & Klien API (khusus superadmin)

Hanya user **superadmin** dengan Bearer token. API key (project maupun `.env`) selalu `403`.

### Koneksi keluar (menimpa `.env`)

| Method | Endpoint | Keterangan |
|---|---|---|
| `GET` | `/system/integrations` | Daftar koneksi `whatsapp`, `telegram`, `duitku` beserta field-nya (Gudang tidak termasuk: hanya `.env`) |
| `PUT` | `/system/integrations/{service}` | Simpan sebagian / semua field. Field dikirim `""` = kembali ke `.env`; rahasia kosong = tidak diubah, `clear[api_key]=1` = hapus rahasia dari web |
| `POST` | `/system/integrations/{service}/test` | Tes koneksi memakai nilai efektif, ditimpa field yang dikirim (tidak disimpan) → `{data: {ok, message}}` |
| `DELETE` | `/system/integrations/{service}` | Hapus semua nilai web → kembali ke `.env` |

Objek field: `key`, `label`, `type` (`url`/`text`/`secret`/`int`/`bool`/`select`), `options`, `min`, `max`, `env_name`,
`source` (`web`/`env`), `web_value` (rahasia selalu `null`), `has_web_secret`, `env_display` & `effective_display`
(rahasia disamarkan `abc••••••••xyz`). `bool` dikirim `"1"`/`"0"`.

Koneksi Gudang (login) tidak bisa diatur lewat API/web; `{service}=gudang` → `404`. Alamatnya hanya di `.env` (`APP_URL_API`, `GUDANG_*`).

```json
PUT /api/v1/system/integrations/telegram
{ "driver": "telegram", "bot_token": "123456:ABC..." }
→ 200 { "message": "Koneksi disimpan.", "changed": ["driver", "bot_token"], "test": null, "data": { ... } }
```

### Klien API per project

| Method | Endpoint | Keterangan |
|---|---|---|
| `GET` | `/system/api-clients` | Daftar project |
| `POST` | `/system/api-clients` → `201` | `code` (huruf kecil/angka/`-`/`_`, unik), `name`, `description?`, `permissions?` (bawaan hanya baca), `allowed_ips?` (array IP/CIDR), `is_active?`. Respons berisi **`api_key` (sekali saja)** |
| `GET` | `/system/api-clients/{id}` | Detail |
| `PUT` | `/system/api-clients/{id}` | Ubah field yang dikirim |
| `POST` | `/system/api-clients/{id}/regenerate` | Key baru (`api_key`), key lama langsung tidak berlaku |
| `DELETE` | `/system/api-clients/{id}` | Hapus; key tidak berlaku |

Objek: `id`, `code`, `name`, `description`, `key_prefix` (12 karakter awal), `permissions`, `allowed_ips`, `is_active`,
`last_used_at`, `last_used_ip`, `key_rotated_at`, `created_at`. Hash key tidak pernah dikirim.

---

## 9. Pembayaran Online (Duitku)

Permission `payments.online`. Pelanggan membayar lewat **link publik** aplikasi (signed URL,
tidak perlu login) yang mengarah ke halaman pembayaran Duitku. Pembayaran sukses tercatat otomatis
sebagai pembayaran billing (`payment_method: "duitku"`).

### `GET /billings/{id | invoice_number}/payment-link`

`test_mode` = `true` bila Duitku masih sandbox di server production: `url` kosong dan `online_payment_enabled` portal `false`
(link tidak boleh dibagikan ke pelanggan).

```json
{
  "data": {
    "enabled": true,
    "test_mode": false,
    "payable": true,
    "amount": 150000,
    "url": "https://billing.example/bayar/INV261100041?signature=...",
    "transactions": [ { "...": "objek transaksi online, lihat di bawah" } ]
  }
}
```

`url` = `null` bila Duitku nonaktif atau tagihan sudah lunas. Kirim `url` ke pelanggan (WhatsApp, dsb.).

### Objek transaksi online

Field `purpose`: `billing` (bayar tagihan) | `deposit` (isi saldo, `billing_id` null,
`customer_id` / `customer_service_id` / `deposit_number` terisi). Filter daftar: `purpose`, `customer_id`.

```json
{
  "id": 5,
  "gateway": "duitku",
  "merchant_order_id": "INV261100041-1",
  "reference": "DXXXXS875LXXXX32IJZ7",
  "amount": 150000,
  "status": "paid",
  "status_label": "Dibayar",
  "payment_code": "BC",
  "payment_method_label": "BCA VA",
  "fee": 4000,
  "expires_at": "2026-11-26T09:00:00+07:00",
  "paid_at": "2026-11-25T10:12:00+07:00",
  "needs_review": false,
  "review_note": null,
  "billing_id": 41,
  "invoice_number": "INV261100041",
  "customer_name": "Andi",
  "payment_id": 77,
  "created_at": "2026-11-25T09:00:00+07:00"
}
```

`status`: `pending` | `paid` | `failed` | `expired`. `needs_review = true`: uang diterima tetapi
tagihan sudah lunas/terbayar sebagian sebelumnya — perlu ditangani manual.

### `GET /online-payments`

Filter: `status`, `needs_review`, `billing_id`, `search` (invoice, order ID, referensi, nama),
`date_from`, `date_to`, `per_page`. Tambahan `meta.status_counts`
(`pending`, `paid`, `failed` (termasuk kedaluwarsa), `needs_review`).

Field finance per transaksi: `fee` (biaya admin gateway, `null` bila belum diketahui), `net_amount`
(uang bersih), `fee_source` (`gateway` / `manual`), `settlement_date` (tanggal pencairan dari Duitku).

### `PUT /online-payments/{id}/fee` → `200`

Isi / koreksi biaya admin secara manual (bila Duitku tidak mengembalikannya). Body `{ "fee": 4000 }`.
Hanya untuk transaksi `paid`; `fee` antara 0 dan nominal transaksi (`422` bila tidak). Permission
`payments.online` (API key hanya-baca: `403`). Dicatat di audit `payment.gateway_fee_set`.

### `POST /online-payments/{id}/check` → `200`

Cek status ke Duitku untuk transaksi `pending` (bila callback belum diterima). `409` bila bukan
pending, `502` bila Duitku tidak dapat dihubungi. Jangan dipanggil berulang otomatis — Duitku
membatasi frekuensi API ini.

### Callback Duitku (bukan untuk frontend)

`POST {APP_URL}/api/payments/duitku/callback` — diisi di dashboard Duitku. Diverifikasi signature
HMAC-SHA256 `merchantCode + amount + merchantOrderId` dengan API key, nominal harus cocok.

---

## 10. Jaringan MikroTik / PPPoE (Phase 11)

Billing mengakses router lewat **API RouterOS** (port 8728 / API-SSL 8729, RouterOS v6 & v7).
Satu layanan = satu PPPoE secret di satu router. Billing hanya membaca `/ppp/secret`,
`/ppp/active`, `/ppp/profile`, `/system/*`, dan hanya mengubah profile/disabled secret serta
memutus sesi aktif. Secret tidak pernah dibuat atau dihapus dari Billing.

Permission: `network.view` (lihat), `network.routers.manage` (router), `network.mapping`
(pemetaan & sinkronisasi), `network.actions.request` (ajukan), `network.actions.approve` (setujui).
Password router tidak pernah dikirim di respons.

**Status bisnis vs status jaringan.** `service_status` (`active`/`suspended`/…) adalah status Billing.
`network_state` adalah kondisi di router: `unmapped`, `unknown` (belum sync), `missing` (secret hilang),
`isolated` (profile isolir / disabled), `online`, `offline`. Status Billing hanya berubah setelah
tindakan jaringan **terverifikasi** di router.

### Router

| Method | Endpoint | Permission |
|---|---|---|
| GET | `/network/dashboard` | `network.view` — ringkasan + daftar router |
| GET | `/network/routers` | `network.view` |
| GET | `/network/routers/{id}` | `network.view` — `meta.unmatched_secrets`, `meta.sync_logs` |
| POST | `/network/routers` → `201` | `network.routers.manage` |
| PUT | `/network/routers/{id}` | `network.routers.manage` (password kosong = tidak diganti) |
| DELETE | `/network/routers/{id}` → `204` / `409` (masih dipetakan) | `network.routers.manage` |
| POST | `/network/routers/{id}/test` → `200` / `502` | `network.routers.manage` |
| POST | `/network/routers/{id}/sync` → `200` / `502` | `network.mapping` (hanya baca dari router) |

Body router: `name`, `host` (IP/hostname tanpa http), `port`, `use_ssl`, `username`, `password`,
`timeout` (2–60 detik), `isolation_profile` (mis. `expired`; kosong = suspend dengan disable secret),
`location`, `notes`, `is_active`.

### Pemetaan PPPoE

| Method | Endpoint | Permission |
|---|---|---|
| GET | `/network/mappings?state=&router_id=&status=&search=` | `network.view` |
| PUT | `/services/{id}/network-mapping` | `network.mapping` — body `network_router_id`, `pppoe_username`, `notes`; secret dicek langsung ke router (422 bila tidak ada / sudah dipakai) |
| DELETE | `/services/{id}/network-mapping` | `network.mapping` (secret di router tidak diubah) |
| GET | `/network/mapping-suggestions?router_id=&min_score=` | `network.mapping` — saran pasangan layanan ↔ secret berdasarkan kemiripan nama |
| POST | `/network/mapping-suggestions` | `network.mapping` — petakan pasangan yang dikonfirmasi admin |

`state`: `mapped`, `unmapped`, `missing`, `online`, `offline`, `isolated`.

**Saran pasangan (migrasi awal).** `GET /network/mapping-suggestions` membandingkan layanan yang belum dipetakan
(aktif / suspend / pending, bukan dedicated/mitra) dengan secret yang belum dipakai pada sinkron terakhir tiap router.
Router tidak dihubungi. Nama secret tidak harus sama persis; skornya 0–100. `min_score` 40–100, bawaan 55.

```json
{
  "data": [{
    "service": {"id": 12, "service_number": "SVC000012", "status": "active", "package": "Paket 20 Mbps",
                "customer": {"id": 9, "customer_code": "CUS000009", "name": "Budi Santoso", "alias": null}},
    "router": {"id": 1, "name": "POP-Dlimas"},
    "secret": {"name": "budi.santoso-dlm", "profile": "20M", "disabled": false},
    "score": 92, "reason": "kata nama cocok", "ambiguous": false, "preselected": true,
    "alternatives": [{"router_id": 1, "name": "budi", "score": 75}]
  }],
  "meta": {"services_count": 340, "secrets_count": 352, "synced_at": {"1": "2026-12-20T09:15:00+07:00"},
           "min_score": 55, "high_score": 85, "max_per_submit": 100}
}
```

- `reason`: `kode cocok`, `nama sama`, `kata nama cocok`, `ejaan mirip`, `nama termuat`.
- `ambiguous` true bila ada secret lain dengan skor selisih < 5; tampilkan `alternatives` agar admin memilih.
- `preselected` = `score ≥ high_score` dan tidak ambigu. Ini hanya saran centang; jangan memetakan tanpa konfirmasi.
- Satu secret hanya disarankan ke satu layanan.

`POST /network/mapping-suggestions` body `{"pairs": [{"service_id": 12, "router_id": 1, "pppoe_username": "budi.santoso-dlm", "score": 92}]}`
(1–100 pasangan, `service_id` tidak boleh ganda). Tiap pasangan lewat pemetaan biasa (secret dicek ke router, audit).
Yang gagal dilewati. Respons `200`:
`{"data": {"mapped_count": 1, "mapped_service_ids": [12], "failed": [{"service_id": 13, "pppoe_username": "x", "message": "..."}]}}`.

### Tindakan suspend / restore

Alur: `pending_approval` → `approved` (antri) → `running` → `succeeded` | `failed`, atau `cancelled`.
Satu layanan hanya punya satu tindakan terbuka; permintaan ganda mengembalikan tindakan yang sama (`200`).

| Method | Endpoint | Permission |
|---|---|---|
| GET | `/network/actions?status=&type=&router_id=&search=` | `network.view` |
| GET | `/network/actions/{id}` | `network.view` — termasuk `logs`, `before_state`, `after_state` |
| POST | `/network/actions` → `201` (baru) / `200` (sudah ada) / `422` | `network.actions.request` — body `customer_service_id`, `type` (`suspend`/`restore`), `reason`, `auto_approve` (hanya berlaku bila user punya `network.actions.approve`) |
| POST | `/network/actions/{id}/approve` → `200` / `409` | `network.actions.approve` |
| POST | `/network/actions/{id}/cancel` → `200` / `409` | `network.actions.approve` — body `reason` |
| POST | `/network/actions/{id}/retry` → `200` / `409` | `network.actions.approve` — hanya tindakan `failed`, membuat tindakan baru |
| GET | `/network/restore-candidates` | `network.actions.request` — layanan suspend + `eligible`, `outstanding` |
| POST | `/network/restore-review` | `network.actions.request` — body `service_ids[]`, `reason` (wajib untuk yang belum `eligible`) |

Eksekusi berjalan di antrian (`network`): setelah `approve`, status `approved` lalu berubah sendiri.
Frontend cukup polling `GET /network/actions/{id}` (mis. tiap 5 detik) sampai `succeeded`/`failed`/`cancelled`.
Suspend dari **Review Suspend** web & arsip customer juga membuat tindakan ini (`source`:
`suspension_review`, `restore_review`, `archive`, `manual`, `retry`).

### Monitoring client & router (hanya baca)

Untuk web monitoring / bot Telegram. Permission `network.monitoring.view` **atau** `network.view`.
X-API-Key bawaan (`*.view`) otomatis mendapatkannya; untuk key khusus monitoring set
`BILLING_API_PERMISSIONS=network.monitoring.view`. Data diperbarui oleh `network:health` (tiap 2 menit);
API ini hanya membaca database, tidak menghubungi router. Tidak ada No. HP, NIK, alamat, atau kredensial router.

| Method | Path | Isi |
|---|---|---|
| GET | `/network/monitoring/summary` | Jumlah client per status, router online/offline, `outages` (router down & dugaan gangguan massal yang masih terbuka), `stale` (data > 15 menit), `last_checked_at`, `down_grace_minutes` |
| GET | `/network/monitoring/routers` | Per router: `status`, `last_seen_at`, `last_checked_at`, `down_since`, `clients{total,online,down,reconnecting,never_online,unknown}` |
| GET | `/network/monitoring/groups?by=village\|router` | Ringkasan per desa (nama desa disamakan tanpa beda huruf/spasi; `key` "" = tanpa desa) atau per router, `down_percent`, `outage_since` |
| GET | `/network/monitoring/clients` | Daftar client PPPoE **dan** dedicated/mitra. Filter: `state` (default `down`; `online`, `reconnecting`, `never_online`, `unknown`, `not_monitored`, `monitored`, `all`), `type` (`pppoe` \| `dedicated`), `priority` (`high` \| `normal`), `router_id`, `village` (`-` = tanpa desa), `search` (termasuk IP), `per_page` (≤ 500), `page`. Urutan: status, lalu `priority: high` lebih dulu |
| GET | `/network/monitoring/events` | Riwayat gangguan `kind` = `client` \| `router` \| `area`, filter `since` (ISO 8601, berdasarkan `updated_at`), `open=1`, `priority` (`high` = gangguan client dedicated/mitra), `limit` (≤ 500). `meta.next_since` dipakai untuk polling berikutnya |
| PUT | `/services/{id}/ip-monitoring` | **`network.mapping`**. Atur monitoring IP layanan dedicated/mitra: `ip_address` (kosong = berhenti dipantau), `monitor_method` `icmp` (bawaan) \| `tcp`, `monitor_port` (wajib untuk `tcp`), `notes`. Langsung dicek sekali; balasan berisi `state` dan `check{ok,latency_ms,loss_percent,error}`. 422 bila layanan bukan dedicated/mitra |

**Prioritas tiket (`priority`)** — untuk web teknisi:

| Field | Nilai | Arti |
|---|---|---|
| `type` (client) | `pppoe` | Client PPPoE broadband (dari `/ppp/active` router) |
| | `dedicated` | Layanan dedicated / mitra, dipantau lewat ping ICMP / TCP connect dari server billing (`network:ping-dedicated`, tiap menit) |
| `priority` (client & event) | `high` | Layanan dedicated / mitra → jadikan **tiket prioritas tinggi** |
| | `normal` | Layanan biasa; event `router` / `area` juga `normal` (notifikasi web-nya sendiri tetap prioritas tinggi) |

Client dedicated menambah field `ip_address`, `monitor_method`, `monitor_port`, `latency_ms` (rata-rata, hanya saat online), `loss_percent`, `checked_at`; `router`/`pppoe_username` bernilai null. Client PPPoE mengisi field itu null, kecuali `checked_at` (= cek router terakhir). Event client dedicated: `type: "dedicated"`, `group_type: "dedicated"`, `details{priority, service_number, ip_address, method, port, village, error}`, `pppoe_username` null. `summary` menambah `dedicated{monitored, online, down, reconnecting, never_online, unknown, not_monitored}` dan `dedicated_down_grace_minutes`. Dedicated **tidak** ikut deteksi gangguan area dan **tidak** dikirim ke Telegram / notifikasi per pelanggan.

Status client (`state`):

| state | Arti |
|---|---|
| `online` | Ada di `/ppp/active` (interface `<pppoe-NAMA>` running) |
| `reconnecting` | Terputus kurang dari `NETWORK_CLIENT_DOWN_GRACE_MINUTES` (default 5); dedicated: IP tidak merespons < `DEDICATED_DOWN_GRACE_MINUTES` (default 3) |
| `down` | Terputus ≥ masa tenggang |
| `never_online` | Belum pernah terlihat online sejak dipantau |
| `unknown` | Router-nya tidak merespons / nonaktif. Dedicated: belum pernah dicek atau hasil cek > `DEDICATED_STALE_MINUTES` (10) menit (scheduler mati) |
| `not_monitored` | Layanan bukan aktif (suspend, pending, putus), pelanggan terarsip, atau secret hilang / disabled / profil isolir |

Contoh `GET /network/monitoring/clients?state=down`:

```json
{
  "data": [{
    "service_id": 12, "service_number": "SVC000012",
    "customer": {"id": 7, "code": "CUS000007", "name": "Sinta", "alias": null},
    "village": "Dlimas", "router": {"id": 1, "name": "Home"},
    "type": "pppoe", "priority": "normal", "package_name": "Paket 20 Mbps",
    "pppoe_username": "dlm14-sinta", "state": "down", "state_label": "Down",
    "ppp_address": null, "ppp_uptime": null,
    "ip_address": null, "monitor_method": null, "monitor_port": null,
    "latency_ms": null, "loss_percent": null, "checked_at": "2026-12-06T02:30:00.000000Z",
    "last_seen_at": "2026-12-06T02:10:00.000000Z",
    "down_since": "2026-12-06T02:12:00.000000Z", "down_minutes": 18
  }],
  "meta": {"total": 1, "page": 1, "per_page": 100, "last_page": 1, "state": "down", "type": null, "priority": null, "stale": false}
}
```

Contoh client dedicated (`?type=dedicated&state=monitored`):

```json
{
  "type": "dedicated", "priority": "high",
  "service_id": 31, "service_number": "SVC000031", "package_name": "Dedicated 200 Mbps",
  "customer": {"id": 20, "code": "SKY-0020", "name": "PT Contoh", "alias": null},
  "village": "Sukamaju", "router": {"id": null, "name": null}, "pppoe_username": null,
  "state": "down", "state_label": "Down",
  "ip_address": "103.10.20.30", "monitor_method": "icmp", "monitor_port": null,
  "latency_ms": null, "loss_percent": 100, "checked_at": "2026-12-08T03:04:00.000000Z",
  "last_seen_at": "2026-12-08T03:00:00.000000Z", "down_since": "2026-12-08T03:01:00.000000Z", "down_minutes": 3
}
```

### Layanan dedicated & mitra (harga kesepakatan)

- Jenis layanan ditentukan katalog paket: `service_catalogs.service_type` = `broadband` \| `dedicated` (bisa dipilih di form katalog) \| `mitra` (katalog sistem, lihat **Mitra reseller** di bawah). Customer API (`GET /customers/{id}`) menambah pada setiap layanan: `service_type`, `price_breakdown` (dedicated/mitra), `bandwidth{download_mbps, upload_mbps}`, `cashback{amount, payout_day}` (mitra).
- `price_breakdown` = `{base_price, components:[{key, name, type: percent|fixed, value, basis: base|subtotal|<key>, amount}], total, bandwidth_down, bandwidth_up}`. `total` = `monthly_price` yang ditagih. Tanpa PPN.
- Tagihan (`GET /billings`, `/billings/{id}`) menambah `price_breakdown` (rincian harga bulanan saat tagihan dibuat; null untuk layanan biasa).
- Ubah paket (`POST /services/{id}/package-changes[/preview]`) untuk paket dedicated (mitra ditolak, ubah lewat `/mitras/{id}`): kirim `base_price` (wajib), `price_components` (opsional; bawaan = komponen layanan saat ini), `bandwidth_down`, `bandwidth_up`. Riwayat (`GET .../package-changes`) menambah `from_speed`, `to_speed`, `from_breakdown`, `to_breakdown`; preview menambah `to_breakdown`.

### Mitra reseller (menu sendiri, invoice per mitra per bulan)

Permission `mitras.view` (baca) dan `mitras.manage` (daftar, ubah, buat / ubah invoice). Semua mitra memakai **satu paket sistem "Mitra Reseller"** (dibuat otomatis, tidak tampil di katalog / paket / daftar layanan / landing). Mitra **tidak ikut generate tagihan bulanan**, prorata, tagihan awal, atau Review Suspend. Tiap bulan admin mengirim **harga pokok** (total penjualan mitra bulan itu); invoice = pokok + komponen tarif mitra (bawaan biaya admin % dan BHP USO % dari harga pokok; tanpa PPN). Invoice mitra adalah `billings` biasa (dibayar lewat alur pembayaran yang sama, `price_breakdown` terisi) dan muncul di `/billings`.

| Method | Path | Isi |
|---|---|---|
| GET | `/mitras` | Filter `search`, `status`. `meta.summary{active, unpaid_invoices, unpaid_total, cashback_pending}` |
| GET | `/mitras/{id}` | Detail + `invoices[]` (12 terbaru), `bandwidth_history[{id, effective_date, bandwidth_down, bandwidth_up, price_per_mbps, notes, editable}]`, `invoiced_until` (akhir bulan terakhir ber-invoice aktif), `next_month{period, confirmed, lines[]}` (tagihan internet bulan berikutnya bila bandwidth tidak diubah) |
| POST | `/mitras` | Data mitra diisi langsung (bukan pelanggan SKYTAMA): `name` (wajib), `pic?`, `phone?`, `email?`, `address?`; `bandwidth_down` (wajib, Mbps), `bandwidth_up?` (bawaan = download), `price_components?` (bawaan = tarif Konfigurasi), `price_per_mbps?` (harga internet per Mbps per bulan; bawaan = Konfigurasi `mitra_price_per_mbps`), `cashback_payout_day?` (1–28), `activation_date?` (juga tanggal riwayat bandwidth pertama), `notes?` → 201 |
| PUT | `/mitras/{id}` | `name`, `pic?`, `phone?`, `email?`, `address?`, `bandwidth_down`, `bandwidth_up?`, `price_per_mbps?` (kosong = tetap), `effective_date?` (tanggal berlaku perubahan bandwidth / harga per Mbps, bawaan hari ini), `bandwidth_notes?`, `price_components?`, `cashback_payout_day?`, `status?` (`active` \| `suspended` \| `terminated`), `notes?`. Tarif baru hanya untuk invoice berikutnya; perubahan bandwidth / harga per Mbps dicatat di `bandwidth_history` |
| POST | `/mitras/{id}/invoices/preview` | `base_price` (pokok tagihan), `period?` (`YYYY-MM`, bawaan bulan ini), `sla_downtime_hours?` (bawaan 0) → `{invoice{base_price, components[], fees_total, total}, internet{lines[{description, from, to, days, bandwidth_down, price_per_mbps, amount}], prorate_days, internet_subtotal, sla{downtime_hours, billed_days, deduction}, base_price, components[], fees_total, total}, cashback{invoice_total, internet_total, amount}, period, suggested_downtime_hours}` tanpa menyimpan |
| POST | `/mitras/{id}/invoices` | **Bayar di akhir**: `period` (`YYYY-MM`) = bulan **pemakaian** yang sudah selesai (bulan berjalan → 422); invoice masuk periode tagihan bulan berikutnya (`billing_period` di respons & tiap invoice). `base_price` (pokok tagihan, > 0), `sla_downtime_hours?` (0–744, bawaan 0), `due_date?`, `notes?` → 201 bentuk invoice di bawah. **Satu tagihan** per mitra per bulan pemakaian (422 bila sudah ada; yang dibatalkan dipakai lagi) |
| POST | `/mitras/{id}/bandwidth` | Upgrade / downgrade / ganti harga mulai tanggal: `effective_date`, `bandwidth_down`, `bandwidth_up?`, `price_per_mbps`, `notes?` → 201. Tanggal di bulan yang sudah ber-invoice atau sudah ada baris → 422 |
| POST | `/mitras/{id}/bandwidth/carry-over` | Pakai hitungan sebelumnya: salin bandwidth & harga per Mbps terakhir ke tanggal 1 bulan berikutnya yang belum ber-invoice → 201 |
| PUT | `/mitras/{id}/bandwidth/{change}` | Perbaiki baris riwayat (field sama dengan POST). Tanggal lama / baru di bulan yang sudah ber-invoice → 422 (take down invoice dulu) |
| DELETE | `/mitras/{id}/bandwidth/{change}` | Hapus baris riwayat (minimal satu baris tersisa; bulan ber-invoice → 422) |
| POST | `/mitras/{id}/invoices/{billing}/take-down` | `reason` (5–500). Ajukan pembatalan invoice mitra bulan itu; ditolak bila ada pembayaran / alokasi saldo / sudah ada permintaan menunggu. Butuh token pengguna (bukan API key). Pengaju yang memegang `mitras.invoices.takedown` → langsung dijalankan → 201 `{id, period, invoice_numbers, total_amount, reason, status, status_label, requested_by, decided_by, decided_at, decision_note}` |
| GET | `/mitras/take-downs` | `status?` (`pending` bawaan \| `approved` \| `rejected`) (perm `mitras.view`) |
| POST | `/mitras/take-downs/{id}/approve` | `decision_note?`. Perm `mitras.invoices.takedown` (superadmin / owner). Dicek ulang belum dibayar → invoice bulan itu `cancelled`, bisa dibuat ulang |
| POST | `/mitras/take-downs/{id}/reject` | `decision_note?`. Perm `mitras.invoices.takedown` |
| PUT | `/mitras/{id}/invoices/{billing}` | `base_price` (> 0), `sla_downtime_hours?` (kosong = angka sebelumnya), `due_date?`, `notes?` — tagihan, rincian internet & cashback dihitung ulang selama belum ada pembayaran (422 bila sudah) |

| GET | `/mitra/me` | **Untuk token Gudang akun ber-role `mitra`** (tanpa permission): data mitranya sendiri + `invoices[]` + `revenue_shares[]{number, invoice_number, amount, payout_date, status, status_label, paid_at}`. 403 bila bukan akun mitra, 404 bila belum ditautkan admin. Akun mitra mendapat 403 di endpoint lain |
| GET | `/mitra/me/dashboard` | Akun mitra. `{mitra{code, name, status}, bandwidth, connection{state, ip_address}, unpaid{count, outstanding, overdue_count, next_due_date, invoices[{id, invoice_number, period, due_date, overdue, total_amount, outstanding, confirmation_pending}]}, cashback{pending_total, paid_this_year}, bank_accounts[], recent_confirmations[], recent_comments[{id, user{id, name}, body, deleted, created_at, invoice_number, billing_id}]}` |
| GET | `/mitra/me/bank-accounts` | Akun mitra. `{bank_accounts[{id, bank, account_number, account_name, label}], sender_banks[{code, name}], destination_required}`: rekening tujuan SKYTAMA dan kode bank asal untuk form bayar |
| GET | `/mitra/me/invoices/{billing}` | Akun mitra, invoice miliknya (lain → 404). Bentuk invoice + `overdue`, `payments[{id, payment_date, amount, method, method_label, reference_number, sender_bank, sender_bank_label, sender_account_number, sender_account_name, transfer_date, destination_account{id, bank, account_number, account_name}}]`, `payment_confirmations[]`, `comments[]` |
| POST | `/mitra/me/invoices/{billing}/payment-confirmations` | Akun mitra, **multipart**. Konfirmasi pembayaran manual: `amount` (≤ sisa), `transfer_date` (≤ hari ini, ≤ 1 tahun lalu), `sender_bank` (kode bank asal, `OTHER` + `sender_bank_name`), `sender_account_name`, `sender_account_number?`, `destination_account_id` (rekening SKYTAMA aktif; wajib bila ada rekening aktif), `reference_number?`, `notes?`, `proof` (jpg/png/webp/pdf ≤ 5 MB) → 201 bentuk konfirmasi. Invoice harus `unpaid`; satu konfirmasi `pending` per invoice (422) |
| POST | `/mitra/me/payment-confirmations/{id}/cancel` | Akun mitra: batalkan konfirmasinya sendiri selama `pending` |
| GET | `/mitra/me/payment-confirmations/{id}/proof` | Akun mitra: file bukti transfer miliknya |
| POST | `/mitra/me/invoices/{billing}/comments` | Akun mitra: `body` (diskusi tagihan: tanya / negosiasi) → 201 `{id, user{id, name}, body, deleted, created_at}`. Pengelola mitra (`mitras.manage`) diberi tahu lewat Notification Center |
| GET | `/mitras/payment-confirmations` | `status?` (`pending` bawaan \| `approved` \| `rejected` \| `cancelled` \| `voided` = pembayarannya dibatalkan admin), perm `mitras.view`. Bentuk konfirmasi + `mitra{service_id, name}`, `outstanding`, `submitted_by`, `decided_by` |
| GET | `/mitras/payment-confirmations/{id}/proof` | perm `mitras.view`: file bukti transfer |
| POST | `/mitras/payment-confirmations/{id}/approve` | `decision_note?`. Perm `mitras.view` + `payments.create`, token pengguna. Dicatat sebagai pembayaran **transfer** (tanggal bayar = tanggal transfer, bank asal, rekening asal, rekening tujuan, referensi) → invoice lunas bila menutup sisa → revenue share. Sudah diputuskan / invoice sudah lunas / batal → 422 |
| POST | `/mitras/payment-confirmations/{id}/reject` | `decision_note` (wajib, dikirim ke mitra). Perm sama dengan approve |
| GET | `/mitras/{id}/invoices/{billing}/comments` | perm `mitras.view`: diskusi invoice mitra |
| POST | `/mitras/{id}/invoices/{billing}/comments` | `body`. perm `mitras.view` + hak melihat tagihan (`billings.view`); mitra diberi tahu |

Bentuk konfirmasi pembayaran: `{id, billing_id, invoice_number, amount, transfer_date, sender_bank, sender_bank_name, sender_bank_label, sender_account_number, sender_account_name, destination_account{id, bank, account_number, account_name}, reference_number, notes, proof_url, status (pending \| approved \| rejected \| cancelled), status_label, decision_note, decided_at, payment_id, created_at}`.

`POST`/`PUT /mitras` juga menerima `mitra_user_id` (id user **lokal** Billing dari akun Gudang ber-role `mitra`, satu akun satu mitra; akun lain → 422). Akun mitra yang belum pernah login baru ada di Billing setelah admin membuka form Mitra Reseller / Akses User di web (sinkron dari Gudang `get-user-mitra`). Setelah tertaut, akun **terkunci** (`email` kontak tetap bebas diubah): `PUT` tanpa `mitra_user_id` = tetap, dengan akun berbeda → 422.

Bentuk mitra: `{id, service_number, status, mitra{id, code (MTR00001), name, pic, phone, email, address, user_id}, bandwidth{down, up, label}, price_per_mbps, bandwidth_history[{effective_date, bandwidth_down, bandwidth_up, price_per_mbps, notes}], price_components[], cashback{payout_day}, ip_monitoring{ip_address, method, state, priority: "high"}, unpaid_invoices, unpaid_total, activation_date, notes}`. Bentuk invoice: `{id, invoice_number, period (bulan pemakaian), billing_period, status, base_price, rows[{description, note, amount}] (invoice 1: pokok + admin + BHP USO), total_amount, internet{rows[], total} (invoice 2: rincian tagihan internet, informasi), cashback, price_breakdown, paid_amount, outstanding, due_date, paid_at}`. `{id}` = id layanan mitra; id layanan non-mitra → 404. Mitra disimpan sebagai baris `customers` dengan `is_mitra = true` (agar invoice & pembayaran berjalan) dan **tidak** muncul di `GET /customers`.

**Satu tagihan per bulan pemakaian + rincian internet (informasi):**

1. **Tagihan ke mitra** (invoice 1, yang dibayar, `total_amount`): pokok tagihan (tanpa prorata) + biaya admin & BHP USO (komponen tarif mitra, persen dari pokok).
2. **Rincian tagihan internet** (invoice 2, hanya informasi, `price_breakdown.internet`, tidak masuk piutang): satu baris per bandwidth yang berlaku (riwayat per tanggal berlaku), `Mbps × harga/Mbps × hari / mitra_prorate_days` (bawaan 30, dibulatkan rupiah), dikurangi potongan SLA (`subtotal × jam gangguan / (hari ditagih × 24)`), ditambah biaya admin & BHP USO yang sama.

Contoh pengguna (pemakaian November, admin 11% + BHP USO 1,75% + admin 3%): pokok 10.000.000 + 1.575.000 → **tagihan 11.575.000**; rincian internet 200 Mbps tgl 1–2 = 280.000 + 350 Mbps tgl 3–30 = 6.860.000 + 1.575.000 → **8.715.000**; **cashback 2.860.000**.

**Cashback** = tagihan − rincian internet, minimal 0 (= pokok − biaya internet setelah SLA), disimpan di `price_breakdown.cashback`.

### Revenue share mitra (cashback, terpisah dari invoice)

Permission `revenue-shares.view` (baca) dan `revenue-shares.manage` (ubah, cairkan, batalkan). Dibuat otomatis saat invoice mitra bulan itu lunas, bila cashback (`price_breakdown.cashback.amount`) > 0; `billing_id` = invoice itu. Batal lunas → revenue share yang belum cair batal; tidak mengurangi tagihan.

| Method | Path | Isi |
|---|---|---|
| GET | `/revenue-shares` | Filter `status` (`pending` \| `due` = menunggu & tanggal cair sudah tiba \| `paid` \| `cancelled`), `customer_id`, `search`, `payout_from`, `payout_to`, `per_page` (≤ 200). `meta.summary{pending_amount, pending_count, due_amount, due_count, paid_amount}` |
| GET | `/revenue-shares/{id}` | Detail |
| PUT | `/revenue-shares/{id}` | `amount`, `payout_date`, `notes` (hanya status `pending`) |
| POST | `/revenue-shares/{id}/pay` | `payout_method` (`transfer` \| `cash` \| `deposit` \| `other`), `paid_at?`, `payout_reference?`, `notes?` |
| POST | `/revenue-shares/{id}/cancel` | `reason?` |

Bentuk data: `{id, number, status, status_label, customer{id,name}, service{id,service_number}, billing{id,invoice_number,total,period_start,period_end}, amount, payout_date, is_due, paid_at, payout_method, payout_reference, notes, created_at}`. Bila tagihan kembali belum lunas, revenue share yang belum cair otomatis `cancelled` (aktif lagi bila lunas kembali).

---

## 11. Keuangan: Prorata, Deposit, Kompensasi, Target Penagihan

### Aturan nominal (berlaku di web & API)

- **Siklus layanan** mengikuti tanggal tagihan, bukan bulan kalender: tagihan periode November
  (jatuh tempo 5 Nov) dibayar **di muka** untuk 5 Nov – 4 Des. Pembagi prorata = jumlah hari
  aktual siklus (Februari & kabisat otomatis).
- **Prorata** (konfigurasi `prorate_enabled`, default nonaktif): hari dihitung inklusif dan
  dibulatkan ke rupiah penuh. Contoh aktif 29 Okt, tanggal tagihan 5, harga 150.000 →
  29 Okt – 4 Nov = 7 dari 31 hari = **Rp33.871**.
- **Aturan bayar layanan** (`billing_term`, jatuh tempo sama di tanggal tagih):
  `prepaid` = bayar di awal (**default**): tagihan 5 Nov untuk 5 Nov – 4 Des.
  `postpaid` = bayar di akhir (aturan lama): tagihan 5 Des untuk pemakaian 5 Nov – 4 Des; pemakaian
  pertama (aktif 29 Okt) ditagih 5 Nov untuk 29 Okt – 4 Nov. Bayar di akhir selalu dihitung per hari
  pemakaian (tidak tergantung `prorate_enabled`), tanpa tagihan awal. Aturan bayar tidak bisa diubah
  setelah layanan punya tagihan.
- **Suspend** tanggal S — bayar di awal (bila prorata aktif): tagihan siklus berjalan dipotong menjadi
  hari aktif s/d S−1, kelebihan bayar menjadi saldo dan dipakai saat restore. Bayar di akhir:
  **tagihan akhir** (`billing_type: final`) pemakaian awal siklus s/d S−1 langsung terbit, jatuh tempo
  hari itu. **Restore** tanggal R menagih R s/d akhir siklus (bayar di akhir: di tagihan tanggal tagih
  berikutnya / ditambahkan ke tagihan akhir siklus itu).
- **Putus** tanggal T (selalu): bayar di awal → tagihan dipotong s/d T−1 dan hari yang sudah dibayar
  tetapi tidak terpakai menjadi saldo; bayar di akhir → tagihan akhir pemakaian s/d T−1. Lalu saldo
  melunasi tagihan yang belum lunas, dan **sisa saldo masuk antrian refund** (`pending`) yang dibayar
  admin (tercatat sebagai refund deposit = kas keluar). Mengaktifkan kembali layanan membatalkan
  refund yang belum dibayar.
- **Deposit** yang dialokasikan ke tagihan dicatat sebagai pembayaran bermetode `deposit`
  (`is_from_deposit: true`). Bukan uang masuk baru dan **tidak dihitung target penagihan**.
- **Kompensasi** hanya memotong tagihan setelah disetujui. Potongan masuk ke `discount`.
- Rincian perhitungan tersimpan di tagihan (`prorate`) dan di layanan (`first_billing_snapshot`),
  sehingga perubahan konfigurasi tidak mengubah tagihan lama.

### Field baru di Objek Billing & Pembayaran

| Field | Keterangan |
|---|---|
| `billing_type` | `regular` \| `prorate` (aktivasi) \| `restore` (setelah suspend) \| `final` (tagihan akhir bayar di akhir) \| `opening` (saldo awal migrasi, lihat 11e) |
| `billing_term` | `prepaid` (bayar di awal) \| `postpaid` (bayar di akhir: `period_start`–`period_end` = masa pemakaian) |
| `period_start`, `period_end` | Masa layanan yang ditagih (null pada tagihan lama) |
| `period_days`, `billed_days` | Hari siklus & hari yang ditagih |
| `is_prorated` | `true` bila `billed_days < period_days` |
| `prorate` | Snapshot: `segments` [[mulai, akhir]], `amount`, `reason`, `rule`, `history` |
| `subscription_amount` | Harga langganan setelah prorata (= `monthly_price` untuk tagihan lama) |
| `compensations` | (detail) potongan kompensasi: `compensation_number`, `method`, `amount` |
| `payments[].is_from_deposit` | `true` = dibayar dari saldo deposit |

`total_amount = subscription_amount + installation_fee + tax − discount`.
Payment bermetode `deposit` dengan nominal **negatif** = kelebihan bayar yang dipindah ke saldo.

`POST /billings/{id}/payments` menerima `excess_to_deposit: true` (tidak untuk API key): nominal boleh
melebihi sisa tagihan. Kelebihannya **melunasi tagihan lain customer yang belum lunas dulu** (jatuh
tempo terlama; tiap tagihan mendapat baris pembayaran & bukti bayar sendiri dengan metode/referensi
yang sama), baru sisanya menjadi deposit. Sisa untuk deposit butuh `deposits.create` (tanpa izin →
`422`, tidak ada yang tersimpan). Respons berisi `data.excess`: `other_billings`
[`invoice_number`, `amount`, `paid_off`], `deposit_number`, `deposit_amount`. Kelebihan dari Duitku
mengikuti aturan yang sama.

### Deposit / saldo pelanggan

| Endpoint | Permission | Keterangan |
|---|---|---|
| `GET /deposits` | `deposits.view` | Filter: `search`, `customer_id`, `source`, `available_only`, `start_date`, `end_date`, `per_page` |
| `POST /deposits` | `deposits.create` | `201`; `200` bila `idempotency_key` sudah dipakai |
| `GET /deposits/{id}` | `deposits.view` | Beserta `allocations` & `refunds` |
| `POST /deposits/{id}/refund` | `deposits.refund` | Hanya dari sisa saldo deposit itu |
| `POST /billings/{id}/allocate-deposit` | `deposits.allocate` | `amount` opsional (kosong = sebanyak mungkin); `422` bila saldo kosong |
| `GET /customers/{id}/balance` | `deposits.view` | Saldo total, umum, per layanan + riwayat |
| `POST /customers/{id}/deposit-topup` | `deposits.create` + `payments.online` | Link Duitku isi saldo → `201` objek transaksi online (`purpose: deposit`, `payment_url`) |

**Isi saldo lewat Duitku**: body `amount` (bilangan bulat, 10.000 – 100.000.000) dan
`customer_service_id` opsional. Kirim `payment_url` ke pelanggan. Setelah callback / cek status
sukses, saldo bertambah sebagai deposit `source: online` (sekali saja walau callback diulang),
uang masuk dihitung di tanggal bayar, dan dipakai otomatis untuk tagihan berikutnya.
Duitku tidak aktif → `422`; Duitku menolak / tidak terhubung → `502`.

`POST /deposits`:

| Field | Aturan |
|---|---|
| `customer_id` | **wajib** |
| `amount` | **wajib**, ≥ 1 |
| `received_date` | **wajib**, tidak di masa depan |
| `payment_method` | **wajib**: `cash` \| `transfer` \| `qris` \| `other` |
| `customer_service_id` | opsional: saldo hanya untuk layanan ini |
| `reference_number`, `notes` | opsional |
| `destination_account_id` | rekening perusahaan penerima; **wajib bila** `payment_method = transfer` dan ada rekening aktif. Diabaikan untuk metode lain |
| `idempotency_key` | opsional, maks 64: kirim ulang dengan kunci sama tidak membuat deposit ganda |

`POST /deposits/{id}/refund`: `amount` (wajib), `refund_date` (wajib), `reason` (wajib),
`payment_method`, `reference_number`.

Objek deposit: `deposit_number` (`DEPyymm000001`), `amount`, `allocated_amount`, `refunded_amount`,
`remaining_amount`, `source` (`manual` \| `first_billing` \| `online` \| `overpayment` \| `adjustment`),
`is_cash` (`false` = kelebihan dari penyesuaian tagihan, bukan uang masuk), `received_date`,
`destination_account` (rekening tujuan transfer, atau null), dll.

**Syarat tanpa tunggakan**: deposit baru (`POST /deposits`, isi saldo Duitku, pembayaran di muka
saat layanan dibuat) ditolak `422` selama customer masih punya tagihan belum lunas. Uang pelanggan
bertunggakan dicatat sebagai pembayaran tagihan dengan `excess_to_deposit: true`; kelebihannya
melunasi tagihan lain, baru sisanya deposit. Bila tunggakan baru muncul setelah link isi saldo dibuat,
uang yang masuk tetap dicatat sebagai pembayaran tagihan itu, sisanya deposit (`needs_review`).

Saldo dialokasikan **otomatis** saat tagihan dibuat (generate, prorata, restore): deposit khusus
layanan itu dulu, lalu deposit umum, dari yang paling lama diterima.

### Kompensasi

| Endpoint | Permission |
|---|---|
| `GET /compensations` (`meta.summary` = total untuk filter yang sama) | `compensations.view` |
| `POST /compensations/preview` (hitung tanpa menyimpan) | `compensations.create` |
| `POST /compensations` → `201`, array | `compensations.create` |
| `GET /compensations/{id}` | `compensations.view` |
| `POST /compensations/{id}/approve` (harus user, bukan API key) | `compensations.approve` |
| `POST /compensations/{id}/cancel` (`reason` wajib; bila sudah memotong tagihan lunas harus user dengan `compensations.cancel-paid`, selain itu `409`) | `compensations.approve` |

Body pengajuan: `customer_service_id`, `method` (`downtime` \| `percentage`), `reason`, lalu
- downtime: `downtime_start`, `downtime_end` (tidak di masa depan). Nominal = harga × menit
  gangguan ÷ menit siklus. Gangguan lintas siklus **dipecah** menjadi beberapa kompensasi.
- percentage: `percentage` (0–100), `billing_period_id`. Nominal = harga × persen.

Ditolak (`422`): downtime tumpang tindih dengan kompensasi aktif layanan yang sama; kompensasi
persentase kedua di periode yang sama. Status: `pending` → `approved` → `applied` | `cancelled`.
Disetujui → memotong tagihan periode itu bila belum lunas; sisanya / bila sudah lunas → tagihan
berikutnya. Pembatalan `409` bila potongannya sudah dipakai di tagihan lunas.

### Target penagihan

| Endpoint | Permission |
|---|---|
| `GET /collection-targets?billing_period_id=` | `collection-target.view` |
| `PUT /collection-targets/defaults` (`target_1`, `target_2`) | `collection-target.manage` |
| `PUT /collection-targets/periods/{billingPeriodId}` | `collection-target.manage` |

Seperti target pendapatan, untuk bulan kalender periode (`month_start` – `month_end`):

- **Target** `target_base` = `total_amount` (tagihan semua layanan di periode itu, `service_count`)
  − `deposit_paid` (bagian yang sudah dibayar dari deposit). Tunggakan lama tidak menambah target.
- **Pencapaian** `collected` = `settled_current` (tagihan periode ini yang **lunas** di bulan ini)
  + `settled_arrears` (tagihan periode lain/tunggakan yang lunas di bulan ini) + `deposits_received`
  − `refunds`. Tagihan dihitung sebesar pembayaran non-deposit-nya, pada bulan pembayaran terakhirnya;
  yang baru dibayar sebagian belum dihitung.
- `percentage` bisa > 100. `outstanding` = kekurangan terhadap target (min. 0).
- `target_1` / `target_2`: `percentage`, `required_amount`, `achieved`, `shortfall`;
  `targets_source` (`period` = snapshot saat generate, `default` = nilai global).
Aturan: `0 < target_1 ≤ target_2 ≤ 100`.

### Pratinjau tagihan awal

`POST /first-billing/preview` (`services.create`): `activation_date`, `monthly_price`,
`billing_day` (opsional), `first_billing_policy` (`prorate_only` \| `prorate_next` \| `full_next`).
Respons `components.prorata` dan `components.next_month` beserta `total`. Saat layanan disimpan,
setiap komponen langsung menjadi tagihan di periode siklusnya (prorata + bulan berikutnya =
2 invoice). Tagihan bulan berikutnya memakai jatuh tempo normal dan tidak dibuat ulang saat
periodenya digenerate. Pembayaran awal melunasi semua tagihan tersebut.

### Refund pelanggan

| Endpoint | Permission | Keterangan |
|---|---|---|
| `GET /refunds` | `deposits.view` | filter `status` (`pending` \| `paid` \| `cancelled`), `search`; `meta.summary` (`pending_count`, `pending_amount`) |
| `POST /refunds/{id}/pay` | `deposits.refund` | `paid_date`, `payment_method` (`cash` \| `transfer` \| `qris` \| `other`), `reference_number`; diambil dari saldo customer (deposit terlama dulu) |
| `POST /refunds/{id}/cancel` | `deposits.refund` | `cancel_reason`; saldo tetap di akun customer |

Objek: `id`, `refund_number`, `customer_id`, `customer_service_id`, `amount`, `reason`, `status`,
`details` (`service_number`, `billing_term`, `terminated_date`, `paid_from[]`), `paid_date`,
`payment_method`, `reference_number`, `cancel_reason`. Bayar ditolak (`422`) bila saldo customer sudah
berkurang di bawah nominal refund.

### Layanan: 1 customer = 1 layanan & ubah paket

Satu customer hanya boleh punya **satu layanan**. Membuat layanan kedua ditolak (`422` pada
`customer_id`); kecepatan diganti lewat ubah paket, dan layanan yang diputus (`terminated`)
diaktifkan kembali (status → `active`, ditagih prorata sejak tanggal aktif kembali, nomor layanan &
riwayat tetap). Paket & harga layanan yang sudah berjalan tidak bisa diubah lewat form edit layanan.

| Arah | Syarat | Berlaku | Tagihan |
|---|---|---|---|
| `upgrade` (harga naik) | prorata aktif | tanggal efektif: hari ini atau mundur s/d awal siklus berjalan | siklus berjalan dihitung ulang: hari sebelum tanggal efektif harga lama, sesudahnya harga baru (`prorate_snapshot.pieces`); tagihan lunas → selisih jadi sisa tagihan; siklus berikutnya yang sudah terbit penuh harga baru |
| `upgrade` | prorata nonaktif | awal siklus berikutnya (dijadwalkan) | seperti downgrade |
| `downgrade` (harga turun) | – | awal siklus berikutnya (dijadwalkan) | siklus berjalan tetap harga lama (tanpa refund); tagihan siklus baru memakai harga baru walau digenerate sebelum tanggal efektif |
| `change` (harga sama) | – | hari ini | nominal tetap |

Syarat: layanan `active`, tidak ada jadwal lain yang menunggu, tagihan terdampak tidak di periode yang
sudah ditutup. Jadwal diterapkan ke layanan oleh `services:apply-package-changes` (harian 00:30 WIB).
Profile PPPoE di router tidak diubah otomatis.

| Endpoint | Permission | Keterangan |
|---|---|---|
| `GET /services/{id}/package-changes` | `services.view` | riwayat; `meta.scheduled_id` |
| `POST /services/{id}/package-changes/preview` | `services.change-package` | rencana tanpa menyimpan |
| `POST /services/{id}/package-changes` | `services.change-package` | `201` |
| `POST /package-changes/{id}/cancel` | `services.change-package` | batalkan jadwal; tagihan terbit dikembalikan ke harga lama |

Body: `service_package_id` (wajib, paket aktif), `monthly_price` (opsional, kosong = harga paket),
`effective_date` (opsional, hanya upgrade; default hari ini), `notes`. Pratinjau mengembalikan
`direction`, `immediate`, `effective_date`, `to_package`, `to_price`, dan `billings[]`
(`invoice_number`, `subscription_before`, `subscription_after`, `difference`, `pieces`).
Respons simpan: `id`, `direction`, `status` (`scheduled` \| `applied` \| `cancelled`),
`from_package`, `to_package`, `from_price`, `to_price`, `effective_date`, `billing_adjustments`.

---
## 11b. Portal Pelanggan (Phase 12)

API untuk aplikasi/portal **pelanggan**. Terpisah total dari API admin:

- Login pelanggan memakai **No. Pelanggan atau No. HP + password** dan menghasilkan **token portal**
  (`Authorization: Bearer <token>`, berlaku 30 hari). Token Gudang admin **tidak** berlaku di
  `/portal/*`, dan token portal **tidak** berlaku di API admin (`401`).
- Semua data dibatasi ke customer pemilik token. Tagihan/transaksi customer lain → `404`.
- Respons hanya berisi field yang aman untuk pelanggan (tanpa catatan internal, payload gateway,
  pembuat data, dsb.). Tagihan berstatus `cancelled` tidak ditampilkan.
- Nominal & status tagihan **tidak pernah** diterima dari request pelanggan.

### Akun: undangan admin & aktivasi mandiri

Akun portal tidak dibuat otomatis. Dua jalur:
1. Admin mengundang (`POST /customers/{id}/portal-invite`) → link aktivasi sekali pakai (24 jam)
   dikirim ke WhatsApp customer. Bila WhatsApp nonaktif, respons admin berisi `activation_url`
   untuk dikirim manual.
2. Pelanggan mengajukan aktivasi (`POST /portal/auth/activation-request`, No. Pelanggan + NIK + No. HP
   harus cocok) → status `requested` → admin menyetujui dengan endpoint undangan yang sama.

Link aktivasi / reset berbentuk `{APP_URL}/portal/aktivasi/{token}` dan
`{APP_URL}/portal/reset-password/{token}`. Frontend boleh mengambil `{token}` dari URL dan mengirimnya
ke `POST /portal/auth/activate` atau `/portal/auth/reset-password`.

Status akun: `requested` | `invited` | `active` | `disabled`. Password: min. 8 karakter, huruf + angka.

### Endpoint tanpa token

| Endpoint | Body | Keterangan |
|---|---|---|
| `POST /portal/auth/login` | `identifier`, `password`, `device_name?` | → `data.token`, `data.customer`. Salah → `422` pesan generik; 5x salah → dikunci 60 detik |
| `POST /portal/auth/activation-request` | `customer_code`, `nik` (16 digit), `phone` | selalu `202` dengan pesan sama (tidak membocorkan kecocokan data) |
| `POST /portal/auth/activate` | `token`, `password`, `password_confirmation` | link tidak berlaku → `422` |
| `POST /portal/auth/forgot-password` | `identifier` | selalu `202`; link reset (60 menit) ke WhatsApp terdaftar; maks. 3x / 15 menit / akun |
| `POST /portal/auth/reset-password` | `token`, `password`, `password_confirmation` | semua token & sesi lain dicabut |

### Endpoint dengan token portal

| Endpoint | Keterangan |
|---|---|
| `POST /portal/auth/logout` | cabut token ini |
| `GET /portal/dashboard` | `customer`, `service`, `unpaid_total`, `unpaid_count`, `overdue_count`, `next_due`, `latest_billings[]`, `balance`, `pending_refund`, `online_payment_enabled` |
| `GET /portal/service` | `service_number`, `package_name`, `monthly_price`, `status`, `billing_term`, `activation_date`, `billing_day` |
| `GET /portal/billings?status=&period=` | `status`: `all` \| `unpaid` \| `paid` \| `overdue`; `period`: `YYYY-MM`. Item: `invoice_number`, `period`, `created_at`, `due_date`, `total_amount`, `paid_amount`, `outstanding_amount`, `status`, `is_overdue` |
| `GET /portal/billings/{invoice_number}` | + rincian: `package_name`, `period_start/end`, `subscription_amount`, `prorate`, `price_changes[]`, `installation_fee`, `discount` (kompensasi/diskon), `tax`, `payments[]`, `invoice_url` (halaman cetak web portal), `payable_online` |
| `POST /portal/billings/{invoice_number}/pay` | buat / pakai ulang transaksi sebesar **sisa tagihan penuh** → objek transaksi (`201` baru, `200` dipakai ulang). Maks. 10/menit |
| `POST /portal/deposit/topup` | `amount` 10.000 – 10.000.000 → transaksi isi saldo (`422` bila masih ada tagihan belum lunas) |
| `GET /portal/transactions` | 50 transaksi online terakhir |
| `GET /portal/transactions/{merchant_order_id}` | status terkini; bila pending, backend cek ke API status gateway (maks. tiap 30 detik) |
| `GET /portal/payments` | riwayat pembayaran: `payment_date`, `amount`, `payment_method_label`, `reference_number`, `status`, `invoice_number`, `billing_outstanding` |
| `GET /portal/deposits` | `balance`, `topup_blocked_reason`, `deposits[]` (+ `allocations[]`, `refunds[]`), `refunds[]` (refund layanan) |
| `GET /portal/profile` | data kontak + `change_requests[]` |
| `PUT /portal/profile/email` | `email` (langsung tersimpan) |
| `PUT /portal/profile/password` | `current_password`, `password`, `password_confirmation`; token lain dicabut |
| `POST /portal/profile/change-requests` | `phone?`, `address?`, `reason?` → permintaan menunggu persetujuan admin (`201`). Satu permintaan pending per customer |

### Objek transaksi (portal)

```json
{
  "merchant_order_id": "INV-202611-0001-1",
  "reference": "DS1234...",
  "purpose": "billing",
  "invoice_number": "INV-202611-0001",
  "amount": 150000,
  "status": "pending",
  "payment_method": null,
  "expires_at": "2026-11-27T10:00:00+07:00",
  "paid_at": null,
  "payment_url": "https://app-sandbox.duitku.com/redirect_checkout?reference=...",
  "checkout_script": "https://app-sandbox.duitku.com/lib/js/duitku.js"
}
```

`status`: `pending` | `paid` | `failed` | `expired`. Cara membuka halaman bayar **di dalam web**:
muat `checkout_script`, lalu panggil `checkout.process(reference, {successEvent, pendingEvent,
errorEvent, closeEvent})`. Pelanggan memilih QRIS / VA / Alfamart / Indomaret / e-wallet dan melihat
instruksinya di popup Duitku. Alternatif: redirect ke `payment_url`.

**Penting:** event JS popup hanya untuk umpan balik UI. Setelah event apa pun, panggil
`GET /portal/transactions/{id}` untuk status sebenarnya. Status hanya berubah dari callback
bertanda tangan atau API cek status server-to-server.

### Admin: akun portal (`portal.view` / `portal.manage`)

| Endpoint | Permission | Keterangan |
|---|---|---|
| `GET /portal-accounts?status=` | `portal.view` | daftar akun |
| `GET /portal-change-requests` | `portal.view` | permintaan ubah data pending (`old_values`, `new_values`) |
| `POST /customers/{id}/portal-invite` | `portal.manage` | undang / kirim ulang / setujui aktivasi mandiri → `sent_whatsapp`, `activation_url` (hanya bila WA tidak terkirim) |
| `POST /portal-accounts/{id}/reject` | `portal.manage` | `reason`; tolak permintaan aktivasi |
| `POST /portal-accounts/{id}/disable` | `portal.manage` | `reason`; semua token & sesi pelanggan berakhir |
| `POST /portal-accounts/{id}/enable` | `portal.manage` | |
| `POST /portal-change-requests/{id}/approve` | `portal.manage` | `review_note?`; data customer diperbarui |
| `POST /portal-change-requests/{id}/reject` | `portal.manage` | `review_note` wajib |

Aksi admin ini butuh login user (Bearer Gudang), bukan API key.

---
## 11d. Penagihan Kolektif

Endpoint `/api/v1/collection/...` (tugas petugas, kunjungan, setoran, pengesahan, penugasan, PIC desa, laporan) dijelaskan di [COLLECTION.md](COLLECTION.md) bagian 9. Endpoint `my/*` hanya untuk user login (bukan API key) dan selalu dibatasi ke tugas milik user tersebut.

## 11e. Saldo Awal / Migrasi Piutang (`billing.opening-balance`)

Hanya untuk user login (Bearer). API key ditolak 403. Aturannya ada di [modules/OPENING-BALANCE.md](modules/OPENING-BALANCE.md).

| Method & URL | Isi |
|---|---|
| `GET /opening-balances/template` | File `.xlsx` |
| `POST /opening-balances/preview` → `200` | Multipart: `file`, `cutover_date` (`YYYY-MM-DD`), `control_receivable`, `control_deposit?`, `notes?`. Respons: `token`, `valid`, `blockers[]`, `summary` (nominal string, `by_month`), `errors[]`/`warnings[]` per `row`, `rows[]`. Tidak menyimpan apa pun. |
| `POST /opening-balances` → `201` | `{token}`: posting (semua atau tidak sama sekali). `422` bila ada error atau total tidak cocok dengan total kontrol. |
| `GET /opening-balances`, `GET /opening-balances/{id}` | Daftar batch / detail: `billings[]` (dengan `opening`), `deposits[]`, `revert_blockers[]` |
| `POST /opening-balances/{id}/revert` | `{reason}`: `422` bila sudah ada transaksi |

Objek Billing mendapat field `opening`: `{original_amount, paid_before_cutover, batch, month, note}` untuk `billing_type = opening`, dan `null` untuk tagihan lain. Filter `GET /billings?billing_type=opening`.

## 11f. Rating Pelanggan Semu (`customer-ratings.view`, hanya baca)

Skor 1–10 hasil hitung harian `customers:rate`. Dipakai web teknisi untuk menentukan prioritas saat ada gangguan, dan untuk kandidat undian. Rumus, bobot, dan syaratnya ada di [modules/CUSTOMER-RATING.md](modules/CUSTOMER-RATING.md). Endpoint ini menerima Bearer token Gudang maupun `X-API-Key`. Pelanggan terarsip tidak pernah tampil.

| Method & URL | Isi |
|---|---|
| `GET /customer-ratings` | Daftar prioritas. Urutan bawaan: `score` ↓, `score_raw` ↓, `customer_id` ↑. Query: `min_score`, `max_score` (1–10), `tier` (`high`/`medium`/`low`), `service_status` (`active`/`suspended`), `village`, `search` (kode/nama/alias/HP), `customer_ids` (angka dipisah koma), `customer_codes` (dipisah koma), `raffle_eligible` (0/1), `has_arrears` (0/1), `sort` (`score_desc`/`score_asc`), `with_components` (0/1), `per_page` (maks. 100), `page` |
| `GET /customer-ratings/raffle-candidates` | Kandidat undian: layanan aktif, `overdue_count = 0`, `score ≥ min_score` (bawaan 8), `tenure_months ≥ min_tenure_months` (bawaan 3). Query: `min_score`, `min_tenure_months`, `village`, `with_components`, `per_page`. Urutan: skor ↓, lama langganan ↓ |
| `GET /customers/{id \| customer_code}/rating` | Rating satu pelanggan, selalu dengan `components`. `404` bila pelanggan terarsip, tidak ditemukan, atau belum/tidak dinilai |

Objek rating:

```json
{
  "customer_id": 12,
  "score": 9,
  "score_raw": 88.75,
  "tier": "high",
  "tier_label": "Prioritas tinggi",
  "raffle_eligible": true,
  "service_status": "active",
  "tenure_months": 18,
  "overdue_count": 0,
  "overdue_amount": 0,
  "outstanding_amount": 150000,
  "formula_version": "2026-12-v1",
  "calculated_at": "2026-12-03T21:00:02+00:00",
  "customer": { "id": 12, "customer_code": "CUS000012", "name": "Siti Aisyah", "alias": "Ica", "display_name": "Siti Aisyah (Ica)",
                "phone": "0812…", "village": "Sumberejo", "address": "…", "latitude": "-7.55", "longitude": "112.47", "google_maps_url": "…" },
  "service": { "id": 30, "service_number": "SVC000030", "package_name": "Paket 20 Mbps", "monthly_price": 150000 },
  "components": {
    "punctuality": { "value": 0.9, "weight": 30, "points": 27, "detail": { "avg_days_late": 3, "paid_billings": 12 } },
    "arrears": { "value": 1, "weight": 25, "points": 25, "detail": { "overdue_billings": 0 } }
  }
}
```

`components` hanya muncul bila `with_components=1` atau di endpoint satu pelanggan. Nominal di objek ini berupa angka, bukan string. Rating tidak mengubah tagihan apa pun.

## 11c. Landing Page (Phase 13)

API publik (tanpa login) dan API pengelolaan konten website (`/api/v1/landing/...`, permission `landing.*`) dijelaskan di [LANDING.md](LANDING.md) bagian 9. Ringkasnya:

- `GET /api/v1/public/company`, `GET /api/v1/public/packages`: data publik Billing (profil perusahaan, paket aktif). `logo` berupa URL lengkap (logo unggahan → `{host}/storage/...`) atau `null`.
- `GET /api/v1/landing/public/home`: semua isi halaman utama website dalam satu request.
- `POST /api/v1/landing/public/registrations`: form daftar pasang baru. Data tidak disimpan; respons memberi `channel` (`gateway` / `whatsapp_link`) dan `whatsapp_url`.

## 12. Contoh

```bash
# Login
curl -X POST "$BASE/auth/login" -H "Content-Type: application/json" \
  -d '{"email":"admin@skytama.co.id","password":"rahasia"}'

# Daftar customer
curl "$BASE/customers?search=budi&per_page=20" -H "Authorization: Bearer $TOKEN"

# Tagihan overdue
curl "$BASE/billings?status=overdue" -H "Authorization: Bearer $TOKEN"

# Catat pembayaran
curl -X POST "$BASE/billings/INV261100001/payments" -H "Authorization: Bearer $TOKEN" \n  -H "Content-Type: application/json" -d '{"amount":150000,"payment_date":"2026-11-24","payment_method":"cash"}'
```

```js
// fetch (frontend)
const res = await fetch(`${BASE}/customers?page=1`, {
  headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
});
if (res.status === 401) redirectToLogin();
const { data, meta } = await res.json();
```

---

## 13. Untuk backend / deployment

- `.env`: `APP_URL_API` (alamat Gudang), `BILLING_API_KEY` (key lama server-to-server; kosong = hanya key project),
  `BILLING_API_PERMISSIONS` (hak key lama; kosong = hanya baca). Kredensial WhatsApp / Telegram / Duitku juga bisa
  diatur dari web (*Sistem → Koneksi API*), menimpa `.env`; Gudang hanya dari `.env`.
- API key per project dibuat di *Sistem → Klien API* (bagian 1 & 8b).
- Setelah mengubah `.env` di production: `php artisan config:cache && php artisan route:cache`.
- CORS: atur `config/cors.php` sesuai domain frontend sebelum frontend dipakai dari domain lain.
- Generate otomatis, notifikasi, scheduler & worker antrian jaringan: lihat `docs/OPERATIONS.md`.
