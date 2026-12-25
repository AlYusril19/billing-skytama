# Panduan Pengembangan

Dokumen ini berisi cara menjalankan proyek, konvensi kode, dan langkah menambah fitur tanpa merusak bagian lain. Struktur kode dijelaskan di [ARCHITECTURE.md](ARCHITECTURE.md).

---

## 1. Menjalankan di lokal (XAMPP / Windows)

```powershell
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve --host=127.0.0.1 --port=8082
```

Catatan:

- PHP yang dipakai adalah `C:\xampp\php\php.exe` (PHP 8.2+). Ekstensi GD tidak aktif, karena itu file Excel dibaca dan ditulis dengan **OpenSpout**, bukan PhpSpreadsheet.
- Database dev: `by_claude_billing` (MariaDB). Database lama `billing` **jangan disentuh**.
- Login memakai akun **Gudang**. `APP_URL_API` di `.env` harus mengarah ke server Gudang.
- Scheduler lokal: `php artisan schedule:work`. Untuk pengaturan Task Scheduler di Windows, lihat OPERATIONS.md.

## 2. Test dan format kode

```powershell
php artisan test
```

```powershell
php artisan test --filter=NetworkActionTest
```

```powershell
vendor/bin/pint --dirty
```

- Test berjalan di **SQLite in-memory** (`phpunit.xml`), jadi database dev tidak tersentuh.
- Semua test harus lulus sebelum commit.
- Server luar selalu dipalsukan di test, jangan pernah memanggil server sungguhan:

| Server | Cara memalsukan |
|---|---|
| Gudang | `tests/Feature/Concerns/FakesGudang.php` (memakai `Http::fake`) |
| Router MikroTik | `tests/Feature/Network/NetworkTestCase.php`, lewat `app()->instance(RouterOsClient::class, $fake)` |
| Duitku | `Http::fake` di `OnlinePaymentTest` dan test di `tests/Feature/Portal/*` |

- Data uji dibuat dengan `tests/Feature/Concerns/CreatesBillingData.php`: `makeUser`, `makeCustomer`, `makePackage`, `makeService`, `makePeriod`. NIK, nomor HP, dan NPWP harus **unik**, jadi biarkan helper ini yang membuatnya, jangan ditulis manual dengan nilai yang sama.
- Base class per modul: `Finance/FinanceTestCase`, `Network/NetworkTestCase`, `Portal/PortalTestCase`.

## 3. Konvensi kode

| Topik | Aturan |
|---|---|
| Controller | Tipis. Ambil input yang sudah divalidasi, panggil service, lalu kembalikan view, redirect, atau JSON. |
| Validasi | Pakai Form Request di `app/Http/Requests`. Satu Form Request dipakai bersama oleh web dan API. Pesan error berbahasa Indonesia. |
| Aturan bisnis | Di `app/Services/<Domain>/`. Kalau gagal, lempar `DomainException('pesan untuk user')`. |
| Transaksi | Penulisan ke lebih dari satu tabel wajib memakai `DB::transaction()` di service. |
| Respons web | `redirect()->route(...)->with('success'/'error', '...')`. View membaca flash ini lewat layout. |
| Respons API | `JsonResource` di `app/Http/Resources`. Error ditulis sebagai `{"message": ...}` dengan kode 422, 404, atau 409. Nominal uang dikirim sebagai string. |
| Permission | Tambahkan di `app/Support/Permissions.php` (GROUPS dan, kalau perlu, DEFAULTS). Pasang di route dengan `perm:...`. Di Blade, tampilkan tombol hanya dengan `@can('...')`. |
| Rate limit | Pakai limiter bernama: `throttle:action`, `sensitive`, atau `notify`. **Jangan** pakai `throttle:N,1`. |
| Audit | Tambahkan trait `Auditable` dan `AUDIT_MODULE` pada model master. Untuk kejadian khusus, pakai `AuditLogger::record()`, lalu tambahkan labelnya di `AuditLog::EVENTS` atau `AuditLog::MODULES`. |
| Relasi Eloquent | Tulis foreign key dan owner key secara eksplisit: `belongsTo(ServiceCatalog::class, 'service_catalog_id', 'id')`. |
| Kode otomatis | `App\Helpers\CodeGenerator`: customer `CUS000001`, layanan `SVC000001`. |
| View | Pakai komponen Blade yang sudah ada: `x-page-header`, `x-filter`, `x-table`, `x-form.*`, `x-button.*`, `x-status-badge`, `x-empty`. Untuk tombol kembali ke tabel customer, pakai `x-button.back-to-customers`. Menu ada di `layouts/partials/sidebar.blade.php`. |
| Warna & tema | Pakai kelas Sneat/Bootstrap atau variabel `--th-card`, `--th-bg`, `--th-line`, `--th-text`, `--th-heading`, `--th-muted`, `rgb(var(--th-p))`. Setelah mengubah `core.css`, `theme-default.css`, `live.css`, `guide.css`, `resources/css/theme-extra.css`, atau `<style>` halaman yang terdaftar di `BuildThemeCss::VIEWS`, jalankan `php artisan theme:css` dan commit hasilnya (`ThemeTest` gagal bila lupa). Halaman baru yang punya warna di `<style>` sendiri ditambahkan ke daftar itu; dokumen cetak tidak. |
| Pencarian bar atas | Data baru yang punya halaman daftar: tambahkan satu kelompok di `GlobalSearchService::staffGroups()` dengan permission yang sama seperti route-nya, dan test di `GlobalSearchTest`. Menu baru ikut tercari otomatis. |
| Atribut hitungan | Atribut sementara yang ditempel ke model wajib di-`syncOriginalAttributes()` supaya tidak ikut tersimpan. |
| Tanggal & zona waktu | Aplikasi memakai Asia/Jakarta. Tanggal di API ditulis `YYYY-MM-DD`. |
| Bahasa | Teks untuk user dalam Bahasa Indonesia. Nama kelas dan method dalam Bahasa Inggris. |

