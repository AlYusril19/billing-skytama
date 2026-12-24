# Rancangan API Finance Billing

Status: disetujui owner dan dikerjakan 2026-12-24, dengan penyesuaian: **aturan ini hanya untuk data baru**. Data lama tidak
dilengkapi atau dihubungkan ulang; web finance mulai dari tanggal yang ditentukan dengan saldo awal sendiri. Bagian di bawah
yang menyebut pengisian data lama tidak dikerjakan. Kontrak yang berlaku: [API-FINANCE-V1.md](../../API-FINANCE-V1.md).

## 1. Tujuan

Web finance (belum dibuat) menarik semua uang masuk dan keluar billing. Setiap uang muncul **tepat satu kali**, dan yang
dibatalkan tetap terkirim. Verifikasi, deposit, dan refund tetap dikerjakan di billing; finance hanya membaca.

**Tidak termasuk:** web finance, perubahan di gudang/teknisi, pencocokan mutasi, perpindahan antar kas (mis. Cash Finance
ke Brankas atau setor ke bank), endpoint tagihan, dan pembatalan jenis transaksi lain (pekerjaan terpisah, §9).

**Gagal bila:** ada uang terhitung dua kali, uang hilang tanpa tanda, atau endpoint dan aplikasi lama berubah perilaku.

## 2. Pendekatan

| Pilihan | Kelebihan | Kekurangan |
|---|---|---|
| **A. Baca langsung dari tabel asli (dipilih)** | Tidak ada salinan yang bisa berbeda | Kueri menggabungkan beberapa tabel |
| B. Tabel buku kas terpisah | Kueri sederhana | Salinan bisa meleset; semua alur uang harus ikut menulis |
| C. Tambah filter di endpoint lama | Perubahan kecil | Data tetap tumpang tindih |

## 3. Keputusan owner

1. Tunai masuk: kas penerima wajib di form web, bawaan Cash Finance, bisa Kas Brankas. Aplikasi/API lama memakai Cash Finance.
2. Uang keluar: rekening atau kas sumber wajib di form web. Rekening penerima opsional.
3. Foto bukti: wajib untuk transfer keluar di form web; opsional untuk transfer masuk yang dicatat admin.
4. Uang di tangan kolektor menjadi uang masuk setelah disahkan. Sebelumnya hanya total di `ringkasan`.
5. Duitku dicatat kotor, biaya admin terpisah, mutasi dicocokkan dengan nilai bersih. Biaya yang belum diketahui `null`.
6. Revenue share "dijadikan saldo" otomatis membuat saldo nontunai.
7. Pembatalan jenis transaksi lain dikerjakan terpisah, sebelum web finance dipakai.

## 4. Endpoint

Awalan `/api/v1/finance`, hanya `GET`, API key `X-API-Key` dari menu Klien API.

| Endpoint | Isi |
|---|---|
| `/uang-masuk`, `/uang-masuk/{id}` | Uang masuk; detail menambah `url_bukti` (berlaku 10 menit) |
| `/uang-keluar`, `/uang-keluar/{id}` | Uang keluar; detail menambah `url_bukti` |
| `/rekening` | Rekening bank dan kas tunai perusahaan |
| `/ringkasan?dari=&sampai=` | Total per metode dan rekening/kas, Duitku kotor/biaya/bersih, uang masih di kolektor |

- Parameter: `dari`, `sampai` (tanggal bayar), `diubah_sejak`, `per_halaman` (1–500, bawaan 100), `kursor`.
- Respons: `{"data": [...], "kursor_berikut": "..."}`. Urutan: `diubah_at`, sumber, id.
- Uang rupiah bulat (integer); waktu ISO-8601 Asia/Jakarta, seperti teknisi dan gudang.
- Izin baru **`finance.read`**. Sengaja tidak berakhiran `.view`, karena izin `.view` otomatis diberikan ke klien API baru
  dan key lama. Superadmin mencentangnya sendiri untuk Web Finance.
- Batas 120 permintaan per menit per klien. HTTPS wajib di production, bisa dimatikan lewat config
  karena aplikasi belum mengenali HTTPS di belakang proxy/CDN.

### Id
Teks, tidak pernah berubah: `bayar-12`, `deposit-5`, `duitku-9` (masuk); `refund-3`, `refund-layanan-4`, `revenue-share-7`
(keluar). Finance menyimpan berdasarkan `billing` + id dan menimpa bila datang lagi.

