# Testing & Debugging

## 1. Hasil terakhir (bukti)

| Tanggal | Perintah | Hasil |
|---|---|---|
| 25 Des 2026 (setelah tanggal kasir WIB) | `php artisan test`, dibagi 3 proses | **759 passed, 6.602 assertions, 0 failed**. Kasir pukul 00.30 WIB tanggal 1 juga dicoba di MariaDB dev dalam transaksi yang digulung balik. |
| 24 Des 2026 (setelah pembatalan semua transaksi) | `php artisan test`, dibagi beberapa proses | **755 test lulus**, satu di antaranya (`PortalPaymentTest`, sudah diperbaiki 25 Des) baru lulus saat diulang. Setelah perubahan kecil terakhir hanya test terkait yang dijalankan ulang: 69 passed. |
| 3 Des 2026 (setelah balas, bahas data, pesan suara) | `php artisan test` | **511 passed, 3.705 assertions, 0 failed**. Durasi 307 detik. Tampilan balasan, kartu data, pemutar, dan bar balas diperiksa di browser (desktop dan 375 px). Perekam diuji dengan sumber audio sintetis: Opus 16 kbps menghasilkan 14 kbps (±105 KB/menit), header WebM sesuai pemeriksaan server. |
| 3 Des 2026 (setelah status online & enkripsi chat) | `php artisan test` | **506 passed, 3.652 assertions, 0 failed**. Durasi 167 detik. Status online diperiksa di browser (desktop dan 375 px). Migration enkripsi dijalankan di DB dev: 36 pesan & 3 gambar lama terenkripsi dan tetap terbaca lewat aplikasi. |
| 3 Des 2026 (setelah gambar di chat) | `php artisan test` | **502 passed, 3.621 assertions, 0 failed**. Durasi 180 detik. Kompresi di browser dicek manual: foto 10,7 MB (noise, kasus terburuk) → 232 KB, foto 8,8 MB → 12 KB; pratinjau di 375 px rapi. |
| 3 Des 2026 (setelah Diskusi & Pesan) | `php artisan test` | **499 passed, 3.591 assertions, 0 failed**. Durasi 360 detik. Setelah perbaikan kecil tampilan, `DiscussionAndChatTest`, `NotificationCenterTest`, `LiveUiTest`, `PageSmokeTest` dijalankan ulang: **85 passed**. Halaman diskusi & chat diperiksa di browser (desktop dan 375 px). |
| 30 Nov 2026 (setelah Notification Center) | `php artisan test` | **482 passed, 3.485 assertions, 0 failed**. Durasi 236 detik. Setelah panduan `12-notifikasi.md` didaftarkan, `LiveUiTest`, `NotificationCenterTest`, `PageSmokeTest` dijalankan ulang: **74 passed**. Tampilan lonceng & halaman diperiksa manual di browser (desktop dan 375 px). |
| 30 Nov 2026 (setelah batas cetak ulang kwitansi & Kesehatan Server) | `php artisan test` | **466 passed, 3.332 assertions, 0 failed**. Durasi 282 detik. Test yang terdampak perubahan terakhir (zona waktu WIB untuk batas cetak, urutan pemeriksaan) dijalankan ulang terpisah: **27 passed**. |
| 30 Nov 2026 (setelah kasir loket & kwitansi 58mm) | `php artisan test` | **460 passed, 3.266 assertions, 0 failed**. Durasi 222 detik. |
| 30 Nov 2026 (setelah nama alias) | `php artisan test` | **453 passed, 1 failed** pada run penuh; yang gagal adalah test baru `CustomerAliasTest` (memanggil API tanpa token). Test itu diperbaiki lalu dijalankan ulang tersendiri: **5 passed**. |
| 30 Nov 2026 (setelah Rekap Bayar Tahunan) | `php artisan test` | **449 passed, 3.133 assertions, 0 failed**. Durasi 320 detik. |
| 30 Nov 2026 (setelah filter otomatis & periode dashboard) | `php artisan test` | **444 passed, 3.081 assertions, 0 failed**. Durasi 201 detik. |
| 29 Nov 2026 (setelah logout otomatis) | `php artisan test` | **437 passed, 3.048 assertions, 0 failed**. Durasi 171 detik. `phpunit.xml` mengisi `SESSION_IDLE_TIMEOUT=0` karena banyak test melompati waktu berhari-hari dalam satu sesi; fitur ini diuji khusus di `tests/Feature/Auth/IdleLogoutTest.php`. |
| 29 Nov 2026 (setelah tampilan live & panduan) | `php artisan test` | **431 passed, 3.001 assertions, 0 failed**. Durasi 141 detik. |
| 29 Nov 2026 (setelah fitur saldo awal) | `php artisan test` | **421 passed, 2.894 assertions, 0 failed**. Durasi 194,5 detik. |
| 29 Nov 2026 | `php artisan test` (Windows/XAMPP, PHP 8.2.12) | **411 passed, 2.784 assertions, 0 failed, 0 skipped**. Durasi 180,6 detik. |

