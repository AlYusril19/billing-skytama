# Pembayaran, Otorisasi & Rekonsiliasi Bank

Revisi 2026-11-28. Dokumen ini menjelaskan pemisahan PIC kolektif dan administrator, permission pembayaran, info transfer bank, verifikasi, dan laporan rekonsiliasi.

## 1. Keputusan

| Topik | Keputusan user |
|---|---|
| Arti verifikasi (`payments.verify`) | Tanda bahwa pembayaran sudah dicek dengan mutasi atau bukti bank. **Tidak mengubah status tagihan.** Pembayaran yang dicatat admin/kasir tetap langsung berlaku tanpa persetujuan. |
| Nomor referensi transfer | **Opsional.** Bank asal wajib. Transfer tanpa referensi dihitung terpisah di rekap. |
| Role Finance | Tidak dibuat sebagai role sistem. Buat lewat **paket "Finance"** di halaman Role. |
| Role admin bawaan | Tetap lengkap: Admin Penagihan + Kasir + Finance, **tanpa** permission petugas kolektif. |

## 2. PIC kolektif vs administrator

- **PIC kolektif** adalah user yang ditunjuk di menu Petugas & Tim (`collection_collectors` aktif). Hanya PIC yang melihat menu dan halaman **Tugas Saya** (web) serta endpoint `api/v1/collection/my/*`.
  - Memiliki permission `collection.tasks` saja tidak cukup. Superadmin lolos semua permission lewat Gate, tetapi tetap tidak dianggap PIC.
- **Admin, Finance, dan Superadmin** tidak otomatis menjadi PIC.
  - User yang punya hak pembayaran atau pengesahan (`payments.create`, `collection.approve-payment`, `payments.verify`, `payments.manage`, `payments.reconcile`) **ditolak** saat ditunjuk sebagai petugas.
  - Mereka mengelola penugasan, mencatat, memverifikasi, dan mengesahkan pembayaran **tanpa perlu** penugasan pelanggan.
- Pembayaran yang dicatat admin/kasir **tidak** dihitung sebagai hasil PIC, karena hanya setoran petugas yang disahkan yang dihitung (aturan atribusi tetap). Di laporan kolektif, pembayaran itu tampil sebagai "dibayar lewat jalur lain".

## 3. Permission

| Grup | Permission | Fungsi |
|---|---|---|
| **Petugas Kolektif (tugas sendiri)** | `collection.tasks` | Tugas Saya: daftar tugas, riwayat, pencapaian sendiri |
| | `collection.visit` | Catat kunjungan & janji bayar |
| | `collection.receive-payment` | Catat setoran (menunggu pengesahan) |
| **Administrasi Penagihan Kolektif** | `collection.view` | Monitoring semua penugasan |
| | `collection.assign` / `collection.reassign` | Tugaskan / pindahkan pelanggan, PIC desa |
| | `collection.collectors` | Petugas & tim |
| | `collection.report` / `collection.target-manage` | Laporan & target kolektif |
| **Pembayaran & Pengesahan** | `payments.view` | Daftar & laporan seluruh pembayaran |
| | `payments.create` | Catat pembayaran langsung |
| | `payments.online` | Duitku |
| | `collection.approve-payment` | Sahkan / tolak setoran petugas |
| | `payments.verify` | Verifikasi (cocok mutasi), batalkan verifikasi dengan alasan |
| | `payments.manage` | Ubah info pembayaran (metode, bank, referensi, rekening, catatan). **Nominal, tanggal bayar, dan tagihan tidak bisa diubah.** |
| | `payments.reconcile` | Rekonsiliasi: verifikasi massal dari laporan |

Laporan Pembayaran bisa dibuka dengan `payments.view` **atau** `reports.view` (yang lama).

### Aturan relasi

Aturan ini ada di `App\Support\Permissions`, dicek di server oleh `AccessControlService` dan dibantu otomatis di form role.

