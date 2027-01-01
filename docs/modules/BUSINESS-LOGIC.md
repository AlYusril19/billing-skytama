# Logika Bisnis per Modul

Dokumen ini merangkum aturan bisnis **sebagaimana tertulis di kode** (diperiksa 29 Nov 2026). Setiap bagian menyebut service yang menjadi sumber kebenarannya. Kalau dokumen ini berbeda dengan kode, kode yang benar, dan dokumen ini harus diperbaiki.

Modul yang sudah punya dokumen sendiri tidak diulang di sini:

- Penagihan kolektif (petugas, penugasan, kwitansi, pengesahan, offline): [../COLLECTION.md](../COLLECTION.md)
- Otorisasi pembayaran, transfer bank, verifikasi, rekonsiliasi: [../PAYMENTS.md](../PAYMENTS.md)
- Landing page: [../LANDING.md](../LANDING.md)
- Alasan desain: [../DECISIONS.md](../DECISIONS.md)

Pengaturan bisnis yang bisa diubah admin ada di tabel `configurations` (menu Konfigurasi). Kunci yang disebut di bawah ditulis sebagai `config:nama_kunci`.

---

## 1. Customer dan layanan

| Aturan | Sumber |
|---|---|
| Kode customer sesuai format di Konfigurasi → Kode Pelanggan (bawaan `CUS000001`; prefix, pola, digit, nomor awal, reset tahunan/bulanan; nomor urut di `code_sequences`), nomor layanan `SVC000001` (prefix layanan **tetap** di kode; `config:service_prefix` ada di menu Konfigurasi tetapi tidak dipakai) | `Services/Customer/CustomerCodeGenerator`, `app/Helpers/CodeGenerator`, `CustomerServiceService` |
| Status customer: `prospect`, `active`, `inactive`. Hapus customer = **arsip** (soft delete); riwayat tagihan tetap ada | `Customer`, `CustomerService` (service) |
| `nik`, `npwp` unik, termasuk customer yang diarsipkan (`phone` boleh kosong & boleh sama sejak 2026-12-04) | migration unique + `Rules/UniqueCustomerContact` |
| **1 customer = 1 layanan**. Ganti layanan dilakukan dengan ubah paket | `CustomerServiceService` |
| Status layanan: `pending`, `active`, `suspended`, `terminated`. Setiap perubahan status tercatat di audit; riwayat "siapa suspend/putus/aktif" dibaca dari `audit_logs` | `ServiceStatusHistory` |
| Termin bayar: `prepaid` (bayar di awal) atau `postpaid` (bayar di akhir, selalu dihitung per hari pemakaian) | `CustomerService::TERM_*` |
| Import customer dari Excel memakai template `docs/template-import-customer.xlsx` | `CustomerImportService` |

### Tagihan awal layanan baru (`FirstBillingService`)

Berlaku bila prorata aktif. Kebijakan:

- `prorate_only` (bawaan): tagihan prorata dari tanggal aktif sampai akhir siklus.
- `prorate_next`: prorata ditambah tagihan periode berikutnya langsung dibuat.
- `full_next`: hari sebelum siklus berikutnya tidak ditagih. **Disembunyikan di tampilan** atas permintaan pemilik (kode tetap ada, belum dihapus).

Pembayaran awal opsional melunasi semua tagihan yang dibuat. Rinciannya disimpan di `first_billing_snapshot`.

### Ubah paket (`PackageChangeService`)

- Upgrade: berlaku di tanggal efektif; tagihan siklus berjalan dihitung ulang (harga lama sebelum tanggal efektif, harga baru sesudahnya).
- Downgrade: dijadwalkan ke siklus berikutnya, tanpa refund. Diterapkan oleh `services:apply-package-changes` (00:30).
- Harga sama: langsung berlaku.
- Prorata nonaktif: upgrade juga dijadwalkan.
- Profile PPPoE di router **tidak** diubah otomatis.
- Dedicated (bukan mitra; mitra diubah di menu Mitra Reseller): harga baru = harga pokok kesepakatan baru + komponen (bawaan komponen layanan saat ini); bandwidth baru ikut tersimpan. Arah (upgrade/downgrade) dan prorata sama seperti di atas. Riwayat menyimpan `from_speed`/`to_speed` dan rincian sebelum/sesudah.

### Layanan dedicated & mitra (`DedicatedPricing`, keputusan 2026-12-08)