Hasil ini mencakup pekerjaan yang **belum di-commit** di working tree saat itu, termasuk modul kolektif offline. Jalankan ulang setelah setiap perubahan. Jangan menyalin angka ini ke laporan tanpa menjalankannya kembali.

## 2. Cara menjalankan

```bash
php artisan test                                   # semua (±3 menit)
php artisan test --compact                         # ringkas
php artisan test tests/Feature/Collection          # satu folder
php artisan test --filter=OfflineSyncTest          # satu kelas
php artisan test --filter="test_nama_method"       # satu test
vendor/bin/pint --dirty                            # format kode yang berubah
```

- Test memakai **SQLite in-memory** (`phpunit.xml`), jadi database dev tidak tersentuh. Setiap test memakai `RefreshDatabase`.
- Sistem luar tidak pernah dihubungi:
  - Gudang dipalsukan lewat `tests/Feature/Concerns/FakesGudang.php`.
  - Duitku, Fonnte, dan Telegram dipalsukan dengan `Http::fake`.
  - RouterOS dipalsukan lewat `RouterOsClient` palsu di `tests/Feature/Network/NetworkTestCase.php`.
- Menjalankan beberapa proses test sekaligus: beri `TEST_TOKEN` berbeda per proses. Tanpa itu folder `Storage::fake` dipakai bersama dan test unggah berkas gagal 404 secara acak.
- Perbedaan SQLite dan MariaDB:
  - Trigger `audit_logs` dan beberapa query khusus MySQL tidak diuji persis sama.
  - Perubahan skema atau query mentah (`DB::raw`, `selectRaw`) harus dicoba juga di MariaDB dev.

## 3. Inventaris test

Jumlah dihitung dari method `test_*`.

| Modul | File | Test |
|---|---|---|
| Login & auth | `Auth/AuthenticationTest`, `Auth/PasswordUpdateTest`, `Api/AuthApiTest`, `RateLimiterKeysTest`, `ProfileTest` | 11 + 8 + 12 + 2 + 3 |
| Hak akses & audit | `AccessControlTest`, `AuditTrailTest`, `PaymentAuthorizationTest` | 11 + 6 + 11 |
| Customer | `WebFormsTest`, `CustomerArchiveTest`, `CustomerImportTest`, `Api/CustomerApiTest` | 14 + 5 + 6 + 10 |
| Layanan | `CustomerServiceFlowTest`, `CustomerServiceScopeTest`, `ServiceStatusHistoryTest`, `Finance/PackageChangeTest` | 9 + 2 + 2 + 6 |
| Tagihan | `BillingAutomationTest`, `BillingStatsTest`, `ReportTest`, `Api/BillingApiTest`, `Finance/ProrateTest` | 13 + 4 + 4 + 6 + 10 |
| Pembayaran | `PaymentTest`, `OnlinePaymentTest` | 6 + 16 |
| Keuangan | `Finance/DepositTest`, `Finance/CompensationTest`, `Finance/CollectionTargetTest`, `Finance/BillingTermRefundTest`, `Finance/FinanceApiTest` | 8 + 5 + 3 + 9 + 4 |
| API finance & pembatalan transaksi | `Finance/FinanceFeedTest`, `Finance/TransactionCancellationTest` | 21 + 12 |
| Saldo awal (migrasi) | `Finance/OpeningBalanceTest` | 10 |
| Notifikasi | `NotificationTest` | 12 |
| Jaringan | `Network/NetworkActionTest`, `Network/NetworkRouterTest`, `Unit/RouterOsApiClientTest` | 16 + 7 + 4 |
| Portal | `Portal/CustomerPortalTest`, `Portal/PortalPaymentTest` | 16 + 12 |
| Penagihan kolektif | `Collection/AssignmentTest`, `Collection/FieldAndAccessTest`, `Collection/CollectorEligibilityTest`, `Collection/OfflineSyncTest` | 13 + 15 + 4 + 19 |
| Landing page | `Landing/AdminToolsTest`, `Landing/PublicSiteTest`, `Landing/RegistrationTest` | 15 + 10 + 9 |
| Halaman | `PageSmokeTest` (±30 halaman admin dibuka tanpa error) | 2 |
| Tampilan live & panduan | `LiveUiTest`, `Network/LiveNetworkDashboardTest` | 7 + 3 |
| Notification Center | `NotificationCenterTest` (+ 1 pemeriksaan di `Portal/CustomerPortalTest`, + 1 take down mitra di `Finance/MitraResellerTest`) | 16 |
| Diskusi & Pesan | `DiscussionAndChatTest` | 23 |
| Bawaan Laravel | `Feature/ExampleTest`, `Unit/ExampleTest` | 1 + 1 |

