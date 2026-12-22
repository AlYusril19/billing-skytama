# Panduan Kasir Loket (pembayaran tunai)

Panduan ini untuk Anda yang bertugas di **loket kantor**, menerima pembayaran **tunai** dari pelanggan. Setiap pembayaran yang Anda simpan **langsung sah**. Tidak perlu menunggu pengesahan seperti setoran petugas kolektif, karena uangnya langsung masuk laci kantor.

Menu Anda sengaja dibuat sederhana. Semuanya ada **paling atas** di menu kiri, di bawah judul *Menu Kerja*:

- **Layani Pembayaran**: layar kasir.
- **Laporan Kas**: transaksi Anda hari ini.
- **Izin Cetak Ulang**: hanya tampil bila Anda berhak menyetujui cetak ulang.

Setelah masuk, Anda langsung dibawa ke layar kasir.

## Wajib di area kantor

Bila admin sudah mengatur **Kantor Kasir**, pembayaran hanya bisa disimpan saat Anda berada di dalam radius kantor.

- Saat layar kasir dibuka, browser atau aplikasi meminta izin **lokasi**. Pilih **Izinkan**.
- Kotak hijau *Di area kantor* berarti Anda boleh melayani. Kotak merah berarti Anda di luar area, GPS kurang akurat, atau izin lokasi ditolak. Tombol simpan terkunci; tekan **Cek ulang** setelah memperbaikinya.
- Di dalam ruangan GPS bisa meleset. Bila ditolak karena sinyal lemah, mendekatlah ke jendela atau pintu lalu **Cek ulang**.
- Aplikasi pengubah lokasi (*fake GPS*) terdeteksi dan ditolak.
- Lokasi Anda hanya dibaca saat membuka layar kasir dan saat menyimpan pembayaran, lalu dicatat bersama transaksinya di Riwayat Aktivitas.

## Melayani pelanggan

1. **Cari pelanggan.** Ketik minimal 2 huruf: nama, **nama alias** (nama yang biasa dipakai di lapangan), kode, No. HP, atau desa. Di daftar hasil terlihat jumlah tagihan yang belum lunas. Tekan **Enter** atau klik untuk memilih.
2. **Periksa tagihannya.** Semua tagihan yang belum lunas tampil, bulan terlama di atas, dan sudah tercentang semua. Hilangkan centang bulan yang belum ingin dibayar pelanggan.
3. **Isi uang yang diterima.** Ketik nominalnya, atau pakai tombol cepat (*Uang pas*, *50rb*, *100rb*, dan seterusnya). **Kembalian dihitung otomatis.**
   - Uang **kurang** dari total: tagihan terlama dilunasi dulu, dan tagihan terakhir dibayar sebagian. Akan muncul peringatan kuning.
   - Uang **lebih** dan pelanggan ingin **menitipkan sisanya**: centang *Sisa uang dititipkan sebagai deposit*. Pilihan ini hanya bisa dipakai kalau semua tagihan pelanggan ikut dilunasi.
4. Klik **Simpan & Cetak Kwitansi**. Kwitansi 58mm langsung tercetak. Serahkan kwitansi beserta kembaliannya.
5. Klik **Transaksi Baru** untuk melayani pelanggan berikutnya.

> Jendela cetak terbuka otomatis dan **hanya bisa dipakai sekali**. Kertas tidak keluar, atau PC/HP restart saat mencetak? Gunakan **Cetak ulang** (lihat di bawah).

## Cetak ulang kwitansi

Buka **Laporan Kas**, lalu klik tombol printer di baris transaksinya. Kwitansi cetak ulang diberi tanda *CETAK ULANG ke-N* dan tercatat di riwayat.

- Anda boleh mencetak ulang sendiri **maksimal 3 kali**, dan **hanya di hari transaksi** (WIB).
- Lebih dari itu, atau kwitansi dari hari sebelumnya, perlu **persetujuan admin**. Halaman kwitansi akan menampilkan formulir *Minta persetujuan admin*. Tulis alasannya (mis. "HP restart saat mencetak"), lalu kirim.
- Setelah admin menyetujui, buka lagi kwitansinya dan klik **Cetak ulang**. Satu persetujuan berlaku untuk **satu kali cetak**.
- Membuka kwitansi tanpa tombol Cetak ulang hanya **mode lihat**: kertasnya tidak ikut tercetak.