## 4. Checklist menambah fitur

Ikuti urutan ini supaya fitur muncul lengkap di web **dan** API:

1. **Database.** Buat migration baru, jangan mengubah migration lama yang sudah jalan di server. Kalau migration mengubah data yang sudah ada, ambil backup dulu (lihat OPERATIONS.md).
2. **Model.** Tambahkan `$fillable`, `casts`, relasi, konstanta status, dan `Auditable` kalau datanya master.
3. **Permission.** Tambahkan di `Permissions::GROUPS` (dan `DEFAULTS` kalau role bawaan perlu). Untuk database yang sudah berjalan, buat migration atau seeder yang memberikan permission baru.
4. **Service.** Tulis semua aturan bisnis di sini, beserta transaksi dan audit.
5. **Form Request.** Tambahkan validasi dan pesan berbahasa Indonesia.
6. **Controller web dan view.** Tambahkan route di `routes/web.php` di grup `perm:` yang sesuai, lalu buat view di `resources/views/<modul>/` dan menu sidebar kalau perlu.
7. **Controller API dan Resource.** Tambahkan route di `routes/api.php` di dalam grup `api.auth`, lalu buat `JsonResource`.
8. **Test.** Minimal satu test untuk jalur sukses dan satu untuk jalur ditolak (validasi atau permission). Test bug yang diperbaiki juga harus gagal sebelum perbaikan.
9. **Dokumentasi.**
   - Endpoint baru: tambahkan di `docs/API.md`.
   - Keputusan desain: catat di `docs/DECISIONS.md`.
   - Langkah server, jadwal, atau `.env` baru: tulis di `docs/OPERATIONS.md`.
   - Route baru: buat ulang `docs/ROUTES.md` (lihat bagian atas file itu).
   - Modul baru: tambahkan di tabel modul `docs/ARCHITECTURE.md`.
10. Jalankan `php artisan test` dan `vendor/bin/pint --dirty`.

## 5. Mengubah fitur yang sudah ada

- Cari dulu semua pemakai, karena web, API, portal, dan perintah terjadwal sering memakai service yang sama.

```powershell
php artisan route:list --name=billings.
```

  Lalu cari pemanggil method tersebut di `app/` dengan fitur pencarian editor.
- Hasil hitungan uang (prorata, deposit, kompensasi, refund) tercakup di `tests/Feature/Finance/*`. Jangan mengubah hasil perhitungan nominal tanpa persetujuan pemilik proyek.
- Jangan menghapus view, karena view tetap dipakai walaupun arah proyek API-first.

## 6. Git

- Branch kerja: `master`. Branch utama: `main`.
- Commit hanya kalau diminta. Jangan pernah meng-commit `.env`, backup `.sql`, atau isi `storage/`.

## 7. Membuat halaman live

1. Tambahkan `<x-live-indicator interval="20" />` di slot `actions` page header. Pilih interval sesuai kebutuhan: 10–30 detik. Jangan lebih cepat dari 10 detik.
2. Bungkus bagian yang berubah dengan `<div data-live-region="nama-unik">`. Nama harus unik per halaman.
3. **Jangan** memasukkan form filter ke dalam region. Pilihan yang belum dikirim bisa tertimpa. Form aksi di dalam tabel (setujui, tolak) aman: region yang sedang difokus tidak diganti.
4. Angka penting: tambahkan `live-key="..."` pada `<x-stat>`, atau `data-live-value="..."` pada elemen. Angka yang berubah akan disorot.
5. Waktu: pakai `<x-time :at="$model->created_at" />` (relatif, berjalan sendiri).
6. Grafik: `<div data-chart="bar|area|donut">` berisi region data JSON (`<script type="application/json" data-chart-data>`) dan `<div data-chart-canvas>` **di luar** region. Muat `apexcharts.js` dan `live-charts.js` lewat `@push('scripts')`.
7. Badge menu baru:
   - tambahkan penghitung di `LiveSummaryService::definitions()` (beserta permission-nya),
   - tambahkan `'badge' => 'key'` pada item menu di `sidebar.blade.php`.
8. Uji: request dengan header `X-Live-Refresh: 1` harus berisi region tanpa `layout-menu` (lihat `tests/Feature/LiveUiTest.php`).

Tombol submit otomatis menampilkan spinner dan tidak bisa diklik dua kali, kecuali form GET, form `target="_blank"`, atau yang diberi atribut `data-no-loading`.
