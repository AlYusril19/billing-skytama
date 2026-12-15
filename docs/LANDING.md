# Landing Page SKYTAMA (Phase 13)

Website publik pengganti skytama.com. Kontennya dikelola dari dashboard Billing lewat menu **Pengaturan → Landing Page**.

**Pembagian tanggung jawab:**

- **Billing** tetap menjadi sumber data pelanggan, paket, harga, dan profil perusahaan.
- **Landing page** hanya lapisan publikasi dan pemasaran.

## 1. Pemisahan dari Billing

Semua kode landing ada di folder **`landing/`** dengan namespace `Landing\`. Titik sambung ke Billing dibuat sesedikit mungkin, dan semuanya berupa penambahan:

| File Billing | Perubahan |
|---|---|
| `composer.json` | Autoload `"Landing\\": "landing/src/"` |
| `bootstrap/providers.php` | Mendaftarkan `Landing\LandingServiceProvider` |
| `app/Support/Permissions.php` | Grup permission `landing` (8 permission), semuanya masuk ke default role `admin` |
| `resources/views/layouts/partials/sidebar.blade.php` | Grup menu "Landing Page" (bagian Pengaturan) |
| `app/Models/AuditLog.php` | Label modul audit `landing` |
| `app/Services/PublicCatalog/PublicCatalogService.php` (baru) | Data publik Billing: profil perusahaan dan paket aktif |
| `app/Http/Controllers/Api/V1/PublicCatalogController.php` (baru) + `routes/api.php` | API publik `GET /api/v1/public/company` dan `GET /api/v1/public/packages` |
| `app/Providers/AppServiceProvider.php` | Rate limiter `public-api` |

**Yang tidak diubah:**

- Tabel, migration, model, dan service Billing yang sudah ada.
- Alur customer, layanan, dan tagihan.
- Redirect `/` → `/dashboard` milik Billing.

## 2. Struktur folder

```
landing/
├── config/landing.php                 # domain, cache, batas upload
├── database/migrations/               # tabel landing_* + permission landing.*
├── routes/
│   ├── site.php                       # situs publik (landing.site.*)
│   ├── admin.php                      # dashboard /landing-page (landing.admin.*)
│   └── api.php                        # /api/v1/landing (publik + admin)
├── resources/views/
│   ├── site/                          # tampilan publik (Blade, CSS sendiri)
│   └── admin/                         # Konfigurasi Landing Page (layout Sneat Billing)
└── src/
    ├── LandingServiceProvider.php     # mendaftarkan semua hal di atas
    ├── Models/                        # Banner, AddonService, Post, GalleryItem, Promo, PackageDisplay, Setting
    ├── Services/
    │   ├── BillingData.php            # SATU-SATUNYA pintu ke data/layanan Billing
    │   ├── SiteContent.php            # data situs publik + cache
    │   ├── ContentService.php         # simpan konten admin (gambar, slug, promo)
    │   └── RegistrationService.php    # form daftar + WhatsApp
    ├── Support/                       # LandingSettings, ImageStore, WhatsAppLink, Slug, RichText (sanitasi HTML editor)
    └── Http/                          # Controllers (Site, Admin, Api), Requests, Present (bentuk JSON)
