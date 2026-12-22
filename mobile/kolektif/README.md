# Skytama Kolektif (APK petugas penagihan & kasir)

Aplikasi Android Skytama Billing dengan **dua mode**, dipilih otomatis oleh server setelah login:

| Login sebagai | Mode | Koneksi | Pembayaran |
|---|---|---|---|
| Petugas kolektif aktif | **Kolektif** | Boleh **offline** (sinkron nanti) | Setoran **pending** → disahkan admin/operator |
| Punya izin `cashier.operate` (kasir, admin, superadmin, operator, role lain yang diberi izin kasir) | **Kasir** (loket) | **Wajib online** | **Langsung sah** (sama dengan loket web) |
| Lainnya | — | — | Ditolak: "tidak punya akses aplikasi" |

Petugas kolektif aktif selalu masuk mode kolektif walau juga punya izin kasir. Mode ditentukan
`GET /api/v1/mobile/profile`; mode terakhir disimpan aman di HP agar mode kolektif tetap bisa dibuka offline.
Kedua mode **cetak kwitansi langsung ke printer thermal Bluetooth 58mm** tanpa aplikasi pihak ketiga.

Dibangun dengan **Capacitor 7**. Logika offline (antrean, sinkron idempotent, tampilan) memakai berkas
yang sama dengan PWA web: `public/assets/js/kolektif/app.js`. Bagian khusus APK ada di `src/` dan
plugin Java `android/app/src/main/java/id/skytama/kolektif/KolektifNativePlugin.java`.

## Struktur

| Berkas | Isi |
|---|---|
| `src/index.html` | Shell app (CSP ketat, tanpa CDN) |
| `src/native.js` | Login Gudang, token di Keystore, enkripsi data lokal, PIN/sidik jari, kunci otomatis, cetak |
| `src/cashier.js` | Mode kasir (online): cari pelanggan, pilih tagihan, uang diterima/kembalian/deposit, bayar, kwitansi, kas hari ini, printer |
| `public/assets/js/kolektif/escpos.js` (disalin ke `www/` saat build) | Penyusun struk ESC/POS 58mm (32 kolom): kolektif (`receipt`), kasir (`cashierReceipt`), tes cetak, logo raster, QR opsional; juga `render()` untuk pratinjau di web |
| `scripts/build-web.mjs` | Menyusun `www/` (src + aset bersama dari `public/`) & `capacitor.config.json` |
| `android/` | Proyek Android (Gradle). Plugin native, manifest, konfigurasi jaringan |

## Keamanan

| Lapisan | Penerapan |
|---|---|
| Login | Akun Gudang lewat `POST /api/v1/auth/login` dengan `application=mobile`: token HP **terpisah** dari login web Billing (`billing`), jadi login di web tidak mencabut sesi HP dan sebaliknya. Password tidak disimpan. Token Bearer disimpan terenkripsi AES-256-GCM dengan kunci **Android Keystore** (tidak bisa diekspor). |
| Data lokal | IndexedDB berisi data **terenkripsi AES-256-GCM** (tugas, pelanggan, antrean, foto). Kunci acak per HP disimpan di Keystore. |
| Buka app | **PIN 6 angka** (PBKDF2-SHA256 150.000 iterasi, PIN mudah ditebak ditolak) atau **sidik jari** (BIOMETRIC_STRONG). Papan angka di layar + tombol sidik jari. Terkunci otomatis setelah 2 menit di latar belakang, atau lewat *Akun → Kunci app sekarang*. 5x salah PIN atau *Lupa PIN* → token & PIN dihapus, wajib login ulang (antrean tetap aman & terkirim setelah login). **Token kedaluwarsa / dicabut server (401) hanya meminta login password ulang; PIN tidak dihapus** dan tidak perlu dibuat ulang. Ganti akun di HP yang sama → PIN lama dihapus, akun baru membuat PIN sendiri. |
| Perangkat | Build rilis menolak **HP root** (su, Magisk/SuperSU, test-keys) dan **emulator**. Build rilis memblokir **screenshot/rekam layar & pratinjau di daftar app terbaru** (FLAG_SECURE). |
| Backup | `allowBackup=false`, data tidak ikut backup cloud / transfer perangkat. |
| Jaringan | Build rilis **hanya HTTPS** (cleartext ditolak, server wajib `https://`). Build debug boleh HTTP untuk uji LAN/emulator. |
| WebView | CSP tanpa skrip eksternal; debugging WebView mati di rilis. |
| Batas offline | Bila tidak sinkron lebih dari `COLLECTION_OFFLINE_MAX_HOURS` (bawaan 24 jam, dari server), input baru ditolak sampai sinkron. |
| Server | Aturan server tetap berlaku: petugas aktif, penugasan cocok, outstanding dihitung ulang, idempotent per `client_uuid`, konflik masuk pemeriksaan admin. Billing baru lunas setelah setoran disahkan. |

