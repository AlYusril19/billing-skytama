# Rancangan: Migrasi Saldo Awal (Opsi B)

> **Status: SUDAH DIBUAT (29 Nov 2026), belum di-commit.** Keputusan K1–K9 disetujui pemilik apa adanya. Menu: **Penagihan → Saldo Awal (Migrasi)** (`/opening-balances`), permission `billing.opening-balance`. Test: `tests/Feature/Finance/OpeningBalanceTest.php` (10 test).

## 0. Hasil implementasi & penyesuaian dari rancangan

| Bagian | Implementasi |
|---|---|
| Service | `App\Services\Billing\OpeningBalanceService` (template, preview, analyze, post, revertBlockers, revert) |
| Tabel | `opening_balance_batches` (migration `2026_12_05_100000`). ID tagihan, deposit, dan periode yang dibuat batch disimpan di kolom `items` (JSON). |
| Status batch | Hanya `posted` dan `reverted`. Pratinjau **tidak** disimpan di database, tetapi di cache selama 60 menit (pola sama dengan import customer). |
| Tagihan | `billing_type = opening`, nomor `MIG` + `YYMM` + 5 digit. Nomor urut **berbagi deret** dengan invoice lain di periode itu, jadi tagihan susulan `INV…` tidak bentrok. |
| Periode | Periode yang belum ada dibuat berstatus `closed`. Periode yang **sudah ada** (misalnya sudah di-generate) tidak diubah statusnya; pratinjau memberi peringatan. |
| Satu customer, tunggakan + saldo sekaligus | **Ditolak**, admin diminta menghitung selisihnya di pembukuan lama. Ini mencegah alokasi otomatis yang mengirim WA "pembayaran diterima" saat posting. |
| Pembatalan | Tagihan batch dihapus **permanen** (indeks unik periode+layanan juga berlaku untuk baris soft-delete, jadi impor ulang harus tetap bisa). Deposit dihapus. Periode yang dibuat batch dihapus bila kosong. Diblokir bila ada pembayaran, transaksi online, kompensasi, penugasan kolektif, setoran, atau saldo terpakai. |
| File yang sama | Ditolak bila hash file sudah diposting dan batchnya belum dibatalkan. |
| API key | Ditolak (403) untuk preview, post, dan revert. Pelaku harus user login. |
| Filter | Daftar tagihan web dan API `GET /billings?billing_type=opening`. Label "Saldo awal" di daftar, detail, invoice, dan portal. Objek API Billing mendapat field `opening`. |
| Penjaga | `ServiceBillingLifecycle` (suspend/restore), `BillingAdjustmentService::recalculate` (melempar `DomainException`), `CompensationService::applyPendingTo`, `PackageChangeService` (tagihan terdampak dan cek periode ditutup). Scope baru: `Billing::systemManaged()`. |

## 1. Tujuan

Saat Billing mulai dipakai di perusahaan yang sudah berjalan, piutang lama dari sistem/pembukuan sebelumnya harus masuk **tanpa** melewati logika generate atau prorata, dan **tanpa** mengacaukan laporan kas maupun target.

Kasus yang harus tertangani:

| Kasus | Contoh |
|---|---|
| Menunggak beberapa bulan, tidak berurutan | Juli dan September belum bayar, Agustus sudah |
| Bayar sebagian | Tagihan Oktober Rp150.000, sudah dibayar Rp50.000 |
| Bayar di muka / kelebihan bayar | Sudah bayar Desember dan Januari, atau ada sisa lebih Rp25.000 |
| Layanan sedang disuspend dan menunggak | Status suspend dibawa, tunggakannya juga |
| Layanan sudah putus, utang belum lunas | Piutang tetap tercatat untuk ditagih |
| Lunas semua | Tidak perlu baris saldo awal apa pun |

## 2. Keputusan yang dibutuhkan (dengan usulan)

