# Panduan Superadmin

Superadmin memegang kunci: **siapa boleh melakukan apa**, pengaturan aplikasi, dan jejak semua aktivitas. Gunakan wewenang ini dengan hati-hati.

## 1. Memberi akses ke rekan kerja

User baru muncul di Billing setelah **login pertama kali** dengan akun Gudangnya. Lalu:

1. Buka **Hak Akses & Audit → Akses User**. Akun dengan role Gudang *mitra* berlabel **Mitra** dan **tidak** diberi role Billing (admin, operator, dsb.); daftarkan lewat tombol **Daftarkan sebagai Mitra** (lihat panduan Admin bagian 6c). Filter *Akun mitra* menampilkan semuanya.
2. Pilih user, lalu centang **peran (role)** yang sesuai.

| Role bawaan | Untuk siapa |
|---|---|
| **admin** | Admin kantor: semua operasional dan keuangan, kecuali mengatur akses |
| **operator** | Kasir / CS: pelanggan, layanan, terima pembayaran, sahkan setoran |
| **kolektif** | Petugas lapangan: hanya tugas penagihannya sendiri |

Butuh peran lain, misalnya **Finance** atau **Teknisi**? Buat di **Role & Permission → Tambah Role**, lalu pilih **paket** yang tersedia: *Petugas Kolektif, Admin Penagihan, Kasir, Finance (Verifikasi & Rekonsiliasi), Pengesah Setoran Kolektif*. Untuk teknisi, centang grup **Jaringan**.

**Owner yang ikut menyetujui take down invoice mitra:** buat / ubah role owner dan centang **Setujui / tolak take down invoice mitra** (grup Mitra Reseller, `mitras.invoices.takedown`). Hak ini tidak diberikan ke admin; superadmin selalu punya.

Form role membantu Anda dengan dua cara:

- Mencentang satu hak otomatis mencentang hak lain yang dibutuhkannya.
- Kombinasi yang dilarang ditandai merah. Contohnya, **petugas lapangan tidak boleh sekaligus berhak mengesahkan pembayaran**.

## 2. Konfigurasi

Di **Sistem → Konfigurasi** Anda mengatur:

- tanggal tagih, mode jatuh tempo, prefix invoice;
- **prorata** (tagihan per hari saat aktif, suspend, atau putus di tengah bulan);
- batas hari sebelum pelanggan masuk Review Suspend;
- generate otomatis;
- target penagihan;
- identitas perusahaan (tampil di invoice dan kwitansi);
- notifikasi WhatsApp dan Telegram beserta template pesannya;
- **format kode pelanggan** (bagian *Kode Pelanggan*): prefix, pola, jumlah digit, nomor awal, dan apakah nomor diulang tiap tahun/bulan. Contoh prefix `SKY`, pola `{PREFIX}-{TH}{BULAN}-{NOMOR}`, 4 digit, mulai 1001 → `SKY-2612-1001`. Pratinjau kode berikutnya langsung berubah saat Anda mengetik. Hanya berlaku untuk pelanggan **baru**; kode lama tetap.

> Mengubah aturan tagihan (prorata, tanggal tagih) memengaruhi **tagihan berikutnya**, bukan tagihan yang sudah terbit. Ubah di awal periode dan beri tahu tim.

## 3. Riwayat aktivitas & login

**Hak Akses & Audit → Riwayat Aktivitas** mencatat siapa mengubah apa dan kapan, lengkap dengan nilai sebelum dan sesudahnya. Catatan ini **tidak bisa diubah atau dihapus** oleh siapa pun lewat aplikasi.

**Riwayat Login** mencatat percobaan masuk, termasuk yang gagal.

Gunakan riwayat ini untuk menelusuri kesalahan bersama tim. Tujuannya memperbaiki proses, bukan mencari kambing hitam.

## 4. Migrasi saldo awal (sekali saat mulai memakai Billing)

Saat memindahkan pelanggan dari pembukuan lama, tunggakan lama dimasukkan lewat **Penagihan → Saldo Awal (Migrasi)**:

1. Unduh template Excel. Isi **satu baris per bulan tunggakan** tiap pelanggan. Bayar sebagian: isi nominal asli dan yang sudah dibayar. Bayar di muka: isi jenis *saldo*.
2. Isi **tanggal cut-over** dan **total kontrol** dari rekap pembukuan lama.
3. Unggah dan periksa **pratinjau** sampai tidak ada error dan totalnya cocok.
4. Klik **Posting**. Tidak ada WhatsApp yang terkirim.
5. Bila ada yang salah sebelum ada transaksi, batch bisa **dibatalkan** dan diimpor ulang.

Tagihan hasil migrasi bernomor `MIG…` dan nominalnya tidak pernah diubah oleh sistem.

## 5. Kesehatan server

Menu **Sistem → Kesehatan Server** (hanya superadmin) memeriksa server tempat web ini berjalan dan menunjukkan apa yang kurang supaya semua fitur bisa dipakai maksimal:

- **Ekstensi PHP** yang wajib (database, enkripsi, unggahan) dan yang dibutuhkan fitur tertentu (Excel, WhatsApp/Duitku, gambar), lengkap dengan perintah pasangnya untuk Debian dan XAMPP.
- **php.ini**: batas memori, ukuran unggahan, waktu eksekusi, dan zona waktu.
- **Laravel**: APP_KEY, mode production & debug, izin folder, link storage, cache.
- **Tugas otomatis**: apakah scheduler (`schedule:run` tiap menit) benar-benar berjalan, job antrian yang menumpuk atau gagal.
- **Integrasi**: WhatsApp, Telegram, Duitku sudah aktif atau masih mode uji. Token tidak pernah ditampilkan.

Merah = fungsi utama tidak jalan, kuning = fitur tertentu tidak jalan atau kurang optimal. Setelah memasang paket atau mengubah php.ini, restart Apache/php-fpm lalu klik **Periksa ulang**.

## 6. Kebiasaan aman

- Jangan bagikan akun. Setiap orang memakai akunnya sendiri, supaya riwayat aktivitas bermakna.
- Cabut role user yang sudah keluar dari perusahaan (dan nonaktifkan akunnya di Gudang).
- Berikan hak seperlunya saja. Lebih baik menambah hak nanti daripada memberi terlalu banyak sekarang.
