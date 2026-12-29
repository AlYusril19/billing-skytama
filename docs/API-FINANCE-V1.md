# API Finance v1: panduan untuk tim web finance

API **hanya baca**. Web finance menarik semua uang masuk dan keluar dari billing. Setiap uang muncul **tepat satu baris**, dan
yang dibatalkan tetap dikirim. Verifikasi, deposit, dan refund tetap dikerjakan di billing. Bentuk umumnya sama dengan API
finance web teknisi; perbedaannya di §8.

## 1. Akses

- Alamat dasar: `https://<domain-billing>/api/v1/finance`
- Key dari menu **Sistem → Klien API**. Klien harus dicentang izin **`finance.read`**; izin ini tidak pernah diberikan otomatis.
- Header: `X-API-Key: <key>` dan `Accept: application/json`. Simpan key di server finance, jangan di browser.
- Production wajib HTTPS (`403` bila bukan). Bila server di belakang proxy yang tidak meneruskan status HTTPS, atur
  `FINANCE_API_REQUIRE_HTTPS=false`.
- Batas **120 permintaan per menit per klien** (`FINANCE_API_PER_MINUTE`).

| Kode | Arti |
|---|---|
| 200 | Berhasil |
| 401 | Key tidak ada, salah, atau dinonaktifkan |
| 403 | Tanpa izin `finance.read`, IP tidak diizinkan, bukan HTTPS, atau URL bukti kedaluwarsa |
| 404 | Data tidak ditemukan |
| 422 | Parameter salah (`errors` per parameter) |
| 429 | Terlalu banyak permintaan; ulangi setelah `Retry-After` |

## 2. Format umum

- Uang: rupiah bulat (integer). Waktu: ISO-8601 Asia/Jakarta. Tanggal: `YYYY-MM-DD`.
- `null` berarti tidak tercatat. API tidak menebak.
- `id` berupa **teks dan tidak pernah berubah**: `bayar-12`, `deposit-5`, `duitku-9`, `refund-3`, `refund-layanan-4`,
  `revenue-share-7`. Simpan di finance dengan kunci `billing` + `id`, lalu timpa bila datang lagi.

## 3. Mulai memakai: tanggal mulai dan saldo awal

Data lama tidak dilengkapi. Finance menentukan **tanggal mulai**, mengisi **saldo awal** sendiri, dan hanya mencatat baris dengan
`tanggal_bayar` pada atau setelah tanggal itu.

1. Tarikan pertama: `dari=<tanggal mulai>`, ikuti `kursor_berikut` sampai `null`. Catat waktu mulai tarikan.
2. Tarikan berikutnya: `diubah_sejak=<waktu mulai tarikan sebelumnya dikurangi 5 menit>`, **tanpa `dari`**. Baris yang sama bisa
   datang lagi; timpa berdasarkan `id`.
3. Baris dengan `tanggal_bayar` sebelum tanggal mulai perlu diputuskan finance, karena bisa mengubah saldo awal:
   - `dicatat.pada` setelah tanggal mulai: pembayaran lama yang baru dicatat.
   - `dibatalkan.pada` setelah tanggal mulai: transaksi lama yang dibatalkan.
   - selain itu (mis. hanya diverifikasi): abaikan, sudah termasuk saldo awal.

## 4. Endpoint

| Endpoint | Isi |
|---|---|
| `GET /uang-masuk`, `GET /uang-keluar` | Daftar per halaman |
| `GET /uang-masuk/{id}`, `GET /uang-keluar/{id}` | Satu baris + `url_bukti` |
| `GET /rekening` | Rekening bank dan kas tunai perusahaan |
| `GET /ringkasan?dari=&sampai=` | Total periode |

Parameter daftar:

| Parameter | Isi |
|---|---|
| `dari`, `sampai` | Rentang `tanggal_bayar` |
| `diubah_sejak` | ISO-8601; tanpa zona dianggap WIB |
| `per_halaman` | 1–500, bawaan 100 |
| `kursor` | `kursor_berikut` dari halaman sebelumnya (parameter lain harus tetap sama) |

Respons: `{"data": [...], "kursor_berikut": "..."}`; `null` berarti halaman terakhir.

### Uang masuk

