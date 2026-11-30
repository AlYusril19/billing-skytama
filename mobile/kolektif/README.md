# Skytama Kolektif (APK petugas penagihan)

Aplikasi Android untuk petugas kolektif: bekerja penuh **offline**, sinkron aman ke Skytama Billing,
dan **cetak kwitansi langsung ke printer thermal Bluetooth 58mm** tanpa aplikasi pihak ketiga.

Dibangun dengan **Capacitor 7**. Logika offline (antrean, sinkron idempotent, tampilan) memakai berkas
yang sama dengan PWA web: `public/assets/js/kolektif/app.js`. Bagian khusus APK ada di `src/` dan
plugin Java `android/app/src/main/java/id/skytama/kolektif/KolektifNativePlugin.java`.

## Struktur

| Berkas | Isi |
|---|---|
| `src/index.html` | Shell app (CSP ketat, tanpa CDN) |
| `src/native.js` | Login Gudang, token di Keystore, enkripsi data lokal, PIN/sidik jari, kunci otomatis, cetak |
| `src/escpos.js` | Penyusun kwitansi ESC/POS 58mm (32 kolom) + QR opsional |
| `scripts/build-web.mjs` | Menyusun `www/` (src + aset bersama dari `public/`) & `capacitor.config.json` |
| `android/` | Proyek Android (Gradle). Plugin native, manifest, konfigurasi jaringan |

## Keamanan

| Lapisan | Penerapan |
|---|---|
| Login | Akun Gudang lewat `POST /api/v1/auth/login`. Password tidak disimpan. Token Bearer disimpan terenkripsi AES-256-GCM dengan kunci **Android Keystore** (tidak bisa diekspor). |
| Data lokal | IndexedDB berisi data **terenkripsi AES-256-GCM** (tugas, pelanggan, antrean, foto). Kunci acak per HP disimpan di Keystore. |
| Buka app | **PIN 6 angka** (PBKDF2-SHA256 150.000 iterasi, PIN mudah ditebak ditolak) atau **sidik jari** (BIOMETRIC_STRONG). Terkunci otomatis setelah 2 menit di latar belakang, atau lewat menu *Kunci app*. 5x salah PIN → token & PIN dihapus, wajib login ulang (antrean tetap aman & terkirim setelah login). |
| Perangkat | Build rilis menolak **HP root** (su, Magisk/SuperSU, test-keys) dan **emulator**. Build rilis memblokir **screenshot/rekam layar** (FLAG_SECURE). |
| Backup | `allowBackup=false`, data tidak ikut backup cloud / transfer perangkat. |
| Jaringan | Build rilis **hanya HTTPS** (cleartext ditolak, server wajib `https://`). Build debug boleh HTTP untuk uji LAN/emulator. |
| WebView | CSP tanpa skrip eksternal; debugging WebView mati di rilis. |
| Batas offline | Bila tidak sinkron lebih dari `COLLECTION_OFFLINE_MAX_HOURS` (bawaan 24 jam, dari server), input baru ditolak sampai sinkron. |
| Server | Aturan server tetap berlaku: petugas aktif, penugasan cocok, outstanding dihitung ulang, idempotent per `client_uuid`, konflik masuk pemeriksaan admin. Billing baru lunas setelah setoran disahkan. |

## Kwitansi cetak (58mm)

- Setelah menyimpan setoran, kwitansi tercetak otomatis (bisa dimatikan di menu *Printer*), dan bisa dicetak ulang dari baris catatan (*Cetak*; tertulis "CETAK ULANG ke-N").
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