- Jenis dari katalog paket (`service_catalogs.service_type`): `broadband` (PPPoE, harga paket), `dedicated`, `mitra` (katalog sistem mitra reseller, lihat di bawah). Dedicated memakai **harga kesepakatan per pelanggan** (harga tetap tiap bulan); harga paket hanya acuan.
- Rumus: `total = pokok + Σ komponen`. Komponen `percent` = `round(dasar × persen / 100)` (rupiah penuh), dasar = harga pokok (bawaan), subtotal komponen di atasnya, atau nominal komponen lain; komponen `fixed` = nominal tetap. Bawaan: **Biaya admin** (`dedicated_admin_fee_percent`, awal 0%) dan **BHP USO** (`dedicated_bhp_uso_percent`, awal 1,75%), keduanya dari harga pokok; bisa diubah per pelanggan. **Tanpa PPN** (`billings.tax` tetap 0).
  Contoh: pokok 5.000.000, admin 10% = 500.000, BHP USO 1,75% = 87.500 → total 5.587.500/bulan.
- `customer_services.monthly_price` menyimpan total, sehingga generate, tagihan awal, prorata, suspend/restore, deposit, dan ubah paket berjalan sama seperti layanan biasa. `billings.price_breakdown` menyimpan rincian harga bulanan saat tagihan dibuat (tampil di detail tagihan & invoice).
- Harga & bandwidth layanan yang sudah berjalan hanya berubah lewat Ubah Paket. Katalog yang paketnya sudah dipakai tidak bisa diganti jenisnya.
- Tidak memakai PPPoE (pemetaan PPPoE ditolak) dan **dikecualikan dari Review Suspend**: suspend/putus manual lewat form layanan (status Billing saja).

### Mitra reseller (`MitraService`, revisi 2026-12-08)