```json
{
  "id": "bayar-12", "jenis": "pembayaran", "status": "dikonfirmasi", "metode": "transfer", "jumlah": 150000,
  "tanggal_bayar": "2026-12-24", "waktu_transfer": null, "tanggal_transfer": "2026-12-24",
  "tagihan": {"id": 40, "nomor": "INV261200040"},
  "pelanggan": {"jenis": "pelanggan", "id": 7, "nama": "Budi"},
  "rekening_tujuan": {"id": "bank-1", "jenis": "bank", "nama": "BCA 123", "bank": "BCA", "kode_bank": "BCA", "nomor": "123", "atas_nama": "PT Contoh"},
  "pengirim": {"nama": "BUDI", "bank": "BRI", "rekening": "777"},
  "nomor_referensi": "TRF-9", "kelompok": null, "catatan": null,
  "dicatat": {"oleh_id": 3, "oleh": "Admin", "pada": "2026-12-24T09:00:00+07:00"},
  "diverifikasi": null, "dibatalkan": null, "ada_bukti": true, "perlu_dicek": [], "diubah_at": "2026-12-24T09:00:00+07:00"
}
```

| Field | Isi |
|---|---|
| `jenis` | `pembayaran` (tagihan), `deposit` (saldo pelanggan), `duitku` (online) |
| `status` | `dikonfirmasi`, `belum_diterima` (tunai belum diterima admin), atau `dibatalkan`. Hanya `dikonfirmasi` yang dihitung |
| `metode` | `tunai`, `transfer`, `qris`, `lainnya`, `duitku` |
| `rekening_tujuan` | Rekening bank (`bank-1`) atau kas tunai (`kas-1`); sama dengan id di `/rekening` |
| `kelompok` | Kode sama = berasal dari satu penerimaan uang (kelebihan bayar, kwitansi kasir, satu kunjungan kolektor) |
| `dibatalkan` | `{oleh_id, oleh, pada, alasan}` |

Satu transfer yang melunasi beberapa tagihan dikirim sebagai beberapa baris. Untuk mencocokkan mutasi bank, **jumlahkan baris
dengan `kelompok` yang sama**.

**Duitku** (`duitku-{id}`) selalu satu baris per transaksi, dengan field tambahan: `biaya_admin`, `jumlah_bersih`,
`penanggung_biaya` (`perusahaan`/`pelanggan`), `tanggal_settlement`, `kanal`, `nomor_pesanan`, `rincian` (tagihan dan saldo yang
terisi), `uji_coba`. `jumlah` adalah nilai kotor; yang masuk rekening adalah `jumlah_bersih`. Biaya yang belum diketahui `null`
dan terisi belakangan, lalu barisnya datang lagi lewat `diubah_sejak`.

### Uang keluar

`id`, `jenis` (`refund_deposit`, `refund_layanan`, `revenue_share`), `nomor`, `status` (`dibayar` atau `dibatalkan`; hanya `dibayar` yang dihitung), `metode`, `jumlah`,
`tanggal_bayar`, `penerima` `{jenis, id, nama, bank, rekening, atas_nama}`, `rekening_sumber`, `nomor_referensi`, `catatan`,
`dicatat`, `dibatalkan`, `ada_bukti`, `perlu_dicek`, `diubah_at`.

### Bukti

`url_bukti` berlaku 10 menit dan dibuka tanpa key. Minta detail lagi bila kedaluwarsa. Jangan simpan URL-nya.

### Ringkasan

`uang_masuk` dan `uang_keluar` (`jumlah`, `banyak`, `per_rekening[]`), `dibatalkan` di keduanya (`jumlah`, `banyak`; tidak termasuk total), `duitku` (kotor, biaya, bersih,
yang biayanya belum diketahui), `tunai_belum_diterima` (`jumlah`, `banyak`, `per_orang[]` menurut akun yang mencatat), dan `menunggu_pengesahan_kolektor` (keduanya keadaan saat ini, belum termasuk uang masuk). Total Duitku
sudah termasuk di `uang_masuk`; jangan dijumlahkan lagi.

## 5. Apa yang dikirim dan tidak

| Kejadian di billing | Di API |
|---|---|
| Pembayaran tagihan | `bayar-{id}` |
| Tunai diterima operator, kasir, atau owner | `status` `belum_diterima`, `rekening_tujuan` `null` |
| Tunai itu dicentang admin (Terima Tunai) | `id` yang sama, `dikonfirmasi`, rekening Cash Finance, `tanggal_bayar` = tanggal dicentang (WIB) |
| Centang admin dibatalkan | `id` yang sama, kembali `belum_diterima` |
| Transaksi apa pun dibatalkan | `id` yang sama, status `dibatalkan`, `diubah_at` baru; isi lainnya tetap |
| Kwitansi kasir atau kelebihan bayar dibatalkan | Semua baris dengan `kelompok` yang sama ikut `dibatalkan` |
| Deposit diterima, kelebihan bayar, titipan kasir | `deposit-{id}` |
| Saldo dipakai membayar tagihan | Tidak dikirim: uangnya sudah tercatat saat deposit diterima |
| Saldo awal migrasi, penyesuaian prorata | Tidak dikirim: bukan uang baru |
| Transaksi Duitku lunas | `duitku-{id}`; pembayaran dan saldonya hanya muncul di `rincian` |
| Transaksi uji Duitku (sandbox) | Tidak dikirim di production; di luar production `uji_coba: true` |
| Setoran kolektor, konfirmasi transfer mitra | Dikirim setelah disahkan |
| Refund layanan | `refund-layanan-{id}`, satu baris walau mengambil beberapa deposit |
| Refund saldo lainnya | `refund-{id}` |
| Revenue share dicairkan | `revenue-share-{id}` |
| Refund layanan / revenue share dibayar ulang setelah batal | Baris baru dengan `id` dan `nomor` baru; yang lama tetap `dibatalkan` |
| Revenue share dijadikan saldo | Tidak dikirim: tidak ada uang yang berpindah |