## Mode kasir (wajib online)

- Alur: **cari pelanggan** (nama / alias / kode / No. HP / desa) → **pilih tagihan** (semua terpilih, jatuh tempo terlama dulu) → **uang diterima** (tombol uang pas / 50rb / 100rb / 200rb) → kembalian atau **titip deposit** (hanya bila semua tagihan dipilih) → konfirmasi → **Bayar** → kwitansi `KWK-yymmdd-nnnn` tercetak otomatis.
- Server: `CashierService` yang sama dengan loket web → `PaymentService::record()` langsung (billing lunas seketika) + audit `cashier.payment`.
- **Tidak bisa bayar dua kali**: setiap transaksi membawa `client_uuid`. Bila sinyal putus setelah server menyimpan, tombol berubah jadi *Kirim ulang (aman, tidak dobel)* dengan UUID yang sama → server mengembalikan kwitansi yang sama (`cashier_receipts.client_uuid` unik, audit `cashier.payment_duplicate`).
- **Transaksi belum pasti bertahan walau app ditutup**: sebelum dikirim, transaksi (UUID + isian) disimpan di penyimpanan aman HP (`cashier_pending`). Selama belum selesai, isian dikunci, transaksi baru & keluar akun diblokir, dan beranda menampilkan *Ada pembayaran belum pasti → Selesaikan*. Layar penyelesaian memeriksa `GET /api/v1/cashier/payments/{uuid}`: **sudah tersimpan** → kwitansi ditampilkan (tidak perlu bayar lagi); **belum** → *Kirim sekarang* (UUID sama, aman) atau *Batalkan* (uang dikembalikan ke pelanggan). Ditolak server (422, mis. tagihan sudah dibayar di loket lain) → transaksi dibuang; 5xx/429 → tetap belum pasti.
- **Offline = terkunci**: layar penuh "Kasir wajib online" (cek ulang tiap 15 detik / saat jaringan kembali). Tidak ada data pelanggan atau transaksi kasir yang disimpan di HP.
- **Wajib di area kantor** (hanya role `kasir-magang`; kasir lain bebas lokasi): profil `cashier_location_required=true` → app membaca GPS (termasuk tanda *mock location*) dan memanggil `POST /api/v1/cashier/location` saat dibuka, saat kembali ke depan, dan tiap 3 menit. Di luar area → layar penuh "Di luar area kantor" (Kas hari ini, kwitansi, printer & keluar tetap bisa dibuka). Setiap `POST /api/v1/cashier/payments` membawa lokasi terbaru; server tetap memutuskan (422 `errors.location`).
- **Layar izin** (sejak 1.6.1): setelah login/PIN, bila ada izin yang belum aktif muncul daftar *Izin lokasi*, *Lokasi / GPS HP*, *Notifikasi*, *Bluetooth (printer)* dengan tombol per baris (`permissionStatus`, `requestPermission`, `openSettings` di plugin). Bila Android tidak lagi menampilkan dialog (pernah ditolak), tombol membuka Pengaturan aplikasi; status dibaca ulang saat kembali ke app. Lokasi & GPS **wajib** untuk kasir yang terkena kunci kantor (tombol *Lanjut* terkunci sampai aktif); lainnya disarankan dan layar hanya tampil sekali. Layar "Di luar area kantor" juga punya tombol *Izinkan akses lokasi* / *Nyalakan lokasi HP*. Lembar Akun: *Izin aplikasi* membuka pengaturan izin.
- **Kas hari ini**: transaksi & uang di laci milik kasir sendiri (pemegang `cashier.report` melihat semua kasir).
- API: `GET /api/v1/cashier/customers?q=`, `GET /api/v1/cashier/customers/{id}`, `POST /api/v1/cashier/payments`, `GET /api/v1/cashier/payments/{uuid}`, `GET /api/v1/cashier/receipts/{id}`, `GET /api/v1/cashier/report`.

