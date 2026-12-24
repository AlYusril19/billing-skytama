# Panduan Mengatasi Kendala

Ini langkah praktis saat ada error atau perilaku aneh di aplikasi. Struktur kode yang disebut di sini dijelaskan di [ARCHITECTURE.md](ARCHITECTURE.md), dan daftar URL ada di [ROUTES.md](ROUTES.md).

---

## 1. Langkah umum saat ada error

1. **Cek log.** Buka `storage/logs/laravel.log` dan cari baris `local.ERROR` atau `production.ERROR` paling bawah.

```powershell
Get-Content storage\logs\laravel.log -Tail 80
```

```powershell
Select-String -Path storage\logs\laravel.log -Pattern '\.ERROR:' | Select-Object -Last 5
```

2. **Baca pesannya.** Di stack trace, cari baris pertama yang mengarah ke `app/`, bukan `vendor/`. Baris itu biasanya lokasi masalahnya, misalnya `app/Services/Network/RestoreReviewService.php(112)`.
3. **Cocokkan URL dengan kode.** Cari URL halaman di [ROUTES.md](ROUTES.md) untuk menemukan controller-nya, lalu lihat tabel modul di ARCHITECTURE.md untuk service dan test-nya.

```powershell
php artisan route:list --path=network/restore
```

4. **Ulangi kasusnya di test.** Tulis test di folder modulnya, pastikan test itu gagal, baru perbaiki kodenya. Dengan begitu bug yang sama tidak muncul lagi.
5. **Bersihkan cache** setelah mengubah `.env`, config, atau route di server:

```powershell
php artisan optimize:clear
```

Di production, setelah dibersihkan, cache dibangun ulang dengan `php artisan config:cache` dan `php artisan route:cache` (lihat OPERATIONS.md).

## 2. Arti kode HTTP

| Kode | Biasanya karena | Cek |
|---|---|---|
| 401 (API) | Token Gudang kedaluwarsa atau API key salah | Header `Authorization` / `X-API-Key`, `AuthenticateApi` |
| 403 | User tidak punya permission di route itu | Kolom Permission di ROUTES.md, role user di menu Hak Akses |
| Halaman "Belum ada akses" | User Gudang belum diberi role Billing | Menu Hak Akses → User |
| 404 | Data tidak ada, customer sudah diarsipkan, atau urutan route salah | Route statis harus ditulis sebelum `{param}` (lihat ROUTES.md) |
| 419 | Token CSRF habis karena form dibuka terlalu lama | Muat ulang halaman |
| 422 | Validasi gagal atau aturan bisnis menolak (`DomainException`) | Pesan di respons atau flash `error` |
| 429 | Rate limit | Tabel limiter di ARCHITECTURE.md bagian 4 |
| 500 | Bug di kode | `laravel.log` |
| 502 / 503 (login) | Gudang menolak permintaan atau tidak bisa dihubungi | `APP_URL_API`, koneksi ke server Gudang |

## 3. Kendala yang pernah terjadi