- Satu paket sistem **Mitra Reseller** (katalog `service_type = mitra`, kode `MITRA`) dipakai semua mitra; tidak tampil di katalog, paket, daftar layanan, form layanan biasa, Ubah Paket, atau landing. Mitra dikelola di menu **Mitra Reseller** (`mitras.*`).
- Data mitra (nama, PIC, HP, email, alamat) diisi langsung dan disimpan di `customers` dengan `is_mitra = true` (kode `MTR00001`), tersembunyi dari menu Pelanggan, form layanan, API `/customers`, rating, dan penugasan kolektif. Pelanggan milik mitra tidak dicatat di sini (project terpisah).
- Akun Gudang ber-role `mitra` ditautkan lewat `customers.mitra_user_id` (satu akun satu mitra) dan tidak pernah mendapat role Billing. Akun itu hanya membuka portal mitra (`/akun-mitra`: dashboard, tagihan, diskusi, cashback, panduan) dan `/api/v1/mitra/me/*` untuk data mitranya sendiri, ditambah rute bersama yang dibuka middleware `billing.access:mitra`: diskusi (`/komentar`, dibatasi `CommentSubjects::canView` ke invoice mitranya), Notification Center miliknya, dan `live/summary`.
- **Pembayaran manual mitra** (`MitraPaymentConfirmationService`, tabel `mitra_payment_confirmations`, 2026-12-09): mitra mentransfer lalu mengirim konfirmasi + bukti (bank asal, atas nama / no. rekening asal, rekening tujuan SKYTAMA, nominal ≤ sisa, tanggal transfer, referensi). Satu `pending` per invoice; mitra boleh membatalkan selama `pending`. Pemegang `payments.create` (+ `mitras.view`) menerima → `PaymentService::record` metode transfer dengan bank asal & rekening tujuan (tanggal bayar = tanggal transfer) → lunas / revenue share seperti biasa; atau menolak dengan alasan. Pengirim → notifikasi approval ke pemutus; keputusan → notifikasi ke akun mitra. Bukti di disk `local` (`mitra-payments/Y/m`).
- **Diskusi tagihan mitra**: komentar (sistem diskusi yang sama) pada invoice mitra boleh ditulis akun mitra pemiliknya (`CommentSubjects::mitraUserId`). Akun mitra adalah pemilik objek (diberi tahu balasan) dan pengelola mitra (`mitras.manage`) adalah `watcherIds` (diberi tahu setiap komentar). Akun mitra tidak mendapat autocomplete @mention.
- Per mitra disimpan: bandwidth (`bandwidth_down/up`), harga internet per Mbps (`price_per_mbps`, bawaan Konfigurasi `mitra_price_per_mbps`), tarif (`price_components`, bawaan biaya admin % & BHP USO % dari Konfigurasi), tanggal cair cashback. `monthly_price` = 0, `base_price` kosong.
- **Riwayat bandwidth** (`mitra_bandwidth_changes`): baris pertama di tanggal mulai; setiap ubah bandwidth / harga per Mbps disimpan di tanggal berlaku (`effective_date`, bawaan hari ini; tanggal sama ditimpa).
- **Bayar di akhir (postpaid, 2026-12-09):** admin menghitung **bulan pemakaian** yang sudah selesai (pemakaian bulan berjalan / mendatang ditolak) dan invoicenya masuk **periode tagihan bulan berikutnya** (`MitraService::billingMonthFor`): pemakaian Oktober → invoice periode November, jatuh tempo aturan periode November. `period_start/end` invoice = bulan pemakaian (dipakai kunci riwayat bandwidth, take down, ubah nominal).
- **Invoice bulanan manual (satu tagihan + rincian internet, alur pengguna 2026-12-09):** admin mengisi bulan pemakaian + pokok tagihan (> 0) + jam gangguan → `MitraInvoicing::build()` → `BillingService::billMitra()` membuat **satu** `billings` di periode tagihan (periode dibuat bila belum ada; periode tertutup ditolak; jatuh tempo = input atau aturan biasa, tidak sebelum hari ini):
  1. **Tagihan ke mitra** (invoice 1, `total_amount`): pokok apa adanya (tanpa prorata / SLA) + komponen tarif mitra (biaya admin %, BHP USO %, dst.) dari pokok.
  2. **Rincian tagihan internet** (invoice 2, hanya informasi, `price_breakdown.internet`): baris per segmen riwayat bandwidth = `round(Mbps × harga/Mbps × hari / P)`, P = Konfigurasi `mitra_prorate_days` (bawaan 30; 0 = jumlah hari bulan itu); hari sebelum riwayat pertama tidak dihitung; − potongan SLA `round(subtotal × jam / (hari dihitung × 24))`; + komponen tarif yang sama. Tidak masuk piutang / Kasir.
  Satu invoice per mitra per periode (yang dibatalkan dipakai ulang). `reviseMitra` menghitung ulang tagihan, rincian & cashback selama belum ada pembayaran. Dicetak bersama sebagai lampiran "Rincian Tagihan Internet".
  Contoh pengguna (pemakaian November, admin 11% + BHP USO 1,75% + admin 3%): pokok 10.000.000 + 1.575.000 → **tagihan 11.575.000**; rincian internet 200 Mbps tgl 1–2 = 280.000 + 350 Mbps tgl 3–30 = 6.860.000 + 1.575.000 → **8.715.000**; **cashback 2.860.000**.
- **Riwayat bandwidth terkunci per bulan ber-invoice** (2026-12-09): baris dengan tanggal ≤ akhir bulan terakhir yang punya invoice mitra aktif (`invoicedUntil`) tidak bisa diubah / dihapus / ditambah, termasuk lewat Ubah Data. Sebelum itu baris bisa diperbaiki (`updateBandwidth`), dihapus (minimal satu tersisa), atau ditambah (`addBandwidth`); bandwidth & harga "saat ini" di layanan disinkronkan ke baris terbaru yang sudah berlaku.
- **Bulan berikutnya** (`nextMonthPlan`): setelah invoice dibuat, halaman mitra menampilkan bulan berikutnya yang belum ber-invoice dengan rincian tagihan internet bila tidak diubah. *Pakai hitungan sebelumnya* (`carryOverBandwidth`) menyalin baris terakhir ke tanggal 1 bulan itu; atau catat upgrade / harga baru mulai tanggal tertentu. Tanpa aksi apa pun bandwidth terakhir tetap dipakai.
- **Take down invoice** (`MitraTakedownService`, tabel `mitra_invoice_takedowns`): admin (`mitras.manage`) mengajukan pembatalan invoice mitra satu bulan dengan alasan; hanya bila `unpaid` tanpa pembayaran / alokasi saldo, dan satu permintaan menunggu per bulan. Pemegang `mitras.invoices.takedown` (superadmin; owner bila diberi) menyetujui (dicek ulang, invoice → `cancelled`, riwayat bulan itu terbuka lagi, invoice bisa dibuat ulang dengan nomor yang sama) atau menolak. Pengaju yang memegang izin itu langsung dijalankan. Audit `mitra.invoice_takedown_*`.
- Dikecualikan dari generate bulanan, tagihan awal (FirstBilling), prorata suspend / restore / tagihan akhir, `billService()`, dan Review Suspend. Ubah tarif hanya berlaku untuk invoice berikutnya.