Totalnya 382 method. Angka 431 di hasil run terakhir lebih besar karena sebagian test memakai *data provider*.

## 4. Area yang belum atau kurang diuji

| Area | Kondisi |
|---|---|
| Katalog & paket layanan | Hanya form web (`WebFormsTest`) dan smoke test. Belum ada test API maupun aturan hapus/arsip. |
| Halaman jaringan, notifikasi, kolektif, portal-admin, landing admin | Tidak masuk `PageSmokeTest`. Diuji lewat test modul masing-masing, tetapi tidak semua halaman dibuka. |
| Integrasi nyata | Gudang, Duitku (sandbox/production), Fonnte, Telegram, dan RouterOS hanya diuji dengan pemalsuan. Tidak ada catatan di repo tentang uji manual ke router sungguhan atau Duitku sandbox. |
| Aplikasi kolektif PWA/APK (`mobile/kolektif`, JavaScript) | **Tidak ada test otomatis.** Hanya API server-nya yang diuji (`OfflineSyncTest`). Cetak ESC/POS Bluetooth belum terbukti di printer fisik dari repo ini. |
| Perilaku JavaScript live (`live.js`: ganti region, jeda, badge, toast) | Sisi server diuji (render region, `/live/summary`). Logika di browser **tidak** diuji otomatis; diperiksa manual. |
| Tampilan kwitansi & invoice (cetak) | Hanya dibuka. Tata letak cetak tidak diverifikasi otomatis. |
| `customer_files` | Tabel dan model ada, tetapi tidak ada kode unggah atau test. |
| Trigger `audit_logs` (tolak UPDATE/DELETE) | Tidak bisa diuji di SQLite. |
| Kinerja | Pernah diukur manual (lihat OPERATIONS.md bagian Kinerja). Tidak ada test otomatis. |
| `ExampleTest` | Bawaan Laravel, tidak berarti apa-apa. |

## 5. Uji regresi sebelum rilis

1. `php artisan test`: semua harus lulus.
2. `vendor/bin/pint --test`: format kode.
3. Uji manual di MariaDB dev dengan data dummy:
   - generate periode,
   - bayar manual dan transfer,
   - verifikasi,
   - bayar via Duitku sandbox,
   - suspend lalu restore ke router uji,
   - kwitansi kolektif, pengesahan, cetak ulang,
   - sinkron offline (mode pesawat lalu online).
4. `php artisan migrate:status` di server: tidak ada migration yang tertinggal.
5. Pantau `storage/logs/laravel.log` selama 1–2 hari setelah rilis.

## 6. Debugging

Langkah umum dan kendala yang pernah terjadi ada di [../TROUBLESHOOTING.md](../TROUBLESHOOTING.md). Sumber informasi utama:

| Sumber | Isi |
|---|---|
| `storage/logs/laravel.log` | Exception, log driver notifikasi `log` |
| Menu **Riwayat Aktivitas** (`audit_logs`) | Siapa mengubah apa, nilai sebelum/sesudah |
| Menu **Jaringan → Tindakan** (`network_action_logs`) | Langkah per tindakan ke router |
| Menu **Notifikasi** (`notification_logs`) | Status kirim dan pesan error provider |
| Menu **Pembayaran Online** (`online_payments`) | Payload callback Duitku dan status |
| Menu **Sinkronisasi Offline** (penagihan kolektif) | Status perangkat petugas dan konflik |
| `php artisan schedule:list`, `php artisan queue:failed` | Jadwal dan job gagal |
