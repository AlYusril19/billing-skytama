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
- User yang dinonaktifkan di Gudang akan ditolak (401) paling lambat **5 menit** kemudian.

### `POST /auth/login`

Tanpa autentikasi. Dibatasi 10 percobaan per menit.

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
      "nohp": "08123..."
    }
  }
}
```

`401` — email/password salah atau user tidak aktif. `422` — field kosong/format salah.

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
| 403 | Tidak diizinkan |
| 404 | Data tidak ditemukan (termasuk customer yang diarsipkan, kecuali diminta) |
| 422 | Validasi gagal |
| 502 | Gudang (server akun) tidak dapat memproses permintaan |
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

## 4. Contoh

```bash
# Login
curl -X POST "$BASE/auth/login" -H "Content-Type: application/json" \
  -d '{"email":"admin@skytama.co.id","password":"rahasia"}'

# Daftar customer
curl "$BASE/customers?search=budi&per_page=20" -H "Authorization: Bearer $TOKEN"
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

## 5. Untuk backend / deployment

- `.env`: `APP_URL_API` (alamat Gudang), `BILLING_API_KEY` (untuk server-to-server; kosong = API key ditolak).
- Setelah mengubah `.env` di production: `php artisan config:cache && php artisan route:cache`.
- CORS: atur `config/cors.php` sesuai domain frontend sebelum frontend dipakai dari domain lain.