public/landing/site.css, site.js       # aset situs publik (tanpa build step)
public/landing/admin-editor.js         # inisialisasi editor TinyMCE di dashboard
public/vendor/tinymce/                 # TinyMCE 7 community self-hosted (GPL-2.0-or-later)
tests/Feature/Landing/                 # test Phase 13
```

### Tampilan situs publik (refresh 7 Des 2026)

Tetap Blade + CSS/JS polos tanpa build step. Lapisan "Refresh tampilan" di akhir `site.css` menimpa gaya dasar:

- **Hero tanpa banner:** pola titik halus dan kartu paket unggulan (nama, kecepatan, harga dari Billing) dengan ikon sinyal di desktop; disembunyikan di ≤960 px.
- **Mobile (≤640 px):** tombol hero dua kolom, strip keunggulan 2×2, kartu paket/layanan/berita/testimoni digeser horizontal (scroll-snap, kartu berikutnya mengintip), footer dua kolom, dan **bar aksi bawah** (Paket, WhatsApp, Daftar Sekarang) menggantikan tombol WA melayang.
- **Menu** diringkas ke tombol hamburger mulai ≤1100 px agar tidak sesak.
- **Logo:** jika URL logo gagal dimuat, otomatis diganti nama brand.
- **Profil tanpa foto:** kotak statistik (jumlah paket, area, kecepatan tertinggi, jam layanan gangguan) menggantikan kotak gradien kosong.
- **Berita tanpa gambar:** sampul gradien dengan label kategori.
- **Konten editor** (`.rich`): gaya judul, daftar, kutipan, tabel (bisa digeser di mobile), gambar membulat.
- **Animasi muncul** saat di-scroll (IntersectionObserver), mati otomatis bila `prefers-reduced-motion`; tanpa JS konten tetap tampil.
- **Slider banner** (revisi): ruang bawah hero memperhitungkan strip keunggulan yang menumpuk (`--quick-overlap`), sehingga tombol/titik slider tidak lagi tertutup. Kontrol berupa kapsul kaca; gambar aktif memakai efek zoom pelan, teks muncul bertahap. Di HP teks diletakkan di bawah, dekat kontrol.
- **Profil** (revisi): foto berupa kolase 1–3 foto galeri (atau banner pertama), dan alamat perusahaan menjadi kartu terpisah di bawah foto, tidak lagi menutupi foto.
- **Galeri**: tata letak masonry (kolom seimbang, tanpa baris bolong) dengan keterangan saat disorot; testimoni dengan inisial nama.
- **Gambar sampul** halaman berita, layanan, dan promo: tinggi maks. `min(60vh, 440px)`, gambar utuh (`object-fit: contain`), diklik atau tombol **Perbesar** membuka lightbox ukuran penuh (partial `site/partials/cover.blade.php`; lightbox kini ada di layout untuk semua halaman). Gambar kartu layanan menaut ke halaman detail.
- **Promo di beranda**: tinggi gambar tetap (240–340 px, 260 px di HP); poster ditampilkan utuh di atas latar blur dari gambar yang sama, dan bisa diklik untuk diperbesar.
- **Berita lainnya** di halaman berita: daftar ringkas, thumbnail kecil di samping kategori/tanggal/judul, plus tautan "Semua berita".
- **URL gambar landing** dibentuk dari host yang sedang dibuka (`asset('storage/...')`), bukan `APP_URL`, sehingga benar di domain Billing maupun `LANDING_DOMAIN` (sama seperti logo di v0.1.8).

## 3. Sumber data

| Data | Sumber | Catatan |
|---|---|---|
| Nama, alamat, telepon, email, logo perusahaan | Billing: Sistem → Konfigurasi (group `company`) | Dibaca lewat `PublicCatalogService` dengan cache 60 detik. Logo (navbar, favicon, gambar share) selalu berupa URL lengkap: file unggahan → `/storage/...` di domain yang sedang dibuka |
| Paket: nama, kecepatan, harga, biaya pasang, status aktif | Billing: Master Data → Paket Layanan | Tidak pernah disalin. Perubahan harga tampil di website paling lambat 60 detik. |
| WhatsApp Gateway | Billing: `notification_whatsapp_enabled` + `WHATSAPP_DRIVER` (Fonnte) | Dipakai lewat `NotificationService::driver()` |
| Banner, layanan tambahan, berita, galeri, promo, info pemasaran paket, pengaturan landing | Tabel `landing_*` | Dikelola di Konfigurasi Landing Page |

### Tabel

Semua tabel memakai prefix `landing_`:

- `landing_settings`: key-value (nomor WA Admin/Sales, hero, profil, keunggulan, area, testimoni, sosmed, SEO).
- `landing_banners`: judul, deskripsi, gambar, tombol + tautan, urutan, aktif, `starts_at`/`ends_at`.
- `landing_addon_services`: katalog layanan tambahan, kategori, tujuan kontak (`admin`/`sales`), pesan WA.
- `landing_posts`: berita/acara/karir/info, status `draft`/`published`/`archived`, `published_at` (bisa terjadwal).
- `landing_gallery_items`: foto, kategori, urutan, aktif. Soft delete berfungsi sebagai arsip.
- `landing_package_displays`: satu baris per paket Billing (`service_package_id`). Isinya status publikasi `hidden`/`active`/`archived`, slug, tagline, label, keunggulan, fasilitas, keterangan, dan urutan. **Tidak menyimpan harga atau nama.**
- `landing_promos` + `landing_promo_package`: promo dengan periode dan status, terhubung ke paket Billing.

## 4. Aturan status paket di website

- Paket tampil di katalog dan form daftar **hanya jika** aktif di Billing (paket dan katalognya aktif) **dan** berstatus **Aktif** di Tampilan Paket.
- Paket baru di Billing otomatis **Belum tampil** sampai admin mempublikasikannya.
- **Arsip** hanya menyembunyikan paket dari calon pelanggan baru. `service_packages`, `customer_services`, dan portal pelanggan tidak berubah. Hal ini diuji di `PublicSiteTest`.
- **Promo** tidak disimpan sebagai status. Paket dianggap promo jika masuk ke promo berstatus Aktif yang sedang dalam periodenya. Setelah periode lewat, label promo hilang dengan sendirinya.
- Promo **tidak mengubah harga**. Harga diskon akan memengaruhi jumlah tagihan, jadi harus diputuskan di Billing.

## 5. Form daftar pasang baru dan WhatsApp

Data pendaftar **tidak disimpan**, sesuai keputusan user dan sama seperti website lama.

```
Form /daftar (validasi + honeypot + rate limit 3/10 menit & 10/hari per IP)
   │
   ├─ Gateway WA Billing aktif + "Kirim konfirmasi lewat Gateway" ON + kirim ke WA Admin berhasil
   │     → pesan pendaftaran ke WA Admin, konfirmasi ke WA pendaftar
   │     → halaman terima kasih (tetap ada tautan chat Admin)
   │
   └─ Gateway nonaktif / gagal
         → halaman terima kasih membuka wa.me/<WA Admin>?text=<pesan otomatis> (otomatis, juga ada tombol)