| Gejala | Penyebab | Penanganan |
|---|---|---|
| Mitra kirim bukti bayar dari HP: halaman Chrome `ERR_UPLOAD_FILE_CHANGED` ("Your file couldn't be accessed"), tidak ada apa pun di `laravel.log` (produksi, 18 Des 2026) | Chrome Android membaca ulang file saat form dikirim; izin akses foto dari Google Photos / WhatsApp / kamera sudah habis (pindah aplikasi, foto diedit). Ditambah `upload_max_filesize` PHP produksi hanya 2 MB, sedangkan foto HP 2–5 MB | Sejak v0.1.26 `public/assets/js/proof-upload.js` membaca file saat dipilih, memperkecil foto (≤1600 px, JPEG) dan mengirim salinannya; pesan error bukti berbahasa Indonesia. Tetap naikkan `upload_max_filesize = 10M` dan `post_max_size = 12M` di php.ini web server (apache2/fpm, bukan CLI) lalu restart, untuk bukti PDF |
| `/mitras` error 500: `Table 'mitra_invoice_takedowns' doesn't exist`, padahal `migrate:status` tidak ada yang Pending (produksi, 15 Des 2026) | Migration lama `2026_12_16_100000_add_mitra_reseller_menu` diubah di v0.1.13 (tambah tabel takedown, konfigurasi `mitra_prorate_days`, izin `mitras.invoices.takedown`) setelah versi v0.1.12-nya sudah dijalankan di server. Laravel tidak menjalankan ulang migration yang sudah tercatat | Migration baru `2026_12_20_100000_lengkapi_mitra_reseller_takedown` (idempoten) membuat bagian yang hilang: `php artisan migrate --force`. **Jangan ubah migration yang sudah pernah di-deploy; selalu buat migration baru.** |
| `Unknown column 'restore_outstanding'` saat Restore di Review Restore | Nilai hitungan yang ditempel ke model ikut tersimpan oleh `update()` | Nilai itu ditandai dengan `syncOriginalAttributes()` di `BillingStatsService::restoreCandidates`. Pola yang sama wajib dipakai untuk atribut hitungan baru. |
| Throttle 429 muncul di halaman lain setelah banyak aksi di satu halaman | `throttle:N,1` memakai satu kunci untuk semua route | Ganti dengan limiter bernama (`action`, `sensitive`, `notify`). |
| NIK di Excel berubah menjadi `3,5E+15` atau digit terakhir jadi 0 | Excel menyimpan NIK sebagai angka | Isi di template yang kolomnya berformat teks, atau pakai *Paste Values*. Import menolak NIK berbentuk angka. |
| Import customer: "Kolom wajib tidak ditemukan" | Judul kolom di baris 1 diubah atau dihapus | Pakai template terbaru dari halaman Import. Judul tidak membedakan huruf besar/kecil, dan tanda `*` diabaikan. |
| Gagal simpan customer: "sudah dipakai customer lain (termasuk arsip)" | NIK, No. HP, atau NPWP sudah dipakai, termasuk oleh customer di arsip | Cari di menu Arsip. Nomor HP dibandingkan setelah dinormalisasi (`08…` sama dengan `+628…`). |

## 4. Kendala per modul

### Login

- **"Server Gudang tidak dapat dihubungi"**: cek `APP_URL_API` dan apakah server Gudang menyala. Coba juga dengan `Invoke-WebRequest <APP_URL_API>/api/auth/me` dari server Billing.
- **User ter-logout sendiri**: `EnsureGudangSessionValid` mendapati akunnya sudah dinonaktifkan atau tokennya dicabut di Gudang. Lihat Riwayat Aktivitas dengan event `auth.forced_logout` (Sesi diakhiri sistem).
- **Perilaku Gudang sejak Gudang v1.7 (Des 2026)**, tanpa perubahan kode Billing (rincian: `gudang-by-claude/docs/CHANGES_v1.7.md` §C):
  - Token akun Gudang yang statusnya bukan `aktif` ditolak 401 di semua endpoint, termasuk `/api/auth/me`. Billing sudah memperlakukannya sebagai token tidak valid, jadi hasilnya sama: user dikeluarkan.
  - `POST /api/auth/logout` kini benar-benar mencabut token (dulu selalu error 500 di Gudang dan diabaikan oleh `rescue`).
  - Gudang menghapus token yang **tidak dipakai lebih dari 60 hari** (`token:prune-idle`). Petugas yang lama tidak membuka aplikasi mobile akan diminta login ulang (401), bukan error.
- **User keluar sendiri setelah ditinggal**: itu logout otomatis karena tidak ada aktivitas selama `SESSION_IDLE_TIMEOUT` menit (bawaan 10). Event `auth.idle_logout`, dengan `meta.source` `browser` (hitung mundur di layar) atau `server` (tab ditutup, JS tidak jalan, laptop tidur). Dashboard yang hanya dibiarkan terbuka tetap dianggap tidak aktif. Ubah batasnya di `.env`, lalu `php artisan config:cache`.
- **Terlalu banyak percobaan login**: `LoginRateLimiter` menahan email dan IP itu sementara.

