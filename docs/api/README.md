# API — Indeks

Kontrak API dibagi ke beberapa dokumen. File utamanya tetap di `docs/API.md` karena path itu dirujuk dari kode (`routes/api.php`), jadi **jangan dipindah**.

| Butuh | Dokumen |
|---|---|
| Autentikasi (Bearer token Gudang, `X-API-Key`), konvensi status code, format error, pagination, tipe data, contoh request/respons | [../API.md](../API.md) bagian 1–2 dan 12 |
| Customer, periode, tagihan, pembayaran, notifikasi, hak akses & audit, Duitku, MikroTik, keuangan, portal pelanggan | [../API.md](../API.md) bagian 3–11b |
| Rating pelanggan semu 1–10 (prioritas gangguan untuk web teknisi, kandidat undian) | [../API.md](../API.md) bagian 11f dan [../modules/CUSTOMER-RATING.md](../modules/CUSTOMER-RATING.md) |
| Penagihan kolektif, termasuk API offline-first dan endpoint PWA `/kolektif/app/api/*` | [../COLLECTION.md](../COLLECTION.md) bagian 9 |
| Verifikasi, kelola info, dan daftar pembayaran (`payments.*`) | [../PAYMENTS.md](../PAYMENTS.md) dan [../API.md](../API.md) bagian 6 |
| Landing page: publik dan admin konten | [../LANDING.md](../LANDING.md) bagian 9 |
| **Daftar lengkap semua route** (method, URL, middleware/permission, controller), dibuat otomatis | [../ROUTES.md](../ROUTES.md) |

## Ringkasan

- **Base URL:** `{APP_URL}/api/v1`
- **Respons:** selalu JSON (`ForceJsonResponse`).
- **Autentikasi:**

| Pemakai | Header | Catatan |
|---|---|---|
| Staf / frontend | `Authorization: Bearer <token Gudang>` dari `POST /auth/login` | Permission sesuai role Billing user |
| Server lain | `X-API-Key: <BILLING_API_KEY>` | Tanpa user. Hak dari `BILLING_API_PERMISSIONS` (bawaan hanya baca). Endpoint `my/*`, aksi portal-admin, dan aksi yang butuh pelaku **menolak** API key. |
| Pelanggan | `Authorization: Bearer <token portal>` | Hanya `/api/v1/portal/*`. Token portal tidak berlaku di API admin, begitu juga sebaliknya. |
| Publik | – | `/api/v1/public/*`, `/api/v1/landing/public/*`, callback Duitku `/api/payments/duitku/callback` (diverifikasi signature) |

- **Error:**

| Kode | Arti |
|---|---|
| `401` | Belum login |
| `403` | Tidak punya permission |
| `404` | Tidak ditemukan |
| `409` | Konflik status |
| `422` | Validasi atau aturan bisnis; format `{"message": ..., "errors": {...}}` |
| `429` | Rate limit |
| `502` | Gudang, Duitku, atau router tidak bisa dihubungi |

- **Uang** dikirim sebagai string desimal (`"150000.00"`). **Tanggal** ditulis `YYYY-MM-DD`.

## Cakupan dokumentasi (diperiksa 29 Nov 2026)

Terdapat 174 route di bawah `/api` dan `/kolektif/app/api` (`php artisan route:list --path=api`).

- Semua route tercantum di [ROUTES.md](../ROUTES.md), lengkap dengan permission-nya.
- Semua route disebut di salah satu dokumen kontrak di atas.
- Sebagian endpoint admin landing page dan kolektif ditulis dalam bentuk ringkas, misalnya "`banners`, `promos` … `+/{id}/status`", tanpa contoh respons per endpoint.
- Contoh respons JSON lengkap baru tersedia untuk modul inti di API.md: auth, customer, periode, tagihan, pembayaran, notifikasi, online payment.