### Revenue share mitra (`RevenueShareService`)

- **Cashback** = `max(0, tagihan − rincian tagihan internet)` (= pokok − biaya internet setelah SLA, karena admin & BHP USO ada di keduanya), disimpan di `price_breakdown.cashback` dan dihitung ulang saat nominal diubah. Contoh: 11.575.000 − 8.715.000 = 2.860.000.
- Jam gangguan diisi admin (0–744, bawaan 0); form menampilkan saran dari durasi event monitoring IP (`network_monitor_events` kind `client`) yang beririsan dengan bulan itu (tombol *Pakai saran*).
- Cashback **tidak** masuk invoice dan tidak mengurangi tagihan. Tanggal cair per mitra (`cashback_payout_day`, 1–28).
- Saat invoice mitra bulan itu **lunas** (event `Billing::updated`), dibuat satu `revenue_shares` (ditautkan ke invoice itu) bila cashback > 0: nominal = cashback bulan itu, tanggal cair = tanggal `cashback_payout_day` berikutnya sejak lunas (kosong = tanggal lunas). Admin boleh mengubah nominal / tanggal selama `pending`, lalu menandai **dicairkan** (metode, referensi) atau membatalkan.
- Tagihan kembali tidak lunas → revenue share `pending` dibatalkan otomatis; lunas lagi → aktif kembali (tetap satu dokumen per tagihan). Yang sudah dicairkan tidak disentuh.

---

## 2. Periode dan generate tagihan (`BillingService`)

1. Satu `billing_periods` per bulan. Periode `closed` tidak bisa digenerate.
2. `generate()` mengunci periode (`lockForUpdate`) lalu membuat tagihan untuk layanan yang:
   - berstatus `active`,
   - customer-nya tidak diarsipkan,
   - `billing_start_date` kosong atau ≤ akhir periode,
   - belum punya tagihan di periode itu (termasuk yang sudah dihapus).

   Karena itu generate **idempoten**: aman dijalankan ulang, dan layanan yang aktif belakangan ikut tertagih.
3. Nomor invoice: `config:invoice_prefix` + `YY` + `MM` + 5 digit urut per periode, misalnya `INV261100001`.
4. Jatuh tempo:
   - `config:billing_mode = global`: tanggal tagih periode.
   - `per_service`: `billing_day` layanan, dibatasi akhir bulan.
   - Tagihan prorata tidak jatuh tempo sebelum layanan mulai.
   - Tagihan `final` jatuh tempo hari itu.
5. Setelah commit, generate menjalankan:
   - snapshot target penagihan,
   - pemotongan kompensasi yang menunggu dan pembayaran otomatis dari saldo deposit,
   - antrian notifikasi.

   Kegagalan notifikasi tidak membatalkan generate.
6. Otomatis: `billing:generate-monthly` jalan setiap hari pukul 01:00. Generate hanya terjadi bila `config:auto_generate_enabled` aktif dan tanggal hari ini sudah mencapai `config:auto_generate_day` (1–28). Periode bulan berjalan dibuat otomatis bila belum ada. Opsi `--force` melewati kedua syarat itu (lihat `GenerateMonthlyBilling`).

Tipe tagihan:

- `regular`: siklus penuh.
- `prorate`: aktivasi di tengah siklus.
- `restore`: setelah suspend.
- `final`: pemakaian terakhir untuk layanan bayar di akhir yang disuspend atau diputus.
- `opening`: saldo awal dari pembukuan lama, nomor `MIG…` (lihat bagian 12).

Status tagihan yang disimpan: `unpaid`, `paid`, `cancelled`.

### Prorata (`BillingCycleService`)

- Rumus: `harga × hari layanan ÷ hari siklus`, tanggal mulai dan akhir ikut dihitung, dibulatkan ke rupiah.
- Aktif bila `config:prorate_enabled = 1`. Bayar di akhir selalu prorata.
- Rincian perhitungan disimpan di `billings.prorate_snapshot`.