## Pembaruan wajib (blokir versi lama)

Admin mengatur di web **Konfigurasi → Aplikasi Kolektif (APK)** (`/configurations/aplikasi-kolektif`, izin `configurations.manage`):

1. **Unggah APK rilis terbaru** + nomor versinya (mis. `1.5.1`). File disimpan privat di `storage/app/private/kolektif-apk/`, disajikan di **`/unduh/kolektif`** (tanpa login; APK tetap butuh akun Gudang). Unggahan baru menggantikan file lama.
2. **Versi minimum**. APK di bawahnya ditolak server dengan **HTTP 426** di login & seluruh API ber-token (`kolektif.version` middleware, `App\Services\Mobile\KolektifAppService`). Tidak bisa diisi lebih tinggi dari versi APK yang diunggah. Kosong = tidak dibatasi.

Pengenalan APK: header `X-Kolektif-Version` (APK ≥ 1.5.1, juga dari layanan latar Java), origin WebView `http://localhost`, atau User-Agent `Dalvik/` (layanan latar APK lama). **APK ≤ 1.5.0 tidak mengirim versi** → dianggap lama dan tertolak begitu versi minimum diisi. Web Billing, PWA & klien API lain tidak terpengaruh.

Di HP:
- **APK ≥ 1.5.1**: layar penuh *Perbarui aplikasi* (versi Anda / minimal / terbaru) + tombol **Unduh versi terbaru** (dibuka di browser HP, hanya link di server yang sama) + *Coba lagi*. Bila ada versi lebih baru tapi belum wajib: titik merah di menu *Akun* + kartu *Versi X tersedia → Unduh*.
- **APK lama**: login menampilkan pesan server (berisi link unduhan); bila masih login, app terbuka dengan data tersimpan tetapi semua kiriman ke server gagal dengan pesan yang sama.
- **Antrean tidak hilang**: respons 426 membuat item tetap *pending*; transaksi kasir yang belum pasti tetap tersimpan. Pasang APK baru **di atas** yang lama (tanda tangan sama) → data, PIN & antrean tetap, lalu terkirim otomatis.

Urutan rilis yang aman: build APK rilis → unggah di web (tanpa mengubah versi minimum) → bagikan link → setelah petugas memperbarui, isi versi minimum. Server mencatat versi tiap HP lewat heartbeat (`app_version`) di halaman status sinkron.

## Tampilan & navigasi