```

- **Format pesan** (`RegistrationService::adminMessage`):
  - Baris pembuka: "Halo Admin SKYTAMA, saya ingin mendaftar layanan internet."
  - Isi: Nama, Nomor WhatsApp, Alamat pemasangan, Paket internet, Lokasi, Catatan.
  - Penutup: "Mohon informasi lebih lanjut…".
- **Keamanan isian:** karakter kontrol dan baris baru dibuang (kecuali di Catatan), panjangnya dibatasi, lalu di-encode dengan `rawurlencode`. Pengunjung tidak bisa menyisipkan baris palsu atau parameter URL.
- **Nomor tujuan:** WA Admin dari Pengaturan landing. Jika kosong, dipakai telepon perusahaan di Billing.
- **Telegram:** jika aktif di Billing, admin juga mendapat notifikasi Telegram.

## 6. Konfigurasi Landing Page (dashboard)

Menu sidebar **Landing Page** (bagian Pengaturan) berisi:

- **Ringkasan & Pengaturan:** status gateway, data dari Billing, nomor WA Admin/Sales, hero, profil, keunggulan, area jangkauan, testimoni, sosmed, SEO.
- **Slider / Banner:** tambah, edit, hapus, urutan, aktif, periode tayang.
- **Tampilan Paket:** daftar paket Billing beserta status di landing. Admin bisa mengatur publikasi dan info pemasaran.
- **Promo:** pilih paket Aktif, judul, deskripsi, gambar, periode, status draft/aktif/arsip.
- **Layanan Tambahan:** katalog informasi dengan tombol Hubungi Admin/Sales. Tidak ada transaksi.
- **Berita & Acara:** draft, publikasi (bisa terjadwal), arsip. Isi ditulis dengan editor teks kaya (lihat 6a).
- **Galeri:** upload banyak foto sekaligus, kategori, urutan, sembunyikan, arsip, pulihkan, hapus permanen (hanya untuk foto yang sudah diarsipkan).

### 6a. Editor teks kaya (TinyMCE)

Isian panjang memakai editor **TinyMCE 7.9.3 community**, disajikan dari server sendiri di `public/vendor/tinymce/` (tanpa CDN, tanpa API key). Lisensi: **GPL-2.0-or-later** (`license_key: 'gpl'`, salinan lisensi di `public/vendor/tinymce/license.md`). Hanya plugin yang dipakai yang disalin (advlist, autolink, lists, link, image, table, code, wordcount, autoresize, fullscreen), ±1,8 MB.

| Form | Field |
|---|---|
| Berita & Acara | `body` (Isi) |
| Layanan Tambahan | `description` (Deskripsi lengkap) |
| Promo | `description` |
| Tampilan Paket | `extra_info` (Informasi tambahan) |

Field pendek (ringkasan, tagline, keterangan penggunaan, pesan WhatsApp, deskripsi galeri/banner) tetap teks biasa. Nama, kecepatan, dan harga paket tetap dari Billing, tidak bisa diisi lewat editor.

- **Toolbar:** paragraf/judul (H2–H4), tebal, miring, garis bawah, coret, daftar berpoin/bernomor, kutipan, rata kiri/tengah/kanan, tautan, gambar, tabel, garis, hapus format, kode HTML, layar penuh.
- **Gambar dari editor** (tombol gambar, tempel, atau seret) diunggah ke `POST /landing-page/editor-images` (web, CSRF) atau `POST /api/v1/landing/editor-images` (API), field `file`. Aturan sama dengan `ImageStore` (JPG/PNG/WEBP, maks. 2 MB, 4000 px, nama acak, diperkecil bila GD aktif), disimpan di `storage/app/public/landing/editor/<tahun>/<bulan>/`. Respons `201 {"location": "/storage/...", "path": "..."}`. URL dibuat relatif (`/storage/...`) supaya benar di domain Billing maupun `LANDING_DOMAIN`. Permission: salah satu dari `landing.posts`, `landing.services`, `landing.promos`, `landing.packages`. Gambar editor yang tidak jadi dipakai tidak dihapus otomatis.
- **Sanitasi server** (`Landing\Support\RichText`, memakai **HTMLPurifier** `ezyang/htmlpurifier`, LGPL-2.1-or-later):
  - Dijalankan saat menyimpan (FormRequest web & API, `richFields()`) **dan** saat menampilkan, jadi data lama/impor yang tidak lewat form tetap aman.
  - Whitelist tag: `p br h2 h3 h4 strong b em i u s sub sup blockquote ul ol li hr a img table thead tbody tr th td caption span`. Atribut: `href title target rel` (tautan), `src alt width height title` (gambar), `colspan rowspan`, `start`, dan `style` yang hanya boleh `text-align`, `width`, `height`, `border-collapse`.
  - Dibuang: `script`, `style`, `iframe`, `form`/`input`, semua atribut `on*`, URL selain `http`, `https`, `mailto`, `tel` dan path relatif (jadi `javascript:` dan `data:` ditolak). Tautan `target="_blank"` otomatis diberi `rel="noreferrer noopener"`.
  - Isi yang setelah disanitasi kosong (mis. hanya `<script>`) dianggap kosong, sehingga Isi berita yang wajib ditolak dengan pesan validasi.
  - **Konten lama berupa teks biasa** (tanpa tag HTML) tetap didukung: ditampilkan sebagai paragraf dengan escaping penuh, dan saat dibuka di editor diubah jadi paragraf `<p>`.
- **API:** `body`/`description`/`extra_info` tetap dikirim apa adanya (HTML yang sudah disanitasi, atau teks lama). Tambahan untuk frontend: `body_html` (berita), `description_html` (layanan, promo), `extra_info_html` (paket) yang aman langsung dirender; `paragraphs` (berita) kini berisi teks polos per paragraf.

### 6b. Pratinjau sebelum disimpan

Form **Berita**, **Layanan Tambahan**, **Promo**, dan **Tampilan Paket** punya tombol **Pratinjau** di samping Simpan. Isian yang sedang diketik (belum disimpan) dikirim ke `landing.admin.*.preview` dan dibuka di tab baru `landing-preview`, memakai view situs publik yang sama, jadi hasilnya persis seperti yang akan tayang.

- Tidak ada yang disimpan: model hanya dirangkai di memori. Gambar baru ditampilkan sebagai data URI (tidak ditulis ke disk), "hapus gambar" ikut disimulasikan, dan konten editor disanitasi sama seperti saat simpan.
- Bar oranye **Mode pratinjau** di atas halaman, `noindex`, dan peringatan bila hasilnya tidak akan tampil (status paket bukan Aktif, promo belum punya paket Aktif).
- Tombol **Lihat di HP** membuka bingkai 390 px berisi halaman yang sama (media query mobile ikut berlaku); tutup dengan tombol, klik di luar bingkai, atau Esc.
- Harga, nama, dan kecepatan paket tetap dari Billing walau form mengirim nilai lain.
- Permission sama dengan simpan (`landing.posts`, `landing.services`, `landing.promos`, `landing.packages`). Route: `POST|PUT /landing-page/{posts|services|promos}/preview`, `.../{id}/preview`, dan `/landing-page/packages/{id}/preview` (method PUT diterima karena form edit memakai `@method('PUT')`).

### Permission

Permission dicek di route (`perm:`), tidak hanya dengan menyembunyikan menu.

| Permission | Akses |
|---|---|
| `landing.view` | Melihat semua halaman Konfigurasi Landing Page |
| `landing.settings` | Mengubah pengaturan |
| `landing.banners` | Mengelola banner |
| `landing.services` | Mengelola layanan tambahan |
| `landing.posts` | Mengelola berita & acara |
| `landing.gallery` | Mengelola galeri |
| `landing.promos` | Mengelola promo |
| `landing.packages` | Mengelola tampilan & status paket |

- Role `superadmin` dan `admin` mendapat semuanya. Role `operator` tidak mendapat apa pun.
- Semua permission ini tampil di grup **Landing Page** di halaman Hak Akses & Audit → Role & Permission, jadi bisa dicentang per role.
- Role kustom, misalnya "Marketing", bisa dibuat di Hak Akses → Role & Permission.
- API key default hanya bisa membaca (`landing.view`).

## 7. Upload gambar

Aturannya ada di `ImageStore`:

- Format hanya JPG, PNG, atau WEBP. Isi file dicek (`image` + `mimes`), tidak cukup dari ekstensinya. SVG ditolak.
- Ukuran maksimal 2 MB, dimensi maksimal 4000 px.
- Disimpan di `storage/app/public/landing/<jenis>/<tahun>/<bulan>/<32 karakter acak>.<ext>`. Nama asli file tidak dipakai.
- Jika ekstensi **GD** aktif, gambar diperkecil (banner maks. 1920 px, lainnya 1280 px) dan di-encode ulang, sehingga metadata EXIF ikut terbuang. GD sudah aktif di XAMPP dev. Di server Debian, pasang `php-gd`. Tanpa GD, file disimpan apa adanya.
- File lama dihapus otomatis saat gambar diganti atau konten dihapus.
- Butuh `php artisan storage:link`. Folder `public/storage` sudah ada.
- Gambar dari editor teks kaya memakai aturan yang sama, disimpan di folder `editor` (lihat 6a).

## 8. Routing, domain, dan cache

- **Produksi:** isi `LANDING_DOMAIN=skytama.com` di `.env`. Situs dilayani di domain itu, sedangkan Billing tetap di domainnya sendiri. Arahkan `www.skytama.com` ke `skytama.com` di web server.
- **Dev** (tanpa `LANDING_DOMAIN`): situs ada di `http://<host-billing>/site`.
- Route publik didaftarkan di `LandingServiceProvider::boot()`, sebelum `routes/web.php`, supaya `/` di domain landing tidak tertangkap redirect `/` → `/dashboard`.
- Karena satu aplikasi, route Billing juga bisa diakses dari domain landing, misalnya `skytama.com/login`. Jika ingin dibatasi, atur di web server (lihat bagian 11).
- `LANDING_PORTAL_URL` (opsional) adalah URL tombol "Login Pelanggan". Default: `/portal/login` di host yang sedang dibuka (bukan `APP_URL`, supaya benar juga saat situs dibuka lewat IP LAN atau port lain).
- **Cache konten** 10 menit (`config/landing.php`) dan dihapus otomatis setiap admin menyimpan. Periode banner, promo, dan berita dihitung setiap request, jadi jadwal tetap tepat.

