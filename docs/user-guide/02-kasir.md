# Panduan Kasir & Layanan Pelanggan

Panduan ini untuk Anda yang setiap hari **melayani pelanggan di kantor**: menerima pembayaran, mendaftarkan pelanggan baru, dan menjawab pertanyaan soal tagihan.

## Menerima pembayaran (pekerjaan paling sering)

> Pembayaran **tunai di loket** paling cepat lewat menu **Kasir → Layani Pembayaran** (lihat panduan *Kasir loket*). Langkah di bawah ini untuk pembayaran lewat halaman tagihan, misalnya transfer. Setelah disimpan, klik **Cetak Kwitansi 58mm** untuk mencetak bukti bayar.

1. Cari pelanggan lewat **kotak cari di atas** (kode, nama, atau no. HP). Bisa juga lewat menu **Penagihan → Daftar Billing** dengan filter *Belum lunas*.
2. Buka tagihan yang mau dibayar, lalu klik **Catat Pembayaran**.
3. Isi formulirnya:
   - **Nominal**: uang yang diterima. Memutar roda mouse di atas kolom ini tidak mengubah angkanya, hanya menggulir halaman.
   - **Tanggal bayar**: biasanya hari ini.
   - **Metode**: Tunai, Transfer Bank, QRIS, atau Lainnya.
   - Kalau **Transfer Bank**: pilih **rekening tujuan** (rekening perusahaan yang menerima uang, wajib bila admin sudah mendaftarkan rekening) dan **bank asal** pengirim (wajib). Nomor referensi boleh dikosongkan bila tidak ada.
4. Periksa ringkasannya, lalu klik **Ya, Simpan Pembayaran**.

Setelah tersimpan, status tagihan langsung berubah, dan pelanggan otomatis menerima **bukti bayar lewat WhatsApp** (bila notifikasi diaktifkan).

Bila tombol **Bayar** ditekan dari daftar (Daftar Billing, Piutang, Umur Piutang, atau tagihan per pelanggan), Anda kembali ke **halaman dan filter yang sama** setelah menyimpan atau membatalkan, jadi bisa langsung lanjut ke pelanggan berikutnya. Tombol **Cetak Kwitansi 58mm** muncul di atas daftar. Dari detail tagihan, pakai tombol **Kembali ke Daftar**.

### Pelanggan membayar lebih dari tagihannya

Tidak masalah. Saat nominal melebihi tagihan, sistem akan bertanya **"Bayarkan juga tagihan lain?"**. Urutan pemakaian uangnya:

1. Melunasi tagihan ini.
2. Melunasi tagihan lain yang belum dibayar, dimulai dari yang **paling lama**.
3. Kalau masih ada sisa, menjadi **saldo (deposit)** pelanggan. Saldo ini otomatis dipakai untuk tagihan bulan berikutnya.

Setiap tagihan mendapat bukti pembayaran sendiri.

### Melihat foto bukti

Klik **Lihat bukti** di riwayat pembayaran pada detail tagihan. Foto atau PDF tampil di **popup**, tanpa pindah halaman. Klik fotonya untuk memperbesar, atau **Unduh** untuk menyimpannya. Foto di chat dan foto profil rekan dibuka dengan cara yang sama.

### Pelanggan hanya bisa membayar sebagian

Isi nominal sesuai uang yang diterima. Tagihan tetap berstatus *belum lunas*, dan sisanya terlihat di kolom **Sisa**.

> **Penting:** nominal dan tanggal pembayaran yang sudah tersimpan **tidak bisa diubah** oleh kasir, demi keamanan keuangan. Kalau ada yang salah input, segera lapor ke admin. Jangan mencatat ulang untuk "menutupi" kesalahan.

## Menyerahkan uang tunai ke admin

Buka **Penagihan → Terima Tunai** untuk melihat tunai yang Anda catat dan belum diterima admin, per hari. Setelah uangnya sampai
dan admin menekan **Terima**, jumlahnya pindah ke tab **Sudah diterima**.

## Mengajukan take down tagihan yang salah

Untuk operator. Dipakai bila tagihan terbit salah karena salah input layanan dan **belum dibayar sama sekali**.

1. Buka detail tagihan, lalu klik **Ajukan Take Down**.
2. Pilih **Batalkan tagihan saja**, atau **Betulkan layanan & terbitkan ulang** lalu isi data yang benar.
3. Tulis alasannya, lalu klik **Ajukan ke Admin**.

Tagihan **belum berubah** sampai admin menyetujui. Pantau di **Penagihan → Pengajuan Take Down**; keputusannya juga masuk ke lonceng notifikasi.

## Mencetak invoice

1. Buka **Penagihan → Daftar Billing**, lalu klik ikon printer di baris tagihan. Atau buka detail tagihan dan klik **Cetak Invoice**.
2. Jendela cetak browser **langsung muncul**, tanpa membuka tab baru.
3. Pilih printer, atau pilih *Simpan sebagai PDF* untuk dikirim lewat WhatsApp.