- **Navigasi bawah**: kolektif *Beranda · Antrean · Printer · Akun*; kasir *Transaksi · Kas · Printer · Akun*. Header menampilkan nama & mode.
- **Akun** (lembar dari bawah): nama, mode, **versi aplikasi**, server, status notifikasi & bertugas, tips Xiaomi, *Kunci app sekarang*, *Keluar dari akun*. Versi juga tampil di bawah layar login/PIN (`v1.5.0`, build debug ditandai *uji*). Sumber versi: `package.json` → `KOLEKTIF_CONFIG.version` & `versionName` Gradle.
- **Tombol Kembali Android**: menutup lembar/menu yang terbuka → halaman sebelumnya → di beranda / layar login/PIN app **diminimalkan** (tidak ditutup; sesi, antrean & layanan bertugas tetap jalan). Diatur `MainActivity` + `window.KolektifBack()`.
- **Bertugas dilanjutkan**: bila HP restart / app dimatikan sistem saat sesi bertugas aktif, layanan lokasi dijalankan lagi saat app dibuka (bila izin lokasi masih ada).
- **Tema**: selalu terang (tidak ikut mode gelap HP agar warna struk/angka tetap terbaca), status bar ungu brand, splash ungu dengan ikon struk (Android 12+ memakai `drawable-nodpi/splash_icon.png`).
- **Android 15**: `values-v35` memakai `windowOptOutEdgeToEdgeEnforcement` dan Capacitor `adjustMarginsForEdgeToEdge: 'auto'` agar header & navigasi bawah tidak tertutup status bar / gesture bar.

## Notifikasi & lokasi (mode kolektif)

- **Notifikasi HP tanpa Firebase**: `NotificationPollWorker` (WorkManager, ±15 menit, juga saat app tertutup) dan cek tiap menit saat app dibuka → notifikasi Android kanal *Tugas & pemberitahuan*. Isinya dari Pusat Notifikasi server (penugasan, perpindahan pelanggan, PIC desa, persetujuan cetak ulang, dll.). Notifikasi tugas memicu sinkron otomatis. Di Xiaomi/MIUI: aktifkan **Autostart** & baterai **Tanpa batasan**.
- **Geotag**: saat menyimpan laporan, app mengambil lokasi GPS (≤10 detik, posisi segar < 2 menit dipakai langsung) dan menyertakannya di transaksi. Bila GPS mati / izin ditolak, laporan tetap tersimpan tanpa koordinat.
- **Bertugas**: kartu *Mulai bertugas* / *Selesai* di beranda. Selama bertugas, `DutyLocationService` (layanan latar depan, tipe lokasi) mengambil lokasi tiap N menit (dari server, bawaan 10), menyimpannya terenkripsi, dan mengirimnya saat online (urutan: mulai sesi → titik → akhir sesi; semua idempotent). Notifikasi "Bertugas — lokasi dibagikan" selalu tampil dan tidak bisa disembunyikan. Keluar dari app otomatis mengakhiri sesi bertugas.
- Izin Android yang diminta saat pertama dipakai: Lokasi (saat simpan laporan / mulai bertugas), Notifikasi (Android 13+), Perangkat di sekitar (printer).

## Kwitansi cetak (58mm)

- **Desain diatur admin di web**: *Sistem → Desain Struk 58mm* (`/configurations/struk`, izin `configurations.manage`): logo (diubah server menjadi gambar 1-bit untuk printer, lebar kecil/sedang/besar, mode foto), nama usaha & ukurannya, baris kop, judul & gayanya (blok hitam / besar / tebal), garis pemisah, gaya total, label (Tanggal, TOTAL, Tunai, Kembali, …), teks penutup, catatan kwitansi sementara. Pratinjau di halaman itu memakai penyusun ESC/POS yang sama dengan APK.
- Desain ikut terkirim ke APK lewat snapshot kolektif & profil kasir (`receipt_design`, tanpa path file server) dan tersimpan di HP, jadi struk offline juga memakai desain terbaru. Desain yang sama dipakai struk 58mm web (loket kasir & kwitansi admin).

- **Aturan cetak ulang sama dengan web** (`ReceiptPrintGuard`): cetak pertama bebas; cetak ulang maks. **3x di hari transaksi**, selebihnya **persetujuan admin** (APK menawarkan kirim permintaan + alasan). APK minta izin lewat `POST /api/v1/receipts/print` sebelum mencetak; permintaan lewat `POST /api/v1/receipts/reprint-requests`. Semua cetak tercatat di riwayat cetak & audit yang sama dengan web.
- **Kasir**: setiap cetak (termasuk pertama) lewat izin server.
- **Kolektif**: cetak **pertama** boleh offline (kwitansi SEMENTARA). Cetak **ulang** hanya setelah catatan tersinkron & online; cetak offline sebelumnya dicatat server sebagai cetak asli (`local_prints`) agar hitungan cetak ulang benar.