### Isi baris uang masuk
`id`, `jenis` (`pembayaran`/`deposit`/`duitku`), `status` (`dikonfirmasi`/`dibatalkan`), `metode`, `jumlah`,
`tanggal_bayar`, `waktu_transfer` (null: billing hanya menyimpan tanggal), `tanggal_transfer`, `tagihan` `{id, nomor}`,
`pelanggan` `{jenis, id, nama}`, `rekening_tujuan`, `pengirim`, `nomor_referensi`, `kelompok`, `catatan`,
`dicatat` `{oleh_id, oleh, pada}`, `diverifikasi`, `dibatalkan` `{oleh_id, oleh, pada, alasan}`, `ada_bukti`,
`perlu_dicek` (daftar alasan, kosong bila wajar), `diubah_at`.

Khusus Duitku: `jumlah` = kotor, `biaya_admin`, `jumlah_bersih`, `penanggung_biaya`, `tanggal_settlement`, `kanal`, dan
`rincian` (tagihan dan saldo yang terisi).

### Isi baris uang keluar
`id`, `jenis` (`refund_deposit`/`refund_layanan`/`revenue_share`), `status`, `metode`, `jumlah`, `tanggal_bayar`, `penerima`
`{id, nama, bank, rekening, atas_nama}`, `rekening_sumber`, `nomor_referensi`, `catatan`, `dicatat`, `ada_bukti`,
`perlu_dicek`, `diubah_at`.

## 5. Aturan "tepat satu kali"

| Data di billing | Dikirim sebagai |
|---|---|
| `payments` biasa | `bayar-{id}` |
| `payments` metode `deposit` yang punya alokasi atau berasal dari penyesuaian saldo | Tidak dikirim (bukan uang baru) |
| `payments` metode `duitku` yang terhubung ke transaksi online | Tidak dikirim sendiri; masuk `rincian` `duitku-{id}` |
| `payments` metode `deposit`/`duitku` **tanpa** hubungan itu | Dikirim dengan `perlu_dicek`, supaya uang tidak hilang diam-diam |
| `payment_cancellations` disetujui | `bayar-{payment_id}` status `dibatalkan`, isi dari salinan, `diubah_at` = waktu diputuskan |
| `customer_deposits` `is_cash = true`, bukan dari Duitku | `deposit-{id}` (termasuk kelebihan bayar dan titipan kasir) |
| `customer_deposits` `is_cash = false` | Tidak dikirim |
| `online_payments` `paid` | `duitku-{id}`; bila belum tercatat ke tagihan/saldo tetap dikirim dengan `perlu_dicek` |
| `online_payments` sandbox | Tidak dikirim di production; di luar production diberi `uji_coba: true` |
| `service_refunds` `paid` | `refund-layanan-{id}` |
| `deposit_refunds` dari refund layanan | Tidak dikirim (sudah termasuk baris di atas) |
| `deposit_refunds` lainnya | `refund-{id}`, termasuk refund dari saldo awal karena uangnya benar-benar keluar |
| `revenue_shares` `paid`, metode bukan `deposit` | `revenue-share-{id}` |
| Setoran kolektor / konfirmasi mitra yang belum disahkan | Tidak dikirim; setelah disahkan menjadi `bayar-{id}` |

**Kelompok.** Baris dari satu penerimaan uang berbagi kode `kelompok`: kelebihan bayar (kode baru saat dicatat), kwitansi
kasir, atau kunjungan kolektor. Transfer lama yang terpecah bernilai `null`; tidak ditebak.

**Telat dicatat.** `tanggal_bayar` bisa jauh sebelum `dicatat.pada`. Finance harus menarik dengan `diubah_sejak`, bukan hanya
`dari`/`sampai`.

**Zona waktu.** Di clone, `APP_TIMEZONE` bernilai UTC. Tanggal otomatis (kasir, Duitku) antara 00.00 dan 07.00 WIB karena itu
tercatat sebagai hari sebelumnya. API menghitung tanggal Duitku dari `paid_at` dalam WIB, jadi bisa berbeda satu hari dari
laporan lama untuk transaksi dini hari. Setelan production dilihat di halaman Kesehatan Server. Jangan langsung diganti: jam
yang sudah tersimpan akan bergeser 7 jam. Bila production juga UTC, perbaikannya diputuskan terpisah. `finance:cek`
melaporkan setelan ini dan jumlah transaksi yang tanggalnya bergeser.

## 6. Perubahan database

Migration baru, hanya menambah. Kolom baru boleh kosong; data lama tidak ditebak.

- Tabel `cash_accounts` (nama, aktif, bawaan, urutan); isi awal Cash Finance (bawaan) dan Kas Brankas. Terpisah dari
  `company_bank_accounts` supaya pilihan rekening dan API lama tidak berubah.