- **`REQUIRES`** (ketergantungan):
  - `collection.visit` dan `collection.receive-payment` butuh `collection.tasks`.
  - `collection.assign`, `collection.reassign`, dan `collection.collectors` butuh `collection.view`.
  - `collection.target-manage` butuh `collection.report`.
  - `payments.verify` dan `payments.manage` butuh `payments.view`.
  - `payments.reconcile` butuh `payments.view` dan `payments.verify`.
  - `collection.approve-payment` butuh `payments.view`.
- **Larangan kombinasi:** `FIELD_COLLECTOR` (permission petugas) tidak boleh digabung dengan `PAYMENT_AUTHORITY` (hak pembayaran langsung atau pengesahan). Larangan ini berlaku dalam satu role **dan** untuk gabungan role milik satu user (halaman Akses User).
- **Paket (`PACKAGES`):** Petugas Kolektif, Admin Penagihan, Kasir / Pencatat Pembayaran, Finance (Verifikasi & Rekonsiliasi), dan Pengesah Setoran Kolektif.
- **Cara kerja form role:**
  - Bagian atas menampilkan **paket** yang bisa digabung.
  - Tombol "Atur manual (lanjutan)" membuka semua checkbox.
  - Mencentang sebuah permission otomatis mencentang permission yang dibutuhkannya. Melepasnya otomatis melepas permission yang bergantung padanya.
  - Permission atau paket yang bertentangan dinonaktifkan dan diberi keterangan merah.

Role bawaan:

- **superadmin:** semua.
- **admin:** semua kecuali permission petugas.
- **operator:** catat pembayaran, sahkan setoran, `payments.view`.
- **kolektif:** 3 permission petugas.

## 4. Info transfer bank

- **Kolom baru di `payments`** (semua nullable, sehingga data lama tetap utuh):
  - `sender_bank`: kode bank, atau `OTHER`.
  - `sender_bank_name`: nama bank bila `OTHER`.
  - `sender_account_number`, `sender_account_name`.
  - `transfer_date`.
  - `verified_at`, `verified_by`, `verification_note`.
- **Daftar bank:** satu sumber di `App\Support\Banks`, urut abjad, dengan "Lainnya" di akhir. Menambah bank cukup di sana.
- **Validasi** (`PaymentService::bankRules()`):
  - Bila metode = **Transfer Bank**: bank asal **wajib**, nama bank wajib bila "Lainnya", dan isian lain opsional.
  - Metode lain tidak diwajibkan, dan isian bank yang terkirim diabaikan (tidak disimpan).
- **Form:** isian bank (`payments/_bank-fields`) hanya muncul saat metode Transfer dipilih. Dipakai di form Catat Pembayaran, Ubah Info Pembayaran, dan laporan cepat petugas kolektif.
- **Kelebihan bayar:** bila pembayaran melunasi tagihan lain, baris pembayaran tambahan ikut membawa info bank.
- **Setoran kolektif via transfer:** bank asal wajib. Saat disahkan, info bank diteruskan ke Payment (lewat `PaymentService::record()` yang sama). Kwitansi menampilkan bank asal.
- **Tempat tampil:** detail tagihan (riwayat pembayaran), laporan pembayaran, dan API (`bank`, `verification` di `PaymentResource`).

### 4a. Rekening tujuan (rekening perusahaan) — 2026-12-09