Tunai yang dicatat admin langsung `dikonfirmasi`. Barisnya selalu per pembayaran pelanggan, bukan total per hari atau per orang; admin yang
mencentang ada di `diverifikasi`. `belum_diterima` jangan dibukukan. Kalau baris yang sudah dibukukan kembali menjadi
`belum_diterima`, minta finance memeriksanya. Saat mengisi saldo awal, jangan hitung tunai yang belum diterima admin: barisnya
baru `dikonfirmasi` setelah dicentang.

Setoran **tunai** kolektor memakai tanggal **disahkan** sebagai `tanggal_bayar`, karena saat itulah uangnya
masuk kas. Bila yang mengesahkan operator, uangnya menunggu centang admin dan memakai tanggal centang itu. Laporan
pembayaran di billing tetap memakai tanggal pelanggan membayar, jadi keduanya bisa berbeda hari.

## 6. `perlu_dicek`

Baris tetap dikirim dan dihitung, tetapi datanya kurang lengkap.

| Kode | Arti |
|---|---|
| `rekening_tujuan_kosong`, `kas_kosong` | Rekening atau kas penerima tidak tercatat (data lama atau aplikasi lama) |
| `sumber_kosong` | Rekening atau kas sumber tidak tercatat |
| `metode_tidak_dikenal` | Metode kosong atau di luar daftar |
| `deposit_tanpa_saldo`, `duitku_tanpa_transaksi` | Dicatat manual sebagai deposit/Duitku tanpa data pendukung; cek kemungkinan ganda |
| `belum_tercatat` | Duitku lunas tetapi belum masuk ke tagihan atau saldo |
| `rincian_berbeda` | Jumlah `rincian` tidak sama dengan nilai transaksi |
| `nominal_berpecahan` | Nominal asli punya desimal dan dibulatkan |

## 7. Pemeriksaan di server billing

`php artisan finance:cek --dari=2026-12-01 --sampai=2026-12-31` (hanya baca) menampilkan total, id ganda, selisih ringkasan, baris
`perlu_dicek`, pembayaran yang mirip ganda, dan setelan zona waktu. Jalankan sebelum finance mulai menarik data.

## 8. Yang perlu diketahui

- **Pembatalan** tersedia untuk semua transaksi selain Duitku, dengan alasan dan persetujuan superadmin / owner. Artinya *salah
  catat*: uangnya tidak pernah berpindah, jadi balik jurnalnya. Uang yang benar diterima lalu dikembalikan muncul sebagai refund.
- Pembatalan bisa terjadi lama setelah `tanggal_bayar`, termasuk pada periode yang sudah ditutup di finance. `tanggal_bayar` tidak
  berubah; pakai `dibatalkan.pada` bila koreksinya dicatat di periode berjalan.
- Yang tetap tidak bisa dibatalkan: kelebihan bayar lama tanpa `kelompok`, pembayaran tagihan yang pernah disesuaikan dan uangnya
  sudah dipindah ke saldo, serta refund layanan lama tanpa rincian saldo.
- Semua tunai dari billing masuk ke **satu kas**, Cash Finance. Perpindahan antar kas (mis. ke brankas owner atau setor ke bank) tidak dicatat di billing; catat di finance.
- Beda dari teknisi: `id` berupa teks, key lewat `X-API-Key`, dan `rekening_tujuan` bisa berupa kas.
- Endpoint lama (`/payments`, `/payments/gateway`, `/payments/transfers`, `/deposits`) saling tumpang tindih. Jangan dijumlahkan
  untuk pembukuan.
- Kasir loket, setoran tunai kolektor, Duitku, dan revenue share memakai tanggal WIB, walau server masih `APP_TIMEZONE=UTC`. Yang tanggalnya
  diisi orang lewat form dikirim apa adanya; di server UTC, form itu mengisi tanggal kemarin sampai pukul 07.00 WIB.
