# Rancangan Pembatalan Transaksi Berpersetujuan

Status: disetujui owner 2026-12-24 ("Setuju semua").

## 1. Tujuan

Transaksi yang salah catat di kasir loket, setoran kolektor yang sudah disahkan, konfirmasi transfer mitra, deposit, refund
deposit, refund layanan, dan revenue share yang sudah dibayar bisa dibatalkan dengan persetujuan. Harus selesai sebelum web
finance menarik data, karena finance menyimpan berdasarkan id dan perlu tahu transaksi yang batal.

**Bukan tujuan:** mengembalikan uang yang benar-benar diterima (itu refund), membatalkan Duitku, endpoint API untuk mengajukan
pembatalan, dan melengkapi data lama.

**Gagal bila:** saldo atau status tagihan salah setelah batal, atau baris API finance hilang / terkirim dobel.

## 2. Pendekatan

| Pilihan | Kelebihan | Kekurangan |
|---|---|---|
| **A. Pindahkan baris ke arsip; dokumen berstatus cukup ganti status (dipilih)** | Semua laporan dan saldo lama otomatis benar | Perlu tabel arsip |
| B. Tandai "batal" di semua tabel | Baris tetap di tempatnya | Setiap laporan harus menyaring; satu yang lupa akan salah hitung |
| C. Catat baris pembalik (minus) | Jejak akuntansi klasik | API finance butuh id yang sama berstatus batal, bukan baris baru |

## 3. Keputusan owner

1. Hanya untuk salah catat. Admin (`payments.manage`) mengajukan dengan alasan, superadmin/owner (`payments.cancel-approve`)
   menyetujui. Penyetuju yang mengajukan sendiri langsung dijalankan.
2. Deposit yang saldonya sudah terpakai: pemakaiannya ikut dibatalkan dan tagihannya kembali belum lunas. Bila sebagian sudah
   di-refund, refund itu harus dibatalkan dulu.
3. Satu penerimaan uang dibatalkan utuh: tagihan utama, tagihan lain dari kelebihan bayar, dan saldonya. Kwitansi kasir juga utuh.
4. Tagihan yang revenue share-nya sudah dicairkan: ditolak sampai pencairannya dibatalkan.
5. Refund layanan dan revenue share yang batal tetap "Dibatalkan"; dibuat antrean bayar baru dengan nomor baru.
6. Setoran kolektor dan konfirmasi mitra berstatus dibatalkan (tidak kembali ke antrean); petugas/mitra mengirim ulang.

## 4. Bentuk teknis

- `payment_cancellations` dipakai untuk semua jenis: tambah `kind` dan `subject_id`.
- Tabel `cancelled_transactions`: satu baris arsip per baris yang dihapus (`source`, `original_id`, tanggal transaksi, nominal,
  salinan isi, `cancelled_at`), unik per sumber + id. Dibaca API finance.
- `CancellationPlan` menyusun isi, dampak, dan alasan penolakan. Dipakai form, daftar persetujuan, dan eksekusi, jadi yang
  dilihat penyetuju sama dengan yang dijalankan. Saat disetujui dihitung ulang setelah baris dikunci.
- `cashier_receipts` dan `revenue_shares`: `cancelled_at`, `cancelled_by`, `cancel_reason`. `revenue_shares.billing_id` tidak lagi
  unik, karena satu tagihan bisa punya pencairan batal dan penggantinya.
- Kode baru hanya berlaku untuk kelebihan bayar yang punya `receipt_group`; kelebihan bayar lama tetap ditolak.

## 5. Pilihan teknis saya (bisa dikoreksi)

- Ditolak bila hasilnya membuat tagihan bernilai minus: sebagian uangnya sudah dipindah ke saldo karena penyesuaian tagihan.
- Ditolak bila nominal berubah sejak diajukan; ajukan ulang.
- Saldo awal, penyesuaian, dan saldo Duitku tidak bisa dibatalkan di sini.
- Nominal revenue share pengganti sama dengan yang dibatalkan (termasuk bila sudah diubah admin).