- **Master** `company_bank_accounts` (menu **Master Data → Rekening Perusahaan**, permission `bank-accounts.manage`, admin): bank (kode `Banks`, `OTHER` + nama), nomor rekening (angka saja, unik per bank), atas nama, keterangan, urutan, aktif/nonaktif. Rekening yang sudah dipakai transaksi tidak bisa dihapus dan bank/nomornya terkunci (nonaktifkan lalu buat baru).
- **Kolom** `destination_account_id` (nullable, FK *restrict*) di `payments`, `customer_deposits`, `collection_receipts`. Data lama tanpa rekening tujuan tetap valid.
- **Validasi** (`PaymentService::destinationRule()` dipakai `bankRules()` & `DepositService::rules()`): untuk metode **Transfer Bank**, rekening tujuan **wajib selama ada minimal satu rekening aktif** dan harus rekening aktif. Belum ada rekening aktif → transfer tetap bisa dicatat tanpa rekening tujuan. Setoran **petugas kolektif**: opsional. Ubah info pembayaran boleh mempertahankan rekening nonaktif yang sedang dipakai. Metode selain transfer: diabaikan.
- **Alur:** form Catat Pembayaran, Ubah Info, deposit manual, laporan petugas kolektif (+ offline sync), API. Kelebihan bayar: baris pembayaran tagihan lain & deposit `overpayment` mewarisi rekening tujuan. Setoran kolektif yang disahkan meneruskan rekening tujuan ke Payment. Kasir loket hanya tunai, jadi tidak terpengaruh.
- **Tampil:** detail tagihan ("ke rek. BCA 123…"), kwitansi 58mm (metode "Transfer Bank ke BCA 123…"), Laporan Pembayaran (filter *Rekening tujuan* + rekap per rekening), API (`destination_account`).
- **Pencocokan mutasi:** `GET /api/v1/payments/transfers` (`TransferReconciliationService`) — lihat [API.md](API.md) bagian 6.

## 5. Laporan Pembayaran & rekonsiliasi (`/payments/report`)

- **Filter:**
  - Rentang tanggal, metode, status verifikasi, nomor referensi, dan periode.
  - Pencarian (invoice, pelanggan, nomor layanan, referensi).
  - **Deretan bank** (abjad, dengan jumlah transaksi). Memilih bank otomatis membatasi ke transfer, dan bisa digabung dengan filter lain. Baris ini bisa digeser ke samping di HP.
- **Tabel kolom:**
  - Tanggal (+ tanggal transfer bila beda), invoice, pelanggan & nomor layanan.
  - Metode & bank (+ rekening pengirim), referensi, nominal.
  - Status verifikasi (siapa & kapan), pencatat, aksi.
  - Pagination mempertahankan filter.
- **Rekap Transfer Bank** (mengikuti filter):
  - Jumlah dan nominal transfer, per bank.
  - Sudah dan belum diverifikasi.
  - Jumlah transfer tanpa referensi.
- **Aksi:**
  - Verifikasi per baris (`payments.verify`).
  - Verifikasi massal untuk pembayaran yang dicentang (`payments.reconcile`).
  - Ubah info (`payments.manage`).
- Filter hanya membaca data, tidak mengubah apa pun.
- **API:**
  - `GET /api/v1/payments`: filter sama, plus `meta_summary` (per metode, bank, rekap transfer). Di rekap transfer, `total` = pembayaran tagihan, `excess` = kelebihan yang masuk deposit, `received` = uang masuk rekening.
  - `POST /api/v1/payments/{id}/verify`: `verified=false` untuk membatalkan, dengan catatan wajib.
  - `PUT /api/v1/payments/{id}`: ubah info.

### Kasir magang (role `kasir-magang`)

`User::isMobileOnly()` bernilai true untuk pemegang role `kasir-magang`, kecuali superadmin; role tambahan tidak melepasnya.

- **Web**: `EnsureGudangSessionValid` langsung me-logout akun ini di semua halaman web (audit `auth.forced_logout`).
- **APK**: `POST /api/v1/cashier/payments` wajib membawa `latitude`, `longitude`, `accuracy`, `mocked`. `CashierGeofenceService` memeriksa jarak ke kantor aktif terdekat (tabel `cashier_offices`, menu **Sistem → Kantor Kasir**) ≤ radius, akurasi ≤ 100 m, dan bukan lokasi palsu. Ditolak → **422** `errors.location` + audit `cashier.location_rejected`; lolos → audit `cashier.location_verified` pada kwitansi. Tanpa kantor aktif selalu ditolak (`no_office`).
- Koordinat dilaporkan oleh HP, jadi ini penghalang yang kuat untuk pemakaian biasa, bukan bukti mutlak.

Akun kasir lain tidak dicek lokasinya, di web maupun APK. Profil APK memuat `cashier_location_required`.