- `payments`: `cash_account_id`, `proof_path`, `receipt_group`, `online_payment_id`.
- `customer_deposits`: `cash_account_id`, `proof_path`, `receipt_group`.
- `deposit_refunds`, `service_refunds`, `revenue_shares`: rekening sumber, kas sumber, bank/nomor/nama penerima, `proof_path`;
  `deposit_refunds` juga `service_refund_id`.
- `online_payments`: `is_sandbox`.
- Indeks pada waktu perubahan setiap tabel sumber.
- Pengisian kolom penghubung data lama hanya dari hubungan pasti: `online_payment_id` dari `payment_id` atau referensi yang
  cocok tepat satu; `service_refund_id` dari `details.paid_from`; `is_sandbox` dari catatan sandbox. `updated_at` tidak diubah.

## 7. Perubahan di aplikasi

- **Form pembayaran, ubah info, dan deposit:** pilihan kas untuk tunai; bukti opsional.
- **Pengesahan setoran kolektor:** pilihan kas untuk setoran tunai. Bukti dari petugas/mitra dipakai langsung, tidak disalin.
- **Kasir loket dan APK:** tidak berubah; otomatis Cash Finance.
- **Refund deposit, refund layanan, cairkan revenue share:** sumber wajib, bukti wajib untuk transfer, penerima opsional.
- **Revenue share "dijadikan saldo":** membuat deposit sumber baru `revenue_share`, `is_cash=false`, satu kali per revenue
  share, dalam transaksi yang sama. Tidak masuk uang masuk maupun keluar.
- **API lama:** field baru opsional, respons lama tetap. Tunai tanpa kas memakai Cash Finance. Uang keluar tanpa sumber tetap
  diterima dan diberi `perlu_dicek`.
- Rekening yang dipakai sebagai sumber ikut dikunci seperti rekening tujuan.
- Bukti: JPG/PNG/WEBP/PDF maks. 5 MB di penyimpanan privat, dibuka lewat tautan bertanda tangan 10 menit.
- **Perintah `finance:cek` (hanya baca):** membandingkan total API dengan laporan pembayaran, dan melaporkan baris Duitku tanpa
  penghubung, nominal berpecahan, revenue share lama yang dijadikan saldo, serta pembayaran yang mirip ganda. Dijalankan di
  production sebelum finance memakai data.

## 8. Pengujian

Test ditulis sebelum kodenya, dengan database test di memori:

1. Pembatalan: id sama, berubah menjadi `dibatalkan`, muncul lewat `diubah_sejak`, tidak muncul dua kali.
2. Deposit: uang masuk sekali; pemakaian saldo, penyesuaian, dan saldo awal tidak terkirim.
3. Kelebihan bayar: jumlah semua baris sama dengan uang yang diterima dan kelompoknya sama.
4. Duitku: satu baris walau melunasi beberapa tagihan dan saldo; biaya terisi belakangan; belum tercatat; sandbox.
5. Refund: refund layanan dari beberapa deposit tetap satu baris.
6. Revenue share: transfer/tunai terkirim; dijadikan saldo tidak terkirim dan saldonya hanya dibuat sekali.
7. Kolektor: menunggu tidak terkirim, disahkan terkirim sekali. Kasir: kembalian tidak dihitung.
8. Kursor dengan waktu yang sama, filter, izin, IP, tautan bukti, dan total `ringkasan` sama dengan jumlah baris.
9. Endpoint lama: respons dan permintaan lama tetap diterima. Seluruh test yang ada tetap lulus.

Lalu migration dijalankan di `by_claude_billing` dan halaman yang berubah dibuka di browser.

## 9. Setelah ini

- Pembatalan untuk kasir loket, setoran kolektor, konfirmasi mitra, deposit, serta refund dan revenue share yang sudah
  dibayar. Wajib sebelum web finance dipakai. Bentuk API sudah menyiapkan status `dibatalkan` untuk semuanya.
- Pemeriksaan tagihan mitra ganda di data production. Di DB clone tidak ditemukan nominal yang sama.

## 10. Pilihan teknis saya (bisa dikoreksi)

- `cash_accounts` belum punya menu pengaturan; dua kas sudah terisi.
- QRIS dan "Lainnya": rekening tujuan opsional di form web; bila kosong, `rekening_tujuan` bernilai `null`.
- Sisa tagihan tidak dikirim di baris pembayaran karena nilainya terus berubah.
- Tidak ada log per tarikan; waktu dan IP pemakaian terakhir sudah tersimpan di Klien API.
- Dokumen: `docs/API-FINANCE-V1.md` baru, ditautkan dari `docs/API.md`. Versi rilis naik MINOR bila owner meminta commit.
