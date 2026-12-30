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

**Owner yang ikut menyetujui take down invoice mitra:** buat / ubah role owner dan centang **Setujui / tolak take down invoice mitra** (grup Mitra Reseller, `mitras.invoices.takedown`). Hak ini tidak diberikan ke admin; superadmin selalu punya. Pemegang hak ini menerima permintaan take down sebagai **approval di lonceng / Pusat Notifikasi** (lihat panduan [Notifikasi](12-notifikasi.md#lonceng)).

**Owner yang ikut menyetujui pembatalan transaksi mitra:** centang **Setujui / tolak pembatalan transaksi mitra yang salah catat, termasuk revenue share** (grup Pembayaran & Pengesahan, `payments.cancel-approve`) di role owner. Hak ini juga tidak diberikan ke admin. Pembatalan untuk pelanggan biasa langsung dijalankan admin tanpa persetujuan. Permintaan masuk sebagai approval di lonceng dan di menu **Penagihan → Pembatalan Transaksi**. Lihat [panduan admin](03-admin.md#2b-membatalkan-pembayaran-yang-salah-input).

**Menu kiri mengikuti role.** Setelah role diberikan, menu user langsung menyesuaikan:

- **kasir** dan **kolektif** melihat *Menu Kerja* di paling atas (lihat panduan [Mulai di sini](01-mulai.md#menu-kiri-disusun-per-tugas));
- admin, operator, dan superadmin melihat grup biasa di bawah judul *Pelanggan & Penagihan*, *Jaringan & Laporan*, dan *Pengaturan*.

Form role membantu Anda dengan dua cara:

- Mencentang satu hak otomatis mencentang hak lain yang dibutuhkannya.
- Kombinasi yang dilarang ditandai merah. Contohnya, **petugas lapangan tidak boleh sekaligus berhak mengesahkan pembayaran**.

## 2. Konfigurasi

Di **Sistem → Konfigurasi** Anda mengatur:

- tanggal tagih, mode jatuh tempo, prefix invoice;
- **Jatuh tempo (hari setelah tanggal tagihan)** di bagian *Penagihan* (0–28, bawaan 0): tagihan tetap terbit di tanggal tagih, tetapi pelanggan baru dihitung telat setelah jatuh tempo. Contoh tanggal tagih 5 dan isian `10` → jatuh tempo tanggal 15, telat mulai tanggal 16. `0` = jatuh tempo sama dengan tanggal tagih. Saat angka ini diubah, jatuh tempo semua tagihan yang **belum lunas** ikut digeser; nominal tidak berubah. Batas hari suspend dihitung dari jatuh tempo, jadi sesuaikan juga bila tanggal suspend tidak boleh mundur (mis. dulu 15 → sekarang 5 agar tetap sekitar tanggal 20);
- **prorata** (tagihan per hari saat aktif, suspend, atau putus di tengah bulan);
- batas hari sebelum pelanggan masuk Review Suspend;
- generate otomatis;
- target penagihan;
- identitas perusahaan (tampil di invoice dan kwitansi);
- notifikasi WhatsApp dan Telegram beserta template pesannya;
- **format kode pelanggan** (bagian *Kode Pelanggan*): prefix, pola, jumlah digit, nomor awal, dan apakah nomor diulang tiap tahun/bulan. Contoh prefix `SKY`, pola `{PREFIX}-{TH}{BULAN}-{NOMOR}`, 4 digit, mulai 1001 → `SKY-2612-1001`. Pratinjau kode berikutnya langsung berubah saat Anda mengetik. Hanya berlaku untuk pelanggan **baru**; kode lama tetap.

> Mengubah aturan tagihan (prorata, tanggal tagih) memengaruhi **tagihan berikutnya**, bukan tagihan yang sudah terbit. Ubah di awal periode dan beri tahu tim. Pengecualian: angka *Jatuh tempo* langsung menggeser jatuh tempo tagihan yang belum lunas (tagihan akhir dan saldo awal tidak ikut). Pergeseran ini tercatat di Riwayat Aktivitas.

## 2a. Desain Struk 58mm

Menu **Sistem → Desain Struk 58mm** mengatur tampilan kwitansi thermal (kasir, admin, dan petugas kolektif). Ubah isian, lihat pratinjaunya, lalu simpan.

## 2b. Aplikasi Kolektif (APK)

Menu **Sistem → Aplikasi Kolektif (APK)** mengatur aplikasi Android petugas lapangan.

1. **APK terbaru**: pilih file APK **rilis**, isi **Versi APK** persis seperti di aplikasi (mis. `1.5.1`), dan bila perlu **Catatan pembaruan**. Klik **Simpan**.
2. **Versi minimum**: aplikasi di bawah versi ini **ditolak server** dan diminta memperbarui. Kosongkan bila semua versi boleh. Versi minimum tidak boleh lebih tinggi dari APK yang diunggah.
3. Kartu **Link unduhan untuk petugas** berisi alamat `/unduh/kolektif`. Klik **Salin**, lalu bagikan ke petugas. Link bisa dibuka tanpa login.

> Unggah APK baru **dulu**, baru naikkan versi minimum. Dengan begitu petugas yang tertolak bisa langsung mengunduh pembaruan. Versi 1.5.0 ke bawah selalu tertolak begitu versi minimum diisi.

Web, App Offline di browser, dan klien API lain tidak terpengaruh versi minimum.

## 2c. Kasir magang & Kantor Kasir

Beri anak magang role **kasir-magang**. Akun itu tidak bisa membuka web sama sekali, dan di aplikasi Android hanya bisa menyimpan pembayaran dari dalam radius kantor aktif (akurasi GPS maksimal ±100 m, tanpa lokasi palsu). Kasir dan staf lain tidak dibatasi.

Titik dan radius kantor diatur di **Sistem → Kantor Kasir** (10–5.000 m, saran 30–100 m). Tanpa kantor aktif, akun magang belum bisa melayani. Rincian ada di [Panduan Kasir Loket](11-loket-kasir.md#untuk-admin).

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

### Tagihan manual: membuka akses dan menyetujui

Untuk membetulkan tagihan bulan lama satu per satu, buka **Penagihan → Tagihan Manual (Migrasi)**. Awalnya tertutup.

1. Nyalakan **Buka tagihan manual**.
2. Isi **Pengajuan terakhir**: setelah tanggal itu admin tidak bisa mengajukan lagi. Pengajuan yang sudah masuk tetap bisa diputuskan.
3. Isi **Tagihan sampai bulan**: bulan sesudahnya tetap dihitung sistem dan tidak bisa diubah manual.
4. Pengajuan admin masuk ke lonceng dan daftar di halaman yang sama. Periksa nominal sebelum dan sesudahnya, lalu **Setujui** atau **Tolak** dengan alasan.

Pengajuan yang tagihannya berubah setelah diajukan (misalnya baru dibayar) tidak bisa disetujui; tolak dan minta diajukan ulang. Bila Anda sendiri yang mengisi, perubahannya langsung tersimpan tanpa persetujuan. Setelah migrasi selesai, matikan aksesnya. Cara mengisinya ada di [panduan admin](03-admin.md#tagihan-manual-selama-masa-migrasi).

## 5. Kesehatan server

Menu **Sistem → Kesehatan Server** (hanya superadmin) memeriksa server tempat web ini berjalan dan menunjukkan apa yang kurang supaya semua fitur bisa dipakai maksimal:

- **Ekstensi PHP** yang wajib (database, enkripsi, unggahan) dan yang dibutuhkan fitur tertentu (Excel, WhatsApp/Duitku, gambar), lengkap dengan perintah pasangnya untuk Debian dan XAMPP.
- **php.ini**: batas memori, ukuran unggahan, waktu eksekusi, dan zona waktu.
- **Laravel**: APP_KEY, mode production & debug, izin folder, link storage, cache.
- **Tugas otomatis**: apakah scheduler (`schedule:run` tiap menit) benar-benar berjalan, job antrian yang menumpuk atau gagal, apakah **pemantau jaringan** (`network:monitor`, koneksi API tetap ke router) masih hidup dalam 5 menit terakhir, dan router aktif mana yang sudah lebih dari 15 menit tidak dicek. Bila scheduler hijau tetapi pemantau jaringan merah, ikuti saran di barisnya (hentikan proses yang macet lalu `php artisan schedule:clear-cache`).
- **Integrasi**: WhatsApp, Telegram, Duitku sudah aktif atau masih mode uji. Token tidak pernah ditampilkan.

Merah = fungsi utama tidak jalan, kuning = fitur tertentu tidak jalan atau kurang optimal. Setelah memasang paket atau mengubah php.ini, restart Apache/php-fpm lalu klik **Periksa ulang**.

## 5a. Koneksi API (WhatsApp, Telegram, Duitku)

Menu **Sistem → Koneksi API** mengatur alamat, token/API key, batas waktu, dan status aktif koneksi Billing ke sistem lain
tanpa mengubah `.env` di server:

- Isi field lalu **Simpan**. Field yang dibiarkan kosong memakai nilai `.env` (ditulis di bawah tiap kolom: *Berlaku … · sumber web / .env*).
- **Token & API key** tidak pernah ditampilkan lagi setelah disimpan. Untuk mengganti, ketik yang baru; untuk kembali ke `.env`, centang *Hapus dari web*.
- **Tes koneksi** mencoba isian di form tanpa menyimpannya, dan menampilkan hasilnya (berhasil / alasan gagal).
- **Gudang** (login) tidak ada di menu ini: alamatnya diatur programmer di server (`.env`).
- **Kembalikan semua ke .env** menghapus semua nilai web koneksi itu.

Semua perubahan tercatat di Riwayat Aktivitas (modul *Koneksi API*), tanpa isi token.

## 5b. Klien API (web lain yang mengambil data Billing)

Menu **Sistem → Klien API**: setiap web/aplikasi yang membaca data Billing (web teknisi, web finance, …) diberi **API key sendiri**.

1. **Tambah project**: isi kode (mis. `web-teknisi`), nama, centang hak akses seperlunya (bawaan: hanya baca), opsional whitelist IP server project.
2. Setelah disimpan, **API key tampil sekali** — salin dan berikan ke pengelola web project itu. Billing tidak bisa menampilkannya lagi.
3. Kolom **Terakhir dipakai** menunjukkan project itu benar-benar memakai key-nya. Aksi yang dilakukan project tercatat di Riwayat Aktivitas atas nama project.
4. Key bocor atau project berhenti: **Ganti API key** (key lama langsung ditolak), **Nonaktifkan**, atau **Hapus**.

Key lama dari `.env` (`BILLING_API_KEY`) tetap berlaku sampai admin server mengosongkannya.

## 6. Kebiasaan aman

- Jangan bagikan akun. Setiap orang memakai akunnya sendiri, supaya riwayat aktivitas bermakna.
- Cabut role user yang sudah keluar dari perusahaan (dan nonaktifkan akunnya di Gudang).
- Berikan hak seperlunya saja. Lebih baik menambah hak nanti daripada memberi terlalu banyak sekarang.