### Generate tagihan

- **Tagihan tidak terbuat**: cek apakah scheduler berjalan (OPERATIONS.md), periode sudah dibuat dan belum ditutup, dan layanan berstatus `active`. Generate bersifat idempoten, jadi layanan yang sudah punya tagihan di periode itu memang dilewati.
- **Generate manual**: lewat menu Penagihan → Periode & Generate, atau jalankan:

```powershell
php artisan billing:generate-monthly --help
```

### Pembayaran online (Duitku)

- **Sudah bayar tapi tagihan belum lunas**: callback mungkin tidak sampai. Cek `online_payments` dan log `Callback duitku ...`. Tombol **Cek Status** di menu Penagihan → Pembayaran Online, atau `php artisan payments:sync-online`, akan menanyakan status ke Duitku.
- **Log "signature tidak valid" atau "nominal berbeda"**: callback ditolak dengan sengaja. Cek `DUITKU_MERCHANT_CODE` / `DUITKU_API_KEY`, atau mungkin ada percobaan callback palsu.
- **Mode uji atau produksi**: diatur dengan `DUITKU_SANDBOX`. Callback harus bisa dijangkau dari internet (lihat OPERATIONS.md).

### Notifikasi WhatsApp / Telegram

- **Pesan tidak terkirim**: cek menu Notifikasi. Status `pending` berarti scheduler `notifications:dispatch` belum jalan atau sekarang di luar jam 07:00–21:00. Status `failed` disertai pesan error dari provider.
- **Pesan hanya muncul di `laravel.log`**: driver masih `log`. Ubah `WHATSAPP_DRIVER` atau `TELEGRAM_DRIVER` di `.env`.
- **Customer tidak menerima pesan**: nomor HP tidak valid, misalnya dummy `DUMMY-<id>` dari proses pembersihan duplikat.

### Jaringan MikroTik

- **Tindakan tertahan di `pending_approval`**: tindakan itu butuh persetujuan pengguna dengan izin `network.actions.approve`.
- **Tindakan `failed`**: buka detail tindakan di menu Jaringan → Tindakan Jaringan. Log per langkah ada di `network_action_logs`. Router mati akan dicoba ulang oleh `network:process-actions`. Kalau router menolak, tindakan tidak diulang.
- **Status layanan tidak berubah padahal tindakan berhasil**: status baru berubah setelah profil PPPoE di router **terverifikasi**. Cek worker antrian `network` (OPERATIONS.md: systemd atau scheduler worker).
- **Restore ditolak "belum dipetakan ke PPPoE secret"**: `services.routeros.require_mapping` aktif. Petakan layanan di menu Jaringan → Pemetaan PPPoE.

### Portal pelanggan

- **Pelanggan tidak bisa login**: cek status akun di menu Pelanggan → Portal Pelanggan. Pastikan juga customernya tidak diarsipkan.
- **Link aktivasi atau reset tidak berlaku**: token sudah kedaluwarsa atau sudah dipakai. Kirim ulang undangan.

### Penagihan kolektif

- **Menu "Tugas Saya" tidak muncul**: user belum terdaftar aktif di Petugas & Tim. Permission saja tidak cukup, dan admin maupun superadmin memang tidak melihat menu ini.
- **User tidak bisa ditunjuk sebagai petugas**: user punya hak pembayaran atau pengesahan (`payments.create`, `collection.approve-payment`, `payments.verify`, `payments.manage`, `payments.reconcile`). Ini disengaja; lihat [permissions/README.md](permissions/README.md) bagian 3.
- **Setoran sudah dicatat tetapi tagihan belum lunas**: setoran petugas baru menjadi pembayaran setelah disahkan di menu Pengesahan Setoran.
- **Aplikasi offline menolak input baru**: perangkat belum sinkron lebih dari `COLLECTION_OFFLINE_MAX_HOURS` jam (bawaan 24). Sambungkan ke internet lalu sinkronkan.
- **PWA tidak bisa dipasang, atau APK rilis tidak mau terhubung**: server harus HTTPS.
- **Item sinkron masuk "konflik"**: misalnya tagihan sudah dibayar lewat jalur lain, atau penugasan sudah pindah. Periksa di menu Penagihan Kolektif → Sinkronisasi Offline. Rincian ada di [COLLECTION.md](COLLECTION.md) bagian 10.