> Ingin melihat invoice di layar dulu? Tahan **Ctrl** sambil klik (atau klik tengah mouse). Invoice terbuka di tab baru.

Isi invoice:

- kop perusahaan, nomor invoice, dan status (**Lunas**, **Belum Lunas**, **Lewat Jatuh Tempo**, atau **Dibatalkan**);
- **Tanggal Invoice**, **Periode**, **Jatuh Tempo**, dan **Tanggal Bayar** (bila sudah lunas);
- data pelanggan, detail layanan, dan rincian tagihan bernomor;
- total, sudah dibayar, dan sisa;
- **riwayat pembayaran**: tanggal dan metode setiap pembayaran;
- rekening tujuan transfer (bila belum lunas) dan stempel **LUNAS** (bila sudah lunas).

Kwitansi 58mm tidak berubah. Tombolnya tetap **Cetak Kwitansi 58mm**.

## Pelanggan dengan dua nama

Ada pelanggan yang dikenal di lapangan dengan nama lama, sedangkan datanya memakai nama KTP. Billing menyimpan keduanya:

- **Kotak cari** menemukan pelanggan dari nama KTP **maupun** nama alias. Ketik "Ica" atau "Aisyah", hasilnya pelanggan yang sama.
- Di daftar admin, invoice, dan kwitansi tampil **nama KTP (alias)**, misalnya *Siti Aisyah (Ica)*.
- Di daftar tugas petugas dan Rekap Bayar Tahunan, yang ditonjolkan **nama alias**, dengan nama KTP kecil di bawahnya.

## Mendaftarkan pelanggan baru

1. Buka **Pelanggan → Customer → Tambah Customer**.
2. Isi data dengan teliti. **NIK, No. HP, dan NPWP tidak boleh sama** dengan pelanggan lain, termasuk pelanggan yang sudah diarsipkan.
   - **Nama Customer** diisi sesuai KTP.
   - **Nama Alias** diisi nama yang dikenal di lapangan bila berbeda, misalnya nama saat daftar dulu (*Ica*, *B. Lin sekolahan*). Kosongkan bila sama.
3. Simpan, lalu tambahkan **layanan** (paket internet) dari halaman detail pelanggan:
   - **Paket Layanan**: pilih paket yang diambil.
   - **Tanggal Aktivasi**: hari internet mulai menyala.
   - **Aturan Bayar**: *bayar di awal* (umumnya) atau *bayar di akhir*.
   - **Kebijakan tagihan awal**: lihat rincian *Total tagihan awal* yang muncul otomatis sebelum menyimpan.
4. Kalau pelanggan langsung membayar tagihan awalnya, catat pembayarannya di formulir yang sama.

> Satu pelanggan = satu layanan. Pelanggan yang ingin pindah paket cukup **diubah paketnya**, tidak perlu dibuatkan layanan baru.

## Menjawab pertanyaan pelanggan

| Pertanyaan pelanggan | Lihat di mana |
|---|---|
| "Tagihan saya berapa?" | Detail pelanggan → bagian **Belum Lunas** |
| "Batas bayarnya kapan?" | Detail tagihan → **Jatuh Tempo**. Jatuh tempo bisa beberapa hari setelah tanggal tagihan, sesuai Konfigurasi. Pelanggan baru dihitung telat sehari setelah jatuh tempo. |
| "Minta invoice / bukti lunas." | Detail tagihan → **Cetak Invoice**. Invoice lunas memuat tanggal bayar dan stempel LUNAS. |
| "Sudah saya bayar, kok masih ditagih?" | Detail tagihan → riwayat pembayaran. Kalau bayar lewat petugas lapangan, cek apakah setorannya sudah **disahkan**. |
| "Kenapa tagihan saya beda dari biasanya?" | Detail tagihan → rincian. Bisa karena prorata (aktif/putus di tengah bulan), ubah paket, kompensasi gangguan, atau tunggakan lama (*Saldo awal*). |
| "Bisa bayar online?" | Bisa. Admin dapat mengirim link bayar, atau pelanggan membayar sendiri lewat **portal pelanggan**. |
| "Internet saya diputus." | Cek tunggakan. Setelah lunas, admin memproses **Review Restore** agar internet menyala lagi. |

## Deposit / titip uang

Pelanggan ingin menitip uang untuk bulan depan? Buka **Penagihan → Deposit Pelanggan → Catat Deposit**.

Catatan: deposit **tidak bisa** dicatat selama pelanggan masih punya tunggakan. Dalam kasus itu, catat sebagai pembayaran tagihan saja, karena kelebihannya otomatis menjadi saldo.

## Setoran petugas kolektif

Kalau peran Anda punya hak **mengesahkan setoran**, uang yang dibawa petugas lapangan perlu Anda cocokkan lalu sahkan. Caranya ada di panduan **Koordinator penagihan kolektif**.
