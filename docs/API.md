# Skytama Billing — API v1

Dokumentasi untuk frontend developer dan aplikasi integrasi.

- **Base URL:** `{APP_URL}/api/v1`
- **Format:** JSON. Semua response (termasuk error) selalu JSON.
- **Versi:** v1. Perubahan yang tidak kompatibel akan dibuat di `/api/v2`.

---

## 1. Autentikasi

Ada dua cara, untuk dua jenis klien:

| Klien | Cara | Header |
|---|---|---|
| **Frontend (user login)** | Token dari `POST /auth/login` | `Authorization: Bearer <token>` |
| **Server-to-server** (aplikasi lain) | API key dari `.env` (`BILLING_API_KEY`) | `X-API-Key: <key>` |

> API key **jangan pernah** dipakai di frontend/browser.

**Hak akses (Phase 10).** Setiap endpoint dibatasi permission yang sama dengan menu web
(lihat bagian 8). User Bearer memakai role Billing miliknya. API key **default hanya baca**
(semua permission `*.view` kecuali audit); untuk integrasi yang menulis data, isi
`BILLING_API_PERMISSIONS` di `.env` (dipisah koma, mis. `customers.view,customers.create`).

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
- User yang dinonaktifkan di Gudang akan ditolak (401) paling lambat **5 menit** kemudian. Role Gudang ikut diperbarui saat itu.
- User yang belum diberi role Billing tetap bisa login, tetapi semua endpoint data menjawab `403`.

### `POST /auth/login`

Tanpa autentikasi. Dibatasi 10 request per menit per IP, dan **5 kali gagal per email + IP**
(berikutnya `429` selama 1 menit). Login berhasil & gagal tercatat di audit trail.

Body:

```json
{ "email": "admin@skytama.co.id", "password": "rahasia" }
```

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

`401` — email/password salah atau user tidak aktif. `422` — field kosong/format salah.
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
  "message": "Nomor telepon wajib diisi. (and 1 more error)",
  "errors": {
    "phone": ["Nomor telepon wajib diisi."],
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
| `name` | string | |
| `company`, `pic` | string\|null | |
| `email` | string\|null | |
| `phone` | string | |
| `village`, `address` | string | |
| `latitude`, `longitude` | string\|null | |
| `google_maps_url` | string\|null | |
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
| `search` | Cari di kode, nama, no. HP |
| `status` | `prospect` \| `active` \| `inactive` |
| `include_archived` | `1` = ikut tampilkan customer yang diarsipkan |
| `per_page`, `page` | Pagination |

### `GET /customers/{id | customer_code}`

Menerima ID (`12`) atau kode (`CUS000012`). Query `include_archived=1` untuk membuka customer yang diarsipkan.

### `POST /customers` → `201`

### `PUT /customers/{id | customer_code}` → `200`

Body (validasi sama dengan form web; field wajib harus selalu dikirim, juga pada PUT/PATCH):

| Field | Aturan |
|---|---|
| `name` | **wajib**, maks 255 |
| `phone` | **wajib**, maks 20 |
| `address` | **wajib** |
| `status` | **wajib**: `prospect` \| `active` \| `inactive` |
| `company`, `pic` | opsional, maks 255 |
| `nik` | opsional, 16 digit |
| `npwp` | opsional, maks 30 |
| `email` | opsional, email valid |
| `village` | opsional, maks 100 |
| `latitude`, `longitude` | opsional, angka |
| `google_maps_url` | opsional, URL valid |
| `installation_location` | opsional |
| `installation_date` | opsional, tanggal |
| `notes` | opsional |

Customer yang diarsipkan tidak dapat diubah (`404`).

Customer yang dibuat/diubah lewat **Bearer token** mencatat user tersebut sebagai `created_by` / `updated_by`. Lewat API key, kolom tersebut kosong.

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
| Layanan | `services.view`, `services.create`, `services.update`, `services.delete` |
| Paket & katalog | `catalog.view`, `catalog.manage` |
| Billing | `billings.view`, `billing-periods.view`, `billing-periods.manage`, `billings.suspension` |
| Pembayaran | `payments.create`, `payments.online` |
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
| `GET /users?search=&role=&per_page=` | user yang pernah login (dari Gudang) + `billing_roles` & `permissions` |
| `PUT /users/{id}/roles` | body `{ "roles": ["operator"] }` — mengganti semua role user |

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
`configurations`. Event utama: `auth.login`, `auth.failed`, `auth.logout`, `auth.forced_logout`,
`auth.password_changed`, `created`, `updated`, `deleted`, `restored`, `billing.generated`,
`billing.suspension`, `payment.recorded`, `notification.*`, `configuration.updated`, `role.*`,
`user.roles_updated`. Password/token tidak pernah disimpan; NIK/NPWP disamarkan.
Catatan audit tidak dapat diubah atau dihapus (tidak ada endpoint, ditolak juga oleh database).

---

## 9. Pembayaran Online (Duitku)

Permission `payments.online`. Pelanggan membayar lewat **link publik** aplikasi (signed URL,
tidak perlu login) yang mengarah ke halaman pembayaran Duitku. Pembayaran sukses tercatat otomatis
sebagai pembayaran billing (`payment_method: "duitku"`).

### `GET /billings/{id | invoice_number}/payment-link`

```json
{
  "data": {
    "enabled": true,
    "payable": true,
    "amount": 150000,
    "url": "https://billing.example/bayar/INV261100041?signature=...",
    "transactions": [ { "...": "objek transaksi online, lihat di bawah" } ]
  }
}
```

`url` = `null` bila Duitku nonaktif atau tagihan sudah lunas. Kirim `url` ke pelanggan (WhatsApp, dsb.).

### Objek transaksi online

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

### `POST /online-payments/{id}/check` → `200`

Cek status ke Duitku untuk transaksi `pending` (bila callback belum diterima). `409` bila bukan
pending, `502` bila Duitku tidak dapat dihubungi. Jangan dipanggil berulang otomatis — Duitku
membatasi frekuensi API ini.

### Callback Duitku (bukan untuk frontend)

`POST {APP_URL}/api/payments/duitku/callback` — diisi di dashboard Duitku. Diverifikasi signature
HMAC-SHA256 `merchantCode + amount + merchantOrderId` dengan API key, nominal harus cocok.

---

## 10. Contoh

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

## 11. Untuk backend / deployment

- `.env`: `APP_URL_API` (alamat Gudang), `BILLING_API_KEY` (untuk server-to-server; kosong = API key ditolak),
  `BILLING_API_PERMISSIONS` (hak API key; kosong = hanya baca).
- Setelah mengubah `.env` di production: `php artisan config:cache && php artisan route:cache`.
- CORS: atur `config/cors.php` sesuai domain frontend sebelum frontend dipakai dari domain lain.
- Generate otomatis, notifikasi & scheduler: lihat `docs/OPERATIONS.md`.