## 9. API

Detail per route ada di [ROUTES.md](ROUTES.md) bagian Landing page.

**Publik (tanpa login):**

| Endpoint | Isi |
|---|---|
| `GET /api/v1/public/company` | Profil perusahaan (Billing) |
| `GET /api/v1/public/packages` | Semua paket aktif di Billing. Ini sumber harga, bukan katalog website. |
| `GET /api/v1/landing/public/home` | Semua isi halaman utama dalam satu request |
| `GET /api/v1/landing/public/packages`, `/packages/{slug}` | Paket yang ditawarkan di website (Billing + info pemasaran + promo) |
| `GET /api/v1/landing/public/promos`, `/services`, `/gallery?category=` | Konten |
| `GET /api/v1/landing/public/posts?category=&per_page=`, `/posts/{slug}` | Berita |
| `POST /api/v1/landing/public/registrations` | Pendaftaran. Body: `name`, `whatsapp`, `address`, `package_slug`, `location?`, `notes?`. Respons 201: `data.channel` (`gateway` / `whatsapp_link`) dan `data.whatsapp_url`. |

**Admin** (Bearer token Gudang atau `X-API-Key`, dengan permission yang sama seperti web):

- Endpoint: `/api/v1/landing/settings`, `banners`, `packages`, `promos`, `services`, `posts` (`+/{id}/status`), dan `gallery` (`+/{id}/restore`).
- `POST /api/v1/landing/editor-images` (multipart `file`): unggah gambar untuk konten editor, respons `{"location": "/storage/..."}` (lihat 6a). Field `body` / `description` / `extra_info` yang dikirim berupa HTML disanitasi server sebelum disimpan.
- Upload memakai `multipart/form-data`. Untuk mengubah data yang menyertakan file, kirim `POST /{resource}/{id}`, karena PHP tidak membaca file pada PUT multipart.
- Update memakai semantik PUT: kirim semua field. Checkbox yang tidak dikirim (`is_active`) dianggap `false`.