### Saldo awal (migrasi)

- **"Total sisa tagihan tidak sama dengan total kontrol"**: ada baris yang salah atau terlewat, atau rekap pembukuan lama keliru. Bandingkan rekap per bulan di pratinjau dengan rekap lama.
- **"Layanan ini sudah punya tagihan … di bulan …"**: bulan itu sudah ditagih di Billing, atau sudah ada di batch lain. Hapus baris itu dari file.
- **"Customer ini juga punya tunggakan di file"**: satu pelanggan tidak boleh punya tunggakan dan saldo sekaligus. Kurangi tunggakannya dengan saldo di pembukuan lama, lalu tulis satu jenis saja.
- **Batch tidak bisa dibatalkan**: sudah ada pembayaran, setoran, penugasan, atau saldo yang terpakai. Perbaiki tagihan satu per satu (batalkan tagihan dengan alasan, atau catat penyesuaian).
- **Tagihan `MIG…` tidak berubah setelah suspend, kompensasi, atau ubah paket**: ini disengaja. Nominalnya berasal dari pembukuan lama.

## 5. Perbaikan langsung di database

Hindari mengubah database secara manual. Kalau terpaksa:

1. Ambil backup dulu, misalnya dengan `mysqldump`, dan simpan di `storage/app/backups/` (folder ini tidak ikut git).
2. Lakukan perubahan lewat migration atau perintah artisan supaya bisa diulang di server lain.
3. Catat di audit memakai `AuditLogger::record(...)` supaya jejaknya tetap ada.
4. Jangan pernah menyentuh database lama `billing`. Kerja hanya di `by_claude_billing`.

## 6. Masalah yang diketahui (belum diperbaiki)

Hasil audit dokumentasi 29 Nov 2026. Masalah di bawah ini **belum diubah di kode**, karena tugas dokumentasi tidak boleh mengubah kode.

| # | Masalah | Dampak | Saran |
|---|---|---|---|
| 1 | Konfigurasi `service_prefix` (nilai `SRV`) tidak dipakai. Nomor layanan selalu `SVC000001` (`CodeGenerator`, `CustomerServiceService`). | Admin mengira prefix bisa diubah | Pakai konfigurasi itu, atau sembunyikan dari menu Konfigurasi. Perlu keputusan pemilik. |
| 2 | Label permission `services.first-billing` masih menyebut "bulan berikutnya", padahal kebijakan `full_next` disembunyikan. | Label membingungkan | Ubah label saat kebijakan dipastikan. |
| 3 | Deposit lewat transfer tidak menyimpan bank pengirim, berbeda dengan pembayaran tagihan. | Rekonsiliasi deposit transfer manual | Tambah kolom bank di deposit (perlu migration). |
| 4 | Tabel `customer_files` dan model `CustomerFile` ada, tetapi tidak ada fitur unggah dokumen customer. | Tabel kosong | Putuskan: bangun fiturnya atau biarkan. |
| 5 | Sekitar 255 file (Phase 11–13, keuangan, kolektif, revisi pembayaran, aplikasi offline) **belum di-commit**. | Risiko kehilangan pekerjaan; server tidak bisa di-deploy dari git | Commit bertahap per fitur setelah ditinjau. |
| 6 | Nama migration bertanggal 1–4 Des 2026, setelah tanggal kerja sebenarnya. | Hanya kosmetik, urutan tetap benar | Jangan diganti nama bila sudah dijalankan di server. |
| 7 | Database dev berisi data dummy kolektif (catatan "Dummy uji kolektif"). | Bisa terbawa bila dump dev dipakai sebagai data awal production | Jangan memakai dump dev untuk production. |
| 8 | `ROADMAP.md` terakhir diperbarui Juli 2026. Tabel progresnya tidak sesuai kondisi sekarang. | Menyesatkan | Pakai [changelog/CHANGELOG.md](changelog/CHANGELOG.md) untuk status terkini. |
| 9 | Trigger penolak UPDATE/DELETE di `audit_logs` bisa dilewati user database ber-hak `TRIGGER`/`SUPER` (misalnya `root`). | Audit bisa diubah oleh admin database | Pakai user database aplikasi terbatas di production. |
| 10 | Aplikasi kolektif PWA/APK belum punya test otomatis di sisi JavaScript, dan belum ada bukti uji di printer Bluetooth fisik. | Regresi tidak terdeteksi | Uji lapangan terkontrol sebelum dipakai semua petugas. |