### Tagihan manual masa migrasi (`ManualBillingService`, 2026-12-31)

- Per pelanggan, beberapa layanan / bulan sekaligus dalam satu `manual_billing_requests` (`items` JSON). Admin mengajukan (`billings.manual-request`), superadmin / owner menyetujui (`billings.manual-approve`); pemegang hak setuju langsung diterapkan.
- `ManualBillingWindow` (tabel `configurations`, grup `manual_billing`): dibuka / ditutup, tanggal terakhir mengajukan (WIB), dan bulan tagihan terakhir. Bulan efektif tidak pernah melewati bulan berjalan. Tenggat hanya membatasi pengajuan, bukan keputusan; batas bulan dicek lagi saat disetujui.
- Hasilnya `billing_type = opening` dengan `prorate_snapshot.manual`, jadi memakai semua penjagaan saldo awal (tidak dihitung ulang prorata, ubah paket, kompensasi). `total_amount` = nominal sebenarnya − dibayar sebelum migrasi. Nilai lama disimpan di `prorate_snapshot.previous`.
- Boleh untuk tagihan lunas dan periode tertutup. Tabel `payments` tidak diubah; bila pembayaran melebihi total baru, ditolak kecuali `excess_to_deposit` (memakai `DepositService::transferExcessFromBilling`).
- Periode lama yang belum ada dibuat `closed` supaya tidak bisa di-generate massal; bulan berjalan dibuat `draft`.
- Ditolak: layanan / invoice mitra, setoran kolektif menunggu, tagihan yang sudah dipotong kompensasi, dan data yang berubah sejak diajukan.
- Tidak mengirim WhatsApp dan tidak memakai saldo otomatis. Batch saldo awal yang tagihannya sudah diubah manual tidak bisa dibatalkan.

### Take down & koreksi salah input (`BillingCorrectionService`, 2026-12-23)

- Khusus pelanggan biasa, izin `billings.takedown` (bawaan admin), **tanpa persetujuan**. Invoice mitra tetap lewat `MitraTakedownService` dengan persetujuan.
- Operator (`billings.takedown-request`, 2026-12-28) mengajukan lewat form yang sama: isiannya disimpan di `billing_takedown_requests` tanpa mengubah apa pun, lalu dijalankan `BillingTakedownRequestService::approve` oleh pemegang `billings.takedown`. Dampak dihitung ulang saat disetujui; bila totalnya berbeda dari yang dilihat admin, persetujuan ditolak. Satu tagihan hanya boleh punya satu pengajuan yang menunggu. Tagihan yang sudah dibatalkan hanya bisa diterbitkan ulang oleh admin.
- *Koreksi*: layanan dibetulkan (paket, harga, aktivasi, aturan bayar), lalu tagihan terpilih dan tagihan aktif sesudahnya dihitung ulang di baris yang sama (nomor invoice tetap, karena satu layanan = satu tagihan per periode). Siklus tanpa hari layanan → `cancelled`; siklus yang terlewat setelah aktivasi / aturan bayar bergeser → tagihan baru (maks 3).
- *Batalkan saja*: tagihan → `cancelled`, kompensasinya dilepas. Generate tidak membuatnya lagi; terbitkan ulang lewat koreksi.
- Ditolak bila ada pembayaran / alokasi saldo / setoran menunggu, periode ditutup, saldo awal, atau sudah diprorata suspend / restore.
- Aktivasi & aturan bayar hanya bisa diubah dari tagihan paling lama, agar masa layanan tidak tertagih dua kali.
- Bila ada riwayat Ubah Paket, perubahan sejak awal siklus itu dibatalkan dan diganti satu baris koreksi (`pricingFor` membaca harga dari riwayat).

### Perubahan status layanan (`ServiceBillingLifecycle`)

| Kejadian | Bayar di awal (prepaid, hanya bila prorata aktif kecuali putus) | Bayar di akhir (postpaid) |
|---|---|---|
| Suspend tanggal S | Tagihan siklus S dipotong sampai S−1. Tagihan siklus sesudahnya jadi 0 hari (dibatalkan bila belum dibayar). Kelebihan bayar pindah ke saldo | Tagihan `final` (awal siklus s/d S−1) terbit, jatuh tempo hari itu |
| Restore tanggal R | R s/d akhir siklus ditagih, ditambah periode yang terlewat selama suspend | Pemakaian R s/d akhir siklus ditagih di tanggal tagih berikutnya |
| Putus tanggal T | Dipotong seperti suspend. Hari yang sudah dibayar tapi tak terpakai jadi saldo, lalu sisanya masuk antrian refund | Seperti suspend |