| # | Pertanyaan | Usulan | Alasan |
|---|---|---|---|
| K1 | Tanggal cut-over | Tanggal 1 sebuah bulan, misalnya **1 Desember 2026**. Periode pertama yang di-generate Billing adalah periode bulan itu. | Batas yang jelas antara data lama dan data baru |
| K2 | Bayar sebagian dicatat bagaimana? | **Nominal tagihan saldo awal = sisa yang belum dibayar.** Nominal asli dan yang sudah dibayar disimpan sebagai keterangan dan ditampilkan di invoice/kwitansi. | Total pembayaran dijumlahkan di 18 file (laporan, target, kolektif, portal, notifikasi). Pembayaran "migrasi" akan bocor ke laporan kas bila satu tempat saja lupa difilter. |
| K3 | Jatuh tempo tunggakan lama | **Tanggal jatuh tempo asli** | Umur piutang akurat. Pengingat overdue tidak terkirim massal, karena pengingat hanya dikirim pada hari ke-1 dan ke-7 tepat setelah jatuh tempo. |
| K4 | Hari pertama, semua penunggak muncul di Review Suspend | Admin memberi **toleransi massal** sampai tanggal tertentu (fitur toleransi sudah ada), lalu suspend dilakukan bertahap | Supaya tidak ada suspend serentak di hari pertama |
| K5 | Pelunasan tunggakan lama setelah cut-over dihitung ke target bulan berjalan? | **Ya**, sesuai aturan target sekarang (pelunasan tunggakan ikut pencapaian) | Tidak perlu mengubah rumus target |
| K6 | Harga yang dipakai | **Nominal sesuai pembukuan lama**, bukan harga paket sekarang | Itu yang benar-benar ditagihkan dulu |
| K7 | Bayar di muka | Dicatat sebagai **saldo deposit** sumber `opening`, `is_cash = false` (uangnya diterima sebelum cut-over, jadi bukan kas bulan ini). Otomatis memotong tagihan pertama hasil generate. | Memakai mekanisme deposit yang sudah ada |
| K8 | Bulan cut-over sudah ditagih di sistem lama? | Bila **ya**, tagihan itu diimpor sebagai saldo awal, dan periode cut-over di-generate untuk layanan yang belum punya tagihan saja (generate memang idempoten per layanan per periode) | Mencegah tagihan ganda |
| K9 | Sumber data | Excel hasil rekap dari pembukuan lama, satu baris per pelanggan per bulan | Mengikuti pola import customer yang sudah ada |

## 3. Rancangan data

### 3.1 Tagihan saldo awal

Memakai tabel `billings` yang sudah ada. **Tidak perlu tabel baru untuk tagihan.**

| Kolom | Isi |
|---|---|
| `billing_type` | `opening`, nilai baru. Kolom `varchar(20)`, jadi tidak perlu ubah skema. Ditambahkan ke `Billing::TYPES` dengan label "Saldo awal". |
| `billing_period_id` | Periode bulan asal (Juli, September, ...). Periode lama dibuat dengan status **`closed`**, jadi tidak bisa di-generate. |
| `invoice_number` | Prefix terpisah, misalnya `MIG` + `YYMM` + urut (`MIG260700001`) |
| `total_amount`, `subscription_amount`, `monthly_price` | Sisa yang belum dibayar (K2). `monthly_price` diisi nominal asli. |
| `installation_fee`, `discount`, `tax` | 0 |
| `period_start` / `period_end` | Tanggal siklus asli bila diketahui. Bila tidak, tanggal 1 sampai akhir bulan. |
| `due_date` | Jatuh tempo asli (K3) |
| `prorate_snapshot` | JSON keterangan migrasi: `{"opening": true, "batch": "...", "original_amount": 150000, "paid_before_cutover": 50000, "source_ref": "...", "row": 12}` |
| `notes` | Catatan dari Excel |

Batasan yang sudah ada dan tetap berlaku:

- Unik `(billing_period_id, customer_service_id)`: maksimal satu tagihan per layanan per bulan.
- `customer_service_id` wajib diisi. Customer dan layanannya harus diimpor lebih dulu lewat Import Customer.

### 3.2 Batch impor (tabel baru `opening_balance_batches`)

| Kolom | Isi |
|---|---|
| `id`, `code` | Misalnya `OB-20261201-01` |
| `cutover_date` | K1 |
| `status` | `posted`, `reverted` (pratinjau hanya di cache) |
| `file_name`, `file_hash` | Mencegah file yang sama diimpor dua kali |
| `rows_total`, `billing_count`, `billing_amount`, `deposit_count`, `deposit_amount` | Angka untuk rekonsiliasi |
| `control_total` | Total piutang dari pembukuan lama, diisi admin. Batch hanya bisa diposting bila total impor = total kontrol. |
| `posted_by`, `posted_at`, `reverted_by`, `reverted_at`, `revert_reason` | Jejak |

Setiap tagihan atau deposit hasil impor menyimpan kode batch di snapshot/notes. Tujuannya supaya batch bisa dibatalkan.

### 3.3 Saldo di muka

Ditulis ke `customer_deposits` dengan:

- `source = 'opening'` (sumber baru di `CustomerDeposit::SOURCES`),
- `is_cash = false`,
- `received_date` = sehari sebelum cut-over.

Sumber `opening` **tidak** masuk `ARREARS_BLOCKED_SOURCES`. Jadi pelanggan yang menunggak sekaligus punya kelebihan bayar tetap bisa diimpor, dan saldonya langsung memotong tunggakan tertua lewat `allocateCustomer()`.

## 4. Format Excel

Satu sheet `saldo_awal`, baris 1 berisi judul kolom:

| Kolom | Wajib | Contoh | Keterangan |
|---|---|---|---|
| `kode_customer` | ya | `CUS000123` | Harus sudah ada dan punya layanan |
| `jenis` | ya | `tagihan` / `saldo` | `saldo` = bayar di muka atau lebih bayar |
| `bulan` | ya untuk tagihan | `2026-07` | Bulan tagihan asal |
| `nominal_tagihan` | ya untuk tagihan | `150000` | Nominal asli bulan itu |
| `sudah_dibayar` | tidak | `50000` | Bayar sebagian sebelum cut-over |
| `jatuh_tempo` | tidak | `2026-07-05` | Kosong = tanggal tagih bulan itu (`config:billing_day`) |
| `nominal_saldo` | ya untuk saldo | `300000` | |
| `catatan` | tidak | `kartu bayar no. 45` | Referensi ke sumber lama |

Aturan validasi. Semua baris divalidasi dulu; bila satu baris salah, tidak ada yang disimpan.

- `sudah_dibayar` < `nominal_tagihan`. Baris yang lunas tidak perlu diimpor dan akan ditolak bila sisanya 0.
- `bulan` harus **sebelum** bulan cut-over. Satu customer tidak boleh punya dua baris dengan bulan yang sama.
- Layanan belum punya tagihan di bulan itu, termasuk dari batch lain.
- Peringatan (bukan penolakan):
  - nominal berbeda jauh dari harga paket sekarang,
  - customer berstatus prospek,
  - layanan `terminated` masih punya tunggakan.

## 5. Alur kerja

```
1. Import Customer & layanan (fitur yang ada) → status layanan sesuai kondisi nyata
2. Menu Saldo Awal → unggah Excel + isi tanggal cut-over & total kontrol
3. PRATINJAU (dry-run): tidak menyimpan apa pun.
   Per baris: OK / peringatan / error.
   Ringkasan per bulan & per customer. Selisih terhadap total kontrol.
4. POSTING (satu transaksi DB):
   buat periode lama (closed) bila belum ada → buat tagihan opening → buat deposit opening
   → alokasikan saldo ke tunggakan tertua → audit "opening_balance.posted" (1 event + ringkasan)
   TANPA notifikasi WA/Telegram.
5. Cek acak 10–20 customer bersama admin (outstanding di halaman customer & portal).
6. Generate periode cut-over seperti biasa.
7. Review Suspend → toleransi massal (K4).
```

**Batalkan batch:** hanya bila belum ada pembayaran, setoran kolektif, kompensasi, atau alokasi deposit baru pada tagihan batch itu. Pembatalan menghapus tagihan dan deposit hasil batch (soft delete), lalu dicatat ke audit dengan alasan.

## 6. Dampak ke kode yang sudah ada

Hasil pemeriksaan kode, 29 Nov 2026.

### Perlu dijaga (penjaga baru)

| Tempat | Risiko bila tidak dijaga | Penjagaan |
|---|---|---|
| `ServiceBillingLifecycle::suspended/restored/finalUsage` | Suspend setelah cut-over akan **memotong prorata** tagihan saldo awal yang siklusnya belum berakhir, misalnya tagihan November dengan siklus 5 Nov–4 Des | Lewati `billing_type = opening` |
| `BillingAdjustmentService::recalculate` | Hitung ulang mengubah nominal saldo awal | Tolak untuk tipe `opening` |
| `CompensationService::applyPendingTo` | Kompensasi gangguan baru memotong tunggakan lama | Lewati `opening`, supaya kompensasi hanya memotong tagihan hasil sistem |
| `PackageChangeService` (hitung ulang tagihan siklus berjalan) | Upgrade paket mengubah tagihan lama | Lewati `opening` |
| `BillingService::generate` / `billService` | Periode lama berstatus `closed`, jadi sudah aman (generate menolak periode closed) | Cukup test |
| Hapus/batalkan tagihan biasa | Admin membatalkan satu tagihan opening secara manual | Boleh, dengan alasan, seperti tagihan lain |

