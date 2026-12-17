# Panduan Koordinator Penagihan Kolektif

Anda mengatur **siapa menagih siapa**, memastikan uang dari lapangan sampai ke kantor dengan aman, dan memantau pencapaian tim.

## 1. Menunjuk petugas

Buka **Penagihan Kolektif → Petugas & Tim**. Di kotak **Tunjuk petugas kolektif**, pilih user Gudang (dan timnya bila ada), lalu klik **Tunjuk**.

Beberapa user **tidak bisa** dijadikan petugas: admin, operator, atau siapa pun yang berhak mencatat atau mengesahkan pembayaran. Ini disengaja, supaya **orang yang menerima uang di lapangan bukan orang yang mengesahkannya sendiri**.

Petugas bisa dikelompokkan ke dalam **tim** (tombol **Tambah Tim**), dan masing-masing bisa diberi target khusus.

## 2. PIC desa: tanggung jawab tetap

Buka **Penagihan Kolektif → PIC Desa**. Pilih desa, lalu pilih petugas sebagai **PIC**. Mulai saat itu, **semua pelanggan di desa tersebut** menjadi tanggung jawab penagihan petugas itu, setiap bulan, otomatis.

Mengganti PIC? Pilih petugas lain untuk desa yang sama. Penugasan bulan berjalan ikut pindah.

## 3. Penugasan darurat (hanya bulan ini)

PIC sakit atau berhalangan? Di **Penagihan Kolektif → Penugasan**:

1. Pilih periode, lalu pilih pelanggan (bisa banyak sekaligus).
2. Pilih petugas pengganti, lalu klik **Tugaskan**.

Penugasan ini **hanya berlaku bulan itu**. Bulan depan, pelanggan otomatis kembali ke PIC desanya.

## 4. Mengesahkan setoran (paling penting)

Buka **Penagihan Kolektif → Pengesahan Setoran**. Halaman ini **live**: setoran baru dari lapangan muncul sendiri, dan angka merah di menu ikut bertambah.

Untuk setiap setoran:

1. Cocokkan **uang yang diserahkan petugas** dengan nominal di layar. Untuk transfer, cocokkan juga dengan mutasi bank.
2. Lihat foto bukti bila ada.
3. Bila cocok, klik **Sahkan**. Tagihan pelanggan langsung lunas (atau berkurang), dan pelanggan menerima bukti bayar.
4. Bila tidak cocok, klik **Tolak** dan **tulis alasannya** dengan jelas. Petugas akan melihat alasan itu.

> Setoran yang **belum disahkan tidak mengurangi tagihan**. Usahakan setoran disahkan di hari yang sama, supaya pelanggan tidak ditagih dua kali dan tidak masuk daftar suspend.

## 5. Sinkronisasi app offline

Di **Penagihan Kolektif → Sinkronisasi Offline** (live) Anda bisa melihat:

- **Status petugas**: kapan terakhir HP petugas tersambung, dan berapa catatan yang belum terkirim. Petugas yang lama tidak tersambung perlu diingatkan.
- **Perlu diperiksa**: catatan offline yang tidak bisa diproses otomatis, misalnya pelanggan sudah membayar lewat jalur lain, atau tugasnya sudah dipindah.

Petugas yang aplikasinya ditolak karena versinya terlalu lama perlu memperbarui aplikasi. Bagikan link unduhan dari **Sistem → Aplikasi Kolektif (APK)** (lihat panduan [Superadmin](09-superadmin.md#2b-aplikasi-kolektif-apk)) atau minta admin mengirimkannya.

Untuk setiap konflik, cari tahu faktanya dengan menghubungi petugas, lalu pilih **Sudah ditangani** atau **Diabaikan / tidak perlu tindakan** dan tulis catatannya. Menandai konflik **tidak** membuat pembayaran. Kalau uang memang diterima, catat lewat jalur yang benar.

## 6. Laporan & target

**Laporan → Rekap Bayar Tahunan** menampilkan semua pelanggan per desa × bulan (kotak kosong = belum lunas). Cetak per desa untuk dibagikan ke petugas. Petugas sendiri hanya melihat pelanggan yang ditugaskan kepadanya.

**Penagihan Kolektif → Laporan & Target** menampilkan pencapaian tiap petugas dan tim per periode. Hanya **setoran yang sudah disahkan** yang dihitung sebagai hasil petugas. Pembayaran pelanggan yang langsung ke kantor tidak dihitung sebagai hasil petugas.