- Setelah menyimpan setoran / pembayaran, kwitansi tercetak otomatis (bisa dimatikan di menu *Printer*); cetak ulang tertulis "CETAK ULANG ke-N" (nomor dari server).
- Saat offline kwitansi berstatus **SEMENTARA** dengan nomor lapangan `KS<id petugas>-<yymmdd>-<4 karakter>`. Nomor ini ikut terkirim dan disimpan server (`collection_visits.client_receipt_code`), tampil di daftar pengesahan setoran & kwitansi web. Setelah sinkron, cetak ulang menampilkan **nomor resmi** `KW-...`.
- Isi: identitas perusahaan (dari Konfigurasi), nomor, tanggal, pelanggan, periode/invoice, nominal, metode, sisa tagihan, keterangan, petugas, catatan "sah setelah disahkan kantor", QR nomor (opsional).
- Printer harus dipasangkan (pair) dulu di Pengaturan Bluetooth HP, lalu dipilih di menu *Printer* → *Tes cetak*.

## Build

Prasyarat (sudah dipasang di laptop dev): Node 18+, JDK 21 (`%USERPROFILE%\.jdks\jdk-21*`), Android SDK Platform 35 + Build-Tools 35.

```powershell
cd mobile\kolektif
npm install
$env:JAVA_HOME = (Get-ChildItem "$env:USERPROFILE\.jdks\jdk-21*")[0].FullName
$env:ANDROID_HOME = "$env:LOCALAPPDATA\Android\Sdk"
```

**APK debug** (uji; server bawaan `http://10.0.2.2:8082` = laptop dari emulator, bisa diganti di layar login):

```powershell
npm run apk:debug
```

Hasil: `android\app\build\outputs\apk\debug\app-debug.apk`.

**APK rilis** (untuk petugas; wajib HTTPS & keystore penandatangan):

```powershell
$env:KOLEKTIF_SERVER = "https://billing.domain-anda.id"
node scripts/build-web.mjs --release --lock-server
npx cap sync android
cd android; .\gradlew.bat assembleRelease
```

Penandatanganan rilis memakai `android/keystore.properties` (tidak di-commit):

```properties
storeFile=C:/path/aman/skytama-kolektif.jks
storePassword=...
keyAlias=kolektif
keyPassword=...
```

Simpan keystore & password di tempat aman: tanpa keystore yang sama, pembaruan APK tidak bisa dipasang di atas versi lama.

Keystore rilis yang dipakai (dibuat 2026-11-29, RSA 4096, berlaku ±27 tahun):

| | |
|---|---|
| File | `%USERPROFILE%\.skytama-keys\skytama-kolektif-release.jks` (di luar repo) |
| Alias | `kolektif` |
| Password | di `%USERPROFILE%\.skytama-keys\BACA-SAYA.txt` dan `android/keystore.properties` (keduanya tidak di-commit) |
| SHA-256 sertifikat | `F1:FC:8E:39:31:57:41:F0:38:61:68:24:31:26:D7:EF:C9:64:05:67:B5:F0:7B:07:AE:5D:12:66:98:34:B6:19` |

Cek tanda tangan APK: `apksigner verify --print-certs app-release.apk` → SHA-256 harus sama dengan di atas.

Catatan: APK rilis dan debug punya tanda tangan berbeda — copot versi debug dulu sebelum memasang rilis di HP yang sama (data lokal ikut terhapus, jadi pastikan antrean sudah 0).

## Distribusi

Pasang APK rilis ke HP petugas (sideload). Setelah pasang: login → buat PIN → tunggu tugas terunduh → menu *Printer* → pilih printer → *Tes cetak*.