Hitung ulang nominal dilakukan oleh `BillingAdjustmentService`: `total = langganan + instalasi + pajak − kompensasi`. Pembayaran lama tidak diubah. Kelebihannya dipindah ke saldo dengan satu baris `payments` **negatif** bermetode `deposit`, sehingga laporan yang menjumlah `payments` tetap konsisten.

---

## 3. Outstanding dan overdue (`Billing` model)

- `outstandingAmount() = total_amount − jumlah payments`, minimal 0. Bernilai 0 bila status bukan `unpaid`.
- Overdue **dihitung, tidak disimpan**: `status = unpaid` dan `due_date < hari ini` (`scopeOverdue`, `isOverdue`, `daysPastDue`).
- Kandidat suspend: overdue lebih dari `config:suspend_after_days` hari (bawaan 15), dihitung di `BillingStatsService::suspensionCandidates`.
- Review Suspend punya dua pilihan:
  - beri toleransi (tanggal dan catatan),
  - suspend, lewat MikroTik bila layanan sudah dipetakan (lihat bagian 9).

---

## 4. Invoice

- Invoice admin: `GET /billings/{billing}/invoice` (`BillingController@invoice`).
- Invoice portal pelanggan: `/portal/tagihan/{invoice}/invoice`.
- Halaman bayar publik tanpa login: `/bayar/{invoice_number}`, memakai signed URL.
- Kwitansi kolektif: `resources/views/collection/my/kwitansi.blade.php`. Setiap cetak ulang ditandai "CETAK ULANG ke-N" dan dicatat ke audit.

---

## 5. Pembayaran (`PaymentService`)

- `record()`:
  - mengunci tagihan;
  - hanya tagihan `unpaid` yang bisa dibayar;
  - nominal harus antara 1 dan sisa tagihan;
  - tagihan menjadi `paid` (dengan `paid_at`) bila lunas;
  - audit `payment.recorded` ditulis dalam transaksi yang sama.
- `recordWithExcess()`: kelebihan bayar dipakai berurutan:
  1. melunasi tagihan ini,
  2. melunasi tagihan lain yang belum lunas, jatuh tempo terlama dulu, masing-masing dengan baris pembayaran sendiri,
  3. sisanya menjadi deposit dengan sumber `overpayment`.
- Info bank pengirim untuk metode transfer, verifikasi mutasi, dan kunci data setelah diverifikasi: lihat [PAYMENTS.md](../PAYMENTS.md).
- Notifikasi bukti bayar diantrikan setelah commit.

### Pembayaran online (`OnlinePaymentService`, Duitku)

- Status **hanya** berubah dari callback yang lolos verifikasi signature dan nominal, atau dari cek status ke Duitku. Tidak ada jalur lain.
- Jalur cadangan:
  - `payments:sync-online` (30 menit, maks. 20 transaksi),
  - `payments:reconcile-online` (03:15).
- Isi saldo lewat online (`depositCheckout`) ditolak selama customer masih punya tunggakan.

---

## 6. Deposit / saldo (`DepositService`)

- Deposit baru dari sumber `manual` dan `first_billing` **ditolak** selama customer punya tagihan belum lunas (`arrearsBlocker`). Uang dicatat sebagai pembayaran tagihan, dan kelebihannya otomatis menjadi deposit.
- `allocate()`: saldo memotong tagihan. Customer dan tagihan dikunci, lalu dicatat sebagai `payments` metode `deposit` dan `deposit_allocations`.
- Alokasi otomatis berjalan saat generate dan saat tagihan baru terbit (`autoAllocate`, `allocateCustomer`).
- Refund deposit (`refund`) adalah kas keluar.

Catatan: deposit yang diterima lewat transfer belum menyimpan bank pengirim, berbeda dengan pembayaran tagihan.

---

## 7. Kompensasi (`CompensationService`)

- Downtime: `harga × menit gangguan ÷ menit siklus`. Gangguan yang melewati pergantian siklus dipecah per siklus.
- Persentase: `harga × persen`, maksimal satu per layanan per periode.
- Downtime yang tumpang tindih ditolak.
- Hanya kompensasi yang **disetujui** yang memotong tagihan. Urutannya:
  1. tagihan siklus itu bila belum lunas,
  2. sisanya ke tagihan berikutnya.

  Kompensasi tidak dijadikan deposit, supaya tidak terhitung sebagai uang terkumpul.