### Loket kasir dari APK (mode kasir)

APK `mobile/kolektif` masuk **mode kasir** untuk akun dengan izin `cashier.operate` yang bukan petugas kolektif aktif (kasir, admin, superadmin, operator, …). Mode ini **wajib online** karena pembayaran langsung sah, dan memakai `CashierService` yang sama dengan loket web.

| Endpoint | Fungsi |
|---|---|
| `GET /api/v1/mobile/profile` | Penentu mode APK: `collector` / `cashier` / `null`, plus info perusahaan & izin |
| `GET /api/v1/cashier/customers?q=` | Cari pelanggan (min. 2 huruf) + total & jumlah tagihan belum lunas |
| `GET /api/v1/cashier/customers/{id}` | Tagihan belum lunas, jatuh tempo terlama dulu |
| `POST /api/v1/cashier/payments` | `client_uuid` (wajib, idempotency), `customer_id`, `billing_ids[]`, `cash_received`, `to_deposit`, `notes`. **201** baru, **200** kiriman ulang (`duplicate: true`, kwitansi pertama). |
| `GET /api/v1/cashier/payments/{uuid}` | Cek status transaksi yang belum pasti (sinyal putus saat bayar): **200** + data kwitansi bila `client_uuid` itu sudah tersimpan milik kasir ini, **404** bila belum (aman dikirim ulang dengan UUID yang sama). Tidak mengubah data. |
| `POST /api/v1/cashier/location` | Cek lokasi kasir sebelum melayani: `latitude`, `longitude`, `accuracy` (m), `mocked` (bool). Balasan `{required, allowed, reason (no_office/no_location/mocked/low_accuracy/outside), message, office{id,name,radius_m}, distance_m, accuracy_m}`. |
| `GET /api/v1/cashier/receipts/{id}` | Data kwitansi (kasir pemilik atau `cashier.report`) |
| `GET /api/v1/cashier/report?date=&cashier_id=` | Kas hari ini (kasir sendiri) / bebas tanggal & kasir untuk `cashier.report` |
| `POST /api/v1/receipts/print` | Izin cetak kwitansi `kasir` / `kolektif` lewat `ReceiptPrintGuard` (maks. 3x cetak ulang di hari transaksi). `local_prints` = cetak offline APK kolektif sebelumnya. |
| `POST /api/v1/receipts/reprint-requests` | Minta persetujuan cetak ulang ke admin (`reason` min. 5 huruf) |

`cashier_receipts.client_uuid` (unik, migrasi `2026_12_08_100000`) mencegah pelanggan tercatat bayar dua kali bila kasir menekan ulang setelah sinyal putus. Kiriman ulang dicatat di audit `cashier.payment_duplicate`; UUID milik kasir lain ditolak (422).

### Desain struk 58mm

*Sistem → Desain Struk 58mm* (`GET/PUT /configurations/struk`, izin `configurations.manage`) mengatur satu desain untuk **semua struk thermal 58mm**: APK (kolektif & kasir, ESC/POS Bluetooth) dan struk web (`receipts/thermal`, loket kasir & kwitansi admin). Disimpan di konfigurasi `receipt_design` (JSON) oleh `App\Services\Receipts\ReceiptDesignService`:

- **Kop & logo**: logo PNG/JPG (≤2 MB) disimpan di disk `public` lalu diubah di server menjadi raster 1-bit (lebar kelipatan 8, ≤384 titik; kecil 160 / sedang 256 / besar 352, tinggi ≤200; opsi dithering untuk foto) + pratinjau PNG; nama usaha (besar/normal); baris kop (≤6).
- **Judul & label**: judul + gaya (blok hitam / besar / tebal), garis pemisah, gaya total, 11 label (kosong = bawaan).
- **Teks penutup** (≤6 baris) & catatan kwitansi sementara kolektif.
- Pratinjau langsung = byte ESC/POS yang sama dengan APK (`public/assets/js/kolektif/escpos.js` → `render()`); APK menerima desain lewat `receipt_design` di snapshot kolektif & `GET /api/v1/mobile/profile`. Perubahan dicatat di audit `configuration.receipt_design_updated`.