### Sisa pekerjaan API finance & pembatalan transaksi (24 Des 2026)

Kodenya selesai (v1.8.0). Aturan lengkap: [PAYMENTS.md](PAYMENTS.md) §5b dan [API-FINANCE-V1.md](API-FINANCE-V1.md) §8.

**Sebelum dipakai di production**

| # | Yang harus dilakukan | Alasan |
|---|---|---|
| A1 | ~~Commit API finance dan pembatalan transaksi.~~ Selesai: rilis v1.8.0. | `docs/Doc Billing.zip` (salinan lama folder docs, 17 Des) sengaja tidak ikut di-commit. |
| A2 | Backup database, lalu `php artisan migrate`. | Migration `2026_12_24_100000` dan `2026_12_24_110000` baru jalan di `by_claude_billing`. |
| A3 | Coba lewat web dengan login: admin mengajukan, superadmin / owner menyetujui dan menolak, minimal satu untuk tiap jenis. | Baru diuji lewat test otomatis, transaksi yang digulung balik di MariaDB dev, dan tampilan halaman. Alur klik setelah login belum dicoba. |
| A4 | Putuskan zona waktu, lalu jalankan `php artisan finance:cek` di server. | `APP_TIMEZONE=UTC` membuat transaksi kasir pukul 00.00-07.00 WIB tercatat sehari sebelumnya. Mengganti ke `Asia/Jakarta` menggeser jam data lama 7 jam, jadi jangan langsung diganti di server yang sudah berisi data. Perlu keputusan pemilik. |
| A5 | Buat ulang APK kolektif (`mobile/kolektif`) dan bagikan ke petugas. | `app.js` dan `escpos.js` berubah. APK lama belum menampilkan label "Dibatalkan" dengan benar; versi web sudah benar. |

**Perbaikan kode yang tersisa**

| # | Masalah | Saran |
|---|---|---|
| B1 | `PortalPaymentTest::test_portal_api_login_billing_pay_and_isolation` tidak memalsukan Gudang. Token portal yang dipakai ke `/api/v1/billings` diteruskan ke Gudang sungguhan, sehingga kadang gagal (503, seharusnya 401) bila Gudang lambat. | Palsukan Gudang (balasan 401) di test itu, seperti `AuthApiTest`. |
| B2 | 9 test di `OfflineSyncTest` dan 1 di `LocationAndNotificationTest` gagal bila dijalankan sekitar 1 jam setelah 00.00 UTC (07.00-08.00 WIB): data uji memakai "30 menit / 1 jam lalu" yang jatuh ke hari kemarin. Di luar jam itu lulus. | Kunci waktu uji dengan `$this->travelTo(...)` ke siang hari. |

**Batasan yang disengaja (bukan bug)**

- Tidak bisa dibatalkan: Duitku, saldo awal / penyesuaian, pembayaran tagihan yang pernah disesuaikan dan uangnya sudah dipindah ke saldo, kelebihan bayar lama tanpa `receipt_group`, refund layanan lama tanpa rincian.
- Pembatalan hanya bisa diajukan lewat web, belum ada endpoint API.
- Data lama yang kas / rekeningnya kosong tidak dilengkapi (keputusan pemilik); `finance:cek` tetap menampilkannya sebagai peringatan.