## 10. Test

Lokasi: `tests/Feature/Landing/` (50 test). Cakupannya:

- Halaman publik.
- Harga dari Billing.
- Status paket hidden, aktif, arsip, dan nonaktif di Billing, termasuk memastikan arsip tidak mengubah Billing.
- Periode promo dan banner.
- Status berita; HTML aman di isi berita tampil, yang berbahaya dibuang; teks lama tetap di-escape (`RichContentTest`, `PublicSiteTest`).
- Sanitasi field editor di layanan, promo, dan info paket (web & tampilan publik & API `description_html`).
- Upload gambar editor: lokasi & nama acak, tolak SVG/PHP/file besar/tanpa file, dan permission.
- Pratinjau (`PreviewTest`): tidak menyimpan apa pun, memakai isian form, sanitasi, harga tetap dari Billing, permission, dan tombol di form.
- Field API publik.
- Form daftar dengan gateway aktif, nonaktif, dan gagal.
- Pencegahan injeksi pesan, honeypot, dan rate limit.
- Permission web dan API.
- Upload: file bukan gambar, SVG, file besar, link `javascript:`, dan pembersihan file lama.
- Galeri (arsip, pulihkan, hapus permanen) dan validasi pengaturan.

## 11. Pemasangan

1. Jalankan `php artisan migrate`. Perintah ini membuat tabel `landing_*` dan permission `landing.*` untuk role admin.
2. Jalankan `composer dump-autoload` jika autoload belum diperbarui.
3. Isi `.env`: `LANDING_DOMAIN=skytama.com` (dan `LANDING_PORTAL_URL` bila perlu). Lalu jalankan `php artisan config:clear`.
4. Di web server, arahkan `skytama.com` ke folder `public/` aplikasi yang sama.
5. Di dashboard, buka Konfigurasi Landing Page:
   - Isi nomor WA Admin.
   - Publikasikan paket di Tampilan Paket.
   - Tambahkan banner, layanan, berita, dan galeri.
6. Opsional: pasang `php-gd` di server agar gambar dioptimasi otomatis.