## 5a. Kas penerima, sumber uang, dan bukti (2026-12-24)

- Semua tunai masuk ke satu kas, **Cash Finance** (sejak 2026-12-29 tidak bisa dipilih). Pemindahan ke brankas owner dicatat di web finance.
- Bukti (foto/PDF, maks. 5 MB) opsional untuk uang masuk, wajib untuk refund dan revenue share lewat transfer. Disimpan di disk privat dan dibuka lewat `/money-proof/{id}`.
- Refund dan revenue share wajib memilih sumber: tunai dari kas, transfer/QRIS dari rekening bank.
- Data ini ditarik web finance: [API-FINANCE-V1.md](API-FINANCE-V1.md).

### Terima Tunai (2026-12-29)

Menu **Penagihan → Terima Tunai** (`/terima-tunai`), `App\Services\Finance\CashHandoverService`.

- Tunai menunggu diterima admin dan menyimpan akun yang mencatatnya (`cash_holder_id` di `payments` / `customer_deposits`), termasuk loket, APK, dan setoran kolektor yang disahkan operator. Tunai yang dicatat admin atau klien API tanpa akun langsung masuk kas.
- Admin menekan **Terima** per hari pencatatan (WIB) untuk semua orang, atau **Terima semua** bila lebih dari satu hari menunggu. Jumlah per pencatat hanya informasi; serah terima antar orang tidak dicatat. Yang diisi: `verified_at`, `verified_by`, dan `cash_received_date` (tanggal di web finance). Verifikasi tunai di detail tagihan artinya sama.
- Hanya role selain superadmin yang punya `payments.verify`. Superadmin (owner) bisa melihat semuanya, tetapi tidak bisa mencentang. Operator dan kasir hanya melihat catatannya sendiri.
- Status lunas dan laporan billing tidak menunggu centang. Hanya API finance yang menunggu.
- Salah centang dibatalkan dari tab *Sudah diterima* (30 hari) dengan alasan. Mengubah metode juga membuka centang; mengubah catatan tidak.
- Data sebelum fitur ini `cash_holder_id`-nya kosong dan tidak perlu dicentang.

## 5b. Pembatalan transaksi salah catat (2026-12-22, semua jenis sejak 2026-12-24)

`App\Services\Payment\PaymentCancellationService` + `CancellationPlan`, tabel `payment_cancellations` (permintaan) dan `cancelled_transactions` (arsip), menu **Penagihan → Pembatalan Transaksi** (`/pembatalan-pembayaran`).

Hanya untuk transaksi yang salah catat. Uang yang benar diterima lalu dikembalikan dicatat sebagai refund.

| Jenis (`kind`) | Diajukan dari | Saat disetujui |
|---|---|---|
| Pembayaran (`payment`), termasuk setoran kolektor & konfirmasi mitra | Detail tagihan, daftar setoran, konfirmasi mitra | Pembayaran batal, tagihan kembali belum lunas. Setoran → `cancelled`, konfirmasi → `voided` + mitra diberi tahu |
| Kelebihan bayar (`payment`) | Baris mana pun | Satu penerimaan uang batal utuh: semua tagihan dan saldonya |
| Kwitansi kasir (`cashier`) | Laporan kasir atau detail tagihan | Seluruh kwitansi batal termasuk titipan; tetap tampil di laporan tetapi tidak dihitung |
| Deposit (`deposit`) | Detail deposit | Saldo ditarik. Pemakaiannya ikut batal dan tagihannya kembali belum lunas |
| Refund deposit (`refund`) | Detail deposit | Saldo kembali |
| Refund layanan (`service_refund`) | Menu Refund | Saldo kembali, refund lama `cancelled`, antrean bayar baru dibuat |
| Revenue share (`revenue_share`) | Detail revenue share | Yang lama `cancelled`, pengganti `...-U2` pending. "Dijadikan saldo": saldonya ditarik |

