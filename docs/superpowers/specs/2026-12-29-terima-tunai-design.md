# Rancangan: centang terima tunai

Status: disetujui owner dan dikerjakan 2026-12-29.

## 1. Masalah

Operator bisa memilih kas tujuan saat mencatat tunai (Cash Finance atau Kas Brankas), dan tidak ada tanda apakah uangnya sudah
diserahkan ke finance.

## 2. Keputusan owner (29 Des 2026)

1. Semua tunai masuk ke satu kas finance. Pemindahan ke brankas owner dicatat di web finance.
2. Tunai diterima per hari untuk semua orang, atau beberapa hari sekaligus bila admin libur. Nama pencatat hanya informasi, karena
   uang bisa berpindah dulu (mis. kasir atau owner menyerahkan ke operator).
3. Admin menandai uang yang sudah diserahkan dengan sekali centang. Hanya admin, termasuk untuk tunai yang diterima owner.
4. **Uang tertahan di billing sampai dicentang**, baru masuk web finance, tetap satu baris per pembayaran pelanggan. Selisih
   menjadi tanggung jawab pribadi orangnya dan diselesaikan saat itu juga.
5. Sistemnya harus mudah dijalankan.

## 3. Alur

1. Operator, kasir, atau owner mencatat tunai. Tidak ada pilihan kas; otomatis Cash Finance.
2. Admin membuka **Penagihan → Terima Tunai**: satu kotak per hari pencatatan (WIB) untuk semua orang, dengan jumlah per pencatat.
3. Admin menghitung uangnya, lalu menekan **Terima**. Bila lebih dari satu hari menunggu, ada juga **Terima semua**.

```
Total belum diterima: Rp 1.850.000        [Terima semua (2 hari)]
Senin, 28 Desember 2026     Rp 1.250.000  [Terima]
  Budi Rp 700.000 (5) · Sari Rp 400.000 (3) · Owner Rp 150.000 (1)
Selasa, 29 Desember 2026    Rp 600.000    [Terima]
```

## 4. Aturan

- Tunai yang dicatat admin tidak perlu dicentang.
- Setoran kolektor yang disahkan operator tercatat atas nama operator itu. Titipan dan kelebihan bayar tunai ikut dihitung.
- Transaksi yang masuk setelah admin membuka halaman tidak ikut tercentang; ia muncul sebagai baris baru.
- Tidak ada isian selisih, terima sebagian, atau alasan. Kalau uangnya kurang, diselesaikan langsung dengan orangnya. Serah terima antar
  orang tidak dicatat.
- Salah centang bisa dibuka lagi dengan alasan, sama seperti verifikasi pembayaran sekarang.
- Operator dan kasir melihat tunai yang mereka catat dan belum diterima.
- Baris yang lewat satu hari diberi tanda "sudah N hari". Tidak ada pemblokiran.
- Setiap centang tercatat di audit: siapa, kapan, berapa.
- Data sebelum fitur ini dipasang tidak muncul di daftar.

## 5. Web finance dan laporan

- Sebelum dicentang: `belum_diterima`, tidak dihitung. Setelah dicentang: id yang sama, `dikonfirmasi`, Cash Finance, dengan
  tanggal dicentang (WIB), sehingga saldo kas cocok dengan uang fisik.
- Laporan billing dan status lunas pelanggan tetap memakai tanggal pelanggan membayar.
- Kode web finance tidak perlu diubah: status yang belum sah diabaikan. Centang yang dibatalkan setelah dibukukan masuk daftar
  "perlu diperiksa" di sana.
- Tunai yang belum diterima admin jangan ikut dihitung di saldo awal web finance.

## 6. Cara membuatnya

Memakai verifikasi pembayaran yang sudah ada (`payments.verified_at`), jadi satu centang punya satu arti.

- Migration baru, hanya menambah: `cash_holder_id` dan `cash_received_date` di `payments` dan `customer_deposits`; `verified_at`, `verified_by`,
  `verification_note` di `customer_deposits`. Belum diterima = `cash_holder_id` (pencatatnya) terisi dan `verified_at` kosong.
- `Kas Brankas` dinonaktifkan, tidak dihapus. Pilihan kas penerima dihapus dari form pembayaran, deposit, ubah pembayaran, dan
  pengesahan setoran. `cash_account_id` di API lama tetap diterima tetapi diabaikan, jadi selalu Cash Finance.
- Memakai izin `payments.verify` yang sudah dimiliki admin, tanpa izin baru. Superadmin selalu lolos pemeriksaan izin, jadi untuk
  tunai diperiksa khusus: akun yang hanya superadmin tidak bisa mencentang. Berlaku juga di tombol verifikasi satuan, massal, dan API.
- Tombol Terima mengirim daftar transaksi yang dilihat admin, dan hanya itu yang dicentang.

## 7. Test

- Tunai operator, kasir, owner, dan setoran kolektor yang disahkan operator muncul di daftar; tunai admin tidak.
- Operator, kasir, superadmin murni, dan klien API tidak bisa mencentang lewat jalan mana pun.
- Transaksi yang baru masuk tidak ikut tercentang; dua admin menekan bersamaan tetap tercatat sekali.
- Pembayaran yang dibatalkan atau diubah ke transfer hilang dari daftar.
- API finance: tepat satu baris per pembayaran, belum dihitung sebelum dicentang, tanggal WIB setelahnya, ringkasan cocok.
- Data lama tidak berubah. Seluruh test lama tetap lulus.

## 8. Di luar rancangan ini

Tunai yang dicatat sebagai transfer tidak terlihat di daftar ini. Finance tetap mencocokkan transfer dengan mutasi bank.
