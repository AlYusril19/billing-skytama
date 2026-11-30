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