- **Pelanggan biasa** (2026-12-28): admin (`payments.manage`) langsung membatalkan dengan alasan, tanpa persetujuan; tetap tercatat di menu Pembatalan Transaksi dan audit.
- **Mitra** (pelanggan yang punya layanan mitra) **dan revenue share**: admin mengajukan dengan alasan → approval `payment_cancellation` untuk pemegang `payments.cancel-approve` (superadmin / owner) → setujui / tolak (tolak wajib alasan). Penyetuju yang mengajukan sendiri langsung dijalankan. Satu penerimaan uang hanya punya satu permintaan yang menunggu.
- **Dampak** ditampilkan sebelum diputuskan, lalu dihitung ulang dengan baris terkunci saat disetujui. Bila isinya berubah sejak diajukan, permintaan harus ditolak dan diajukan ulang.
- **Urutan wajib**: saldo yang sudah di-refund → batalkan refund-nya dulu; tagihan yang revenue share-nya sudah dicairkan → batalkan pencairannya dulu.
- **Ditolak**: Duitku, pembayaran dari saldo (batalkan depositnya), saldo awal / penyesuaian, tagihan yang pernah disesuaikan dan uangnya sudah dipindah ke saldo, kelebihan bayar lama tanpa `receipt_group`, refund layanan lama tanpa rincian.
- **Penyimpanan**: baris `payments`, `customer_deposits`, `deposit_allocations`, `deposit_refunds` dihapus setelah disalin ke `cancelled_transactions`, sehingga total dan laporan benar tanpa filter tambahan. API finance membaca arsip itu dan mengirim id yang sama.
- Belum ada endpoint API untuk mengajukan; pembatalan hanya lewat web.

## 6. Audit trail

| Event | Isi |
|---|---|
| `payment.recorded` | Pencatat, metode, referensi, bank asal, tanggal transfer, nominal, status tagihan |
| `payment.verified` / `payment.unverified` | Pemverifikasi, waktu, catatan / alasan |
| `payment.updated` | Nilai lama → baru untuk info yang berubah. `verification_reset` bila verifikasi dibatalkan karena perubahan. |
| `payment.reconciled` | Rekonsiliasi massal: daftar ID, jumlah yang diverifikasi, catatan |
| `payment.cancellation_requested` / `payment.cancelled` / `payment.cancellation_rejected` | Pembatalan transaksi salah catat: jenis, ID, nominal, alasan, dampak (tagihan & saldo), catatan penyetuju |
| `role.created` / `role.updated` | Permission ditambah / dikurangi |

Riwayat tidak dihapus. Mengubah info pembayaran yang sudah diverifikasi **membatalkan verifikasinya**, sehingga harus dicek ulang.

## 7. Test

`tests/Feature/PaymentAuthorizationTest.php` (11 test) mencakup:

- **Aturan role:** kombinasi terlarang, ketergantungan, paket, dan gabungan role user.
- **Akses tanpa jadi PIC:**
  - Superadmin dan admin tidak melihat Tugas Saya, tetapi tetap bisa memonitor.
  - Finance (paket) bisa rekonsiliasi tanpa menjadi PIC dan tanpa hak penugasan.
  - Admin Penagihan tidak bisa verifikasi maupun mencatat pembayaran.
- **Pembayaran:** tunai, QRIS, transfer BCA (dengan referensi), BNI (tanpa referensi), BRI (parsial), bank "Lainnya", serta transfer tanpa bank (ditolak).
- **Atribusi:** pembayaran admin tidak dihitung sebagai hasil PIC. Setoran transfer petugas membawa info bank ke Payment.
- **Verifikasi & ubah info:** tercatat di audit, dan perubahan info mereset verifikasi.
- **Filter & laporan:**
  - Semua metode, khusus transfer, BCA / BNI / BRI / Lainnya, serta bank + rentang tanggal.
  - Referensi, pencarian invoice, status verifikasi, dan rekap per bank.
  - Pagination mempertahankan filter, dan API rekap berfungsi.