- Kompensasi yang sudah disetujui hanya bisa dibatalkan dengan alasan, lalu diajukan ulang. Bila potongannya sudah dipakai di tagihan **lunas**, hanya pemegang `compensations.cancel-paid` (superadmin, 2026-12-28): total tagihan naik sebesar potongan, statusnya kembali belum lunas, pembayaran tidak diubah, dan saldo deposit otomatis dipakai untuk kekurangannya. Ditolak bila revenue share tagihan itu sudah dicairkan.

---

## 8. Target penagihan (`CollectionTargetService`)

Untuk periode M:

- **Basis target** = total tagihan periode M yang tidak dibatalkan (setelah prorata dan kompensasi) dikurangi bagian yang dibayar dari deposit. Tunggakan lama tidak menambah target.
- **Pencapaian** dijumlahkan dari:
  - pembayaran non-deposit atas tagihan (periode mana pun) yang **lunas** di bulan M,
  - deposit tunai/transfer/online yang diterima di bulan M,
  - dikurangi refund deposit di bulan M.

  Tagihan yang baru dibayar sebagian belum dihitung. Pencapaian bisa melebihi 100%.
- Target 1 dan Target 2 diambil dari `config:collection_target_1` dan `_2` (bawaan 95% dan 100%), lalu di-snapshot per periode saat generate.
- Target per **petugas kolektif** dihitung terpisah: lihat [COLLECTION.md](../COLLECTION.md) bagian 6.

---

## 9. Suspend dan restore jaringan (`Network/*`)

- Layanan yang sudah dipetakan PPPoE diproses lewat `NetworkActionService::request()`, lalu job `ExecuteNetworkAction` di antrian `network`, lalu RouterOS API. Status Billing baru berubah **setelah profil di router terverifikasi**.
- Layanan tanpa pemetaan: status diubah langsung di Billing. Ini ditolak bila `NETWORK_REQUIRE_MAPPING=true`.
- Cara isolir diatur per router di kolom `network_routers.isolation_profile`: bila diisi, secret dipindah ke profil itu (router produksi memakai `expired`); bila kosong, secret di-*disable*.
- Retry: `network:process-actions` jalan setiap menit. Kesehatan dan sinkronisasi router: `network:monitor` dengan koneksi API tetap (health 2 menit termasuk monitoring client, sync 15 menit; ±1 login API per jam per router).
- Dedicated / mitra tidak memakai PPPoE: monitoring lewat `DedicatedMonitoringService` + `IpProbe` (`network:ping-dedicated` tiap menit, ping ICMP dari server atau TCP connect ke port). Down setelah gagal ≥ `DEDICATED_DOWN_GRACE_MINUTES` (3) → `network_monitor_events` kind `client`, `details.priority = high`. Tanpa notifikasi per pelanggan; teknisi membaca `priority: high` dari API monitoring.

---

## 10. Verifikasi dan rekonsiliasi

| Jenis | Arti | Tempat |
|---|---|---|
| Verifikasi pembayaran | Petugas menandai bahwa pembayaran transfer cocok dengan mutasi bank | [PAYMENTS.md](../PAYMENTS.md) bagian 5 |
| Rekening tujuan transfer | Setiap transfer baru dicatat bersama rekening perusahaan penerimanya (`company_bank_accounts`); wajib selama ada rekening aktif, opsional untuk setoran kolektif. Tidak mengubah nominal / status tagihan. Data transfer per rekening & tanggal tersedia di `GET /api/v1/payments/transfers` untuk dicocokkan dengan mutasi bank (integrasi penyedia mutasi belum dibuat) | [PAYMENTS.md](../PAYMENTS.md) bagian 4a |
| Pengesahan kwitansi kolektif | Uang yang diterima petugas baru menjadi `payments` setelah disahkan admin/operator | [COLLECTION.md](../COLLECTION.md) bagian 5 |
| Rekonsiliasi online | Transaksi Duitku yang callback-nya hilang atau terbayar tanpa catatan pembayaran | `payments:reconcile-online` |
| Konflik sinkronisasi offline | Item dari aplikasi kolektif yang ditolak server masuk daftar pemeriksaan | [COLLECTION.md](../COLLECTION.md) bagian 10 |