## Kwitansi

Isi kwitansi: nama perusahaan, nomor kwitansi (**KWK-tahunbulantanggal-urutan**, misalnya KWK-261130-0001), tanggal dan jam, nama pelanggan beserta alias, bulan yang dibayar, total, uang tunai, kembalian, status **LUNAS** atau **BAYAR SEBAGIAN**, serta nama Anda sebagai kasir.

Bila pelanggan masih punya tagihan lain, kwitansi juga memuat bagian **TAGIHAN BELUM DIBAYAR** (bulan, nomor invoice, jatuh tempo, sisa, dan totalnya) sesuai kondisi saat dicetak. Bila tidak ada, tertulis *Tidak ada tagihan lain yang belum dibayar*.

Satu kali transaksi menghasilkan **satu kwitansi**, walaupun yang dibayar beberapa bulan sekaligus.

## Laporan Kas (akhir hari)

**Kasir → Laporan Kas** menampilkan transaksi **Anda sendiri hari ini**:

- **Uang tunai masuk laci**: jumlah yang seharusnya ada di laci (dibayar ke tagihan + titipan deposit). Kembalian sudah tidak dihitung.
- **Riwayat transaksi**: jam, nomor kwitansi, pelanggan, rincian bulan, uang diterima, kembalian, dan tombol lihat atau cetak ulang kwitansi.

Sebelum pulang, **hitung uang di laci** dan cocokkan dengan angka *Uang tunai masuk laci*. Klik **Cetak** untuk mencetak laporan sebagai bukti serah terima ke admin.

> Salah input (salah pelanggan atau salah nominal)? **Jangan** membuat transaksi pembalik sendiri. Laporkan ke admin beserta nomor kwitansinya.

## Untuk admin

- **Kantor Kasir** (menu **Sistem → Kantor Kasir**): tambah kantor, tentukan titiknya (klik peta, geser penanda, atau *Pakai lokasi saya sekarang*) dan **radius** dalam meter (saran 30–100 m). Selama belum ada kantor aktif, kasir bebas lokasi. Begitu ada satu kantor aktif, kasir di APK maupun web wajib berada di radius salah satu kantor. **Superadmin** tidak dibatasi. Penolakan dan lokasi tiap transaksi tercatat di **Riwayat Aktivitas** (*Lokasi kasir saat transaksi* / *Pembayaran kasir ditolak*).
- Peran **kasir** hanya bisa membuka layar kasir dan laporan kasnya sendiri hari ini. Kasir tidak bisa melihat daftar pelanggan, tagihan, atau laporan lain.
- Admin (hak *Lihat laporan kas semua kasir*) bisa membuka **Laporan Kas** untuk **semua kasir dan tanggal mana pun**, lengkap dengan ringkasan per kasir.
- Pembayaran kasir tercatat sebagai pembayaran **Tunai** biasa di Laporan Pembayaran, dengan referensi nomor kwitansi KWK. Pembayaran ini **tidak** dihitung sebagai hasil petugas kolektif.
- Pembayaran yang dicatat lewat halaman tagihan juga bisa dicetak sebagai kwitansi 58mm. Gunakan tombol printer di daftar pembayaran (detail tagihan atau Laporan Pembayaran), tombol kwitansi hijau di **Daftar Billing** (tagihan yang sudah ada pembayarannya), tombol printer di **Pembayaran Online** (transaksi yang sudah dibayar), atau tombol **Cetak Kwitansi 58mm** yang muncul setelah menyimpan pembayaran.
- **Izin cetak ulang**: kasir, petugas kolektif, dan operator hanya bisa cetak ulang 3 kali di hari transaksi. Permintaan di luar itu masuk ke **Kasir → Izin Cetak Ulang** (ada angka di menu bila ada yang menunggu). Setujui atau tolak dengan alasan. Admin (hak *Cetak ulang kwitansi*) sendiri boleh cetak ulang kapan saja tanpa batas.

## Tips printer 58mm di PC kasir

- Atur ukuran kertas di driver printer menjadi **58mm** (roll). Di jendela cetak browser, pilih printer thermal tersebut dan **matikan Header & Footer**.
- Supaya tidak muncul jendela cetak setiap kali, Chrome di PC kasir bisa dijalankan dengan pilihan **cetak langsung** (`--kiosk-printing`). Minta bantuan admin untuk memasangnya.