### Otomatis benar tanpa perubahan

| Fitur | Alasan |
|---|---|
| Outstanding, piutang, umur piutang | Dihitung dari `total_amount − payments`, dan nominal tagihan opening = sisa |
| Penagihan kolektif | `AssignmentService::scopedBillings` sudah mengambil tagihan belum lunas dari periode sebelumnya. Tunggakan Juli/September otomatis masuk tugas petugas dan kwitansi. |
| Pembayaran manual, Duitku, portal | Sama seperti tagihan biasa. Kelebihan bayar tetap ke tunggakan lain, lalu ke deposit. |
| Pengingat WA | Hanya dikirim pada tanggal tepat (H−3, H+1, H+7 dari jatuh tempo). Tagihan dengan jatuh tempo lama tidak memicu pesan massal. |
| Target penagihan bulan cut-over | Basis target hanya tagihan periode itu. Pelunasan tunggakan lama masuk pencapaian (K5). |
| Laporan kas | Tidak ada baris `payments` palsu, dan deposit opening `is_cash = false` |

### Perlu penyesuaian tampilan

- Label tipe "Saldo awal" di daftar tagihan, invoice, portal, dan kwitansi kolektif.
- Invoice saldo awal menampilkan: *"Tagihan Juli 2026 Rp150.000 · dibayar sebelum migrasi Rp50.000 · sisa Rp100.000"*.
- Filter "Saldo awal" di daftar tagihan dan laporan piutang.
- Laporan periode lama (Juli–November) diberi keterangan "periode migrasi, hanya berisi sisa piutang". Data periode itu tidak lengkap dan tidak dipakai untuk analisis pendapatan.

## 7. Permission, audit, API

- Permission baru `billing.opening-balance`, grup Penagihan. Bawaan hanya untuk superadmin/admin. **Tidak** untuk operator, karena fitur ini mengubah piutang massal.
- Audit:
  - `opening_balance.previewed` (opsional),
  - `opening_balance.posted` (ringkasan + daftar ID),
  - `opening_balance.reverted`.

  Satu event per batch, bukan per baris.
- API (opsional, untuk konsistensi API-first):
  - `POST /api/v1/opening-balances/preview`
  - `POST /api/v1/opening-balances`
  - `GET /api/v1/opening-balances/{batch}`
  - `POST /api/v1/opening-balances/{batch}/revert`

  Hanya untuk user login, bukan API key.

## 8. Rencana test

1. Impor tunggakan Juli dan September (Agustus kosong): dua tagihan, outstanding benar, Agustus tidak ada.
2. Bayar sebagian sebelum cut-over: nominal tagihan = sisa, keterangan nominal asli tersimpan.
3. Saldo di muka: deposit `is_cash = false`, otomatis memotong tunggakan tertua, tidak masuk kas.
4. Validasi: bulan ≥ cut-over ditolak, duplikat ditolak, customer tidak ada ditolak, satu error membatalkan semua.
5. Total impor ≠ total kontrol: posting ditolak.
6. Suspend setelah cut-over **tidak** mengubah tagihan opening. Hal yang sama untuk restore, kompensasi, dan upgrade paket.
7. Generate periode cut-over setelah impor: tidak ada tagihan ganda.
8. Tunggakan opening masuk penugasan kolektif. Setoran yang disahkan melunasinya.
9. Bayar via portal atau Duitku untuk tagihan opening.
10. Pembatalan batch ditolak bila sudah ada pembayaran. Bila belum, berhasil dan tercatat di audit.
11. Tidak ada notifikasi yang terkirim saat posting.
12. Laporan kas bulan cut-over tidak berubah oleh impor.

## 9. Perkiraan pekerjaan

| Bagian | Isi |
|---|---|
| Migration | Tabel `opening_balance_batches` dan permission `billing.opening-balance` |
| Service | `OpeningBalanceService` (preview, post, revert) + pembaca Excel (openspout, seperti import customer) |
| Penjaga | 4 tempat di bagian 6 |
| Web | Menu Saldo Awal (unggah → pratinjau → posting → riwayat batch), template Excel |
| API | 4 endpoint (opsional) |
| Tampilan | Label dan keterangan saldo awal di 4 tampilan |
| Test | ±12 test (bagian 8) |
| Dokumen | BUSINESS-LOGIC, DEPLOYMENT (langkah cut-over), DECISIONS, CHANGELOG |