---

## 11. Notifikasi (`Notification/*`)

- Pesan tidak dikirim langsung. Pesan ditulis ke `notification_logs` dengan status `pending`.
- `notifications:dispatch` mengirimnya setiap menit antara 07:00 dan 21:00 lewat driver `log`, `fonnte` (WhatsApp), atau `telegram`.
- Pengingat dibuat pukul 08:00 sesuai `config:notify_due_reminder_days` dan `config:notify_overdue_days`.
- Template pesan diatur di `config:template_*`. Saklar global: `config:notification_whatsapp_enabled` dan `config:notification_telegram_enabled`.

---

## 12. Saldo awal / migrasi piutang (`OpeningBalanceService`)

Dipakai sekali (atau beberapa batch) saat cut-over dari pembukuan lama. Rinciannya ada di [OPENING-BALANCE.md](OPENING-BALANCE.md).

- **Tunggakan lama** disimpan sebagai tagihan `opening` di periode bulan asalnya. Nominalnya adalah **sisa** yang belum dibayar. Nominal asli dan bagian yang sudah dibayar disimpan di `prorate_snapshot` lalu ditampilkan di invoice. Tidak ada baris `payments` yang dibuat.
- **Bayar di muka** disimpan sebagai deposit sumber `opening` dengan `is_cash = false` dan tanggal terima sehari sebelum cut-over. Deposit ini otomatis memotong tagihan pertama hasil generate.
- Tagihan `opening` **tidak pernah dihitung ulang**: dilewati oleh suspend/restore, kompensasi, dan ubah paket. `BillingAdjustmentService` menolaknya.
- Selain itu tagihan `opening` diperlakukan sama seperti tagihan biasa:
  - outstanding dan overdue (jatuh tempo asli),
  - Review Suspend,
  - penagihan kolektif,
  - pembayaran manual, Duitku, portal,
  - target (pelunasannya dihitung sebagai pencapaian tunggakan di bulan lunas).
- Tidak ada notifikasi saat posting. Audit: `opening_balance.posted` dan `opening_balance.reverted`, satu event per batch.

## 13. Rekap Bayar Tahunan (`PaymentMatrixService`, `PaymentMatrixExport`)

- Dua dasar (`basis`): `payment` (bawaan di web; uang di bulan diterima, dari `FinanceFeed::incomingByService`) dan `invoice` (uang di bulan tagihan). Status sel selalu dari tagihan bulan itu. Dashboard memakai pembagian yang sama (`NetRevenueService::month`).
- Satu baris per **layanan**: layanan aktif/suspend, ditambah layanan lain yang punya tagihan di tahun itu. Diurutkan per desa (`customers.village`) lalu nama.
- Kolom bulan memakai **bulan periode tagihan**. Beberapa tagihan dalam satu bulan (mis. prorata + reguler) dijumlah. Kolom ditampilkan sampai bulan berjalan, atau sampai periode terjauh yang sudah dibuat.
- Status sel dihitung dari tagihan yang tidak dibatalkan:
  - `paid`: lunas, ada uang masuk (metode selain `deposit`).
  - `deposit`: lunas seluruhnya dari deposit → tampil "lunas".
  - `compensated`: lunas tanpa uang, karena kompensasi.
  - `partial`: masih `unpaid` tetapi sudah ada pembayaran.
  - `unpaid`: belum dibayar sama sekali (kosong); `overdue` bila lewat jatuh tempo.
  - `none`: belum ada tagihan. `cancelled`: semua tagihannya dibatalkan.
- Nominal sel = uang untuk bulan itu: pembayaran di web, dikurangi kelebihan yang dipindah ke saldo deposit (saldo itu melunasi bulan lain), ditambah *dibayar sebelum migrasi* (Tagihan Manual & saldo awal).
- Tanda tambahan: `comp > 0` (ada `compensation_applications`) dan `+dep` (lunas sebagian dari deposit).
- Nominal ditampilkan dalam ribuan. Excel memakai angka (bisa dijumlah) kecuali sel bertanda.
- Akses: `reports.view` / `collection.view` / `collection.report` melihat semua. User yang hanya punya `collection.tasks` (petugas) dibatasi ke layanan dengan penugasan aktif atas namanya di periode tahun itu, dan tidak mendapat tautan ke tagihan bila tidak punya `billings.view`.
- Hanya membaca; tidak mengubah data.
