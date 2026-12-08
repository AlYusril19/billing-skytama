# Panduan Admin Penagihan

Sebagai admin, Anda menjaga agar **tagihan terbit tepat waktu, pembayaran tercatat benar, dan pelanggan menunggak ditangani dengan adil**. Panduan ini disusun mengikuti ritme kerja bulanan.

## Kalender kerja bulanan

| Kapan | Apa yang dilakukan | Menu |
|---|---|---|
| Awal bulan (tanggal tagih) | Pastikan tagihan bulan ini sudah terbit | Penagihan → Periode & Generate |
| Setiap hari | Pantau Dashboard: uang masuk hari ini, jatuh tempo hari ini, setoran menunggu | Dashboard |
| Setiap hari | Sahkan setoran petugas kolektif | Penagihan Kolektif → Pengesahan Setoran |
| Setelah jatuh tempo + toleransi | Tinjau pelanggan yang perlu disuspend | Suspend & Restore → Review Suspend |
| Saat pelanggan melunasi | Nyalakan kembali internetnya | Suspend & Restore → Review Restore |
| Akhir bulan | Cek pencapaian target & laporan | Laporan → Target Penagihan, Laporan Billing |

## 1. Menerbitkan tagihan bulanan

Tagihan bisa terbit **otomatis** (bila diaktifkan di Konfigurasi) atau **manual**:

1. Buka **Penagihan → Periode & Generate**.
2. Buat periode bulan ini bila belum ada.
3. Klik **Generate**.

Tenang, generate **aman diulang**. Pelanggan yang sudah punya tagihan bulan itu tidak akan ditagih dua kali, dan pelanggan yang baru aktif belakangan akan ikut tertagih.

Setelah generate, sistem otomatis:

- memotong tagihan dengan **saldo deposit** pelanggan dan **kompensasi** yang sudah disetujui;
- mengantrikan WhatsApp *tagihan baru*. Pesan dikirim antara pukul 07.00–21.00.

## 2. Dashboard: memantau tanpa refresh

Dashboard memperbarui diri setiap 30 detik (lihat penanda **● Live**):

- **Hari ini**: uang masuk, tagihan jatuh tempo, setoran menunggu, kondisi router.
- **Ringkasan periode**: total tagihan, sudah dibayar, sisa, lewat jatuh tempo. Saat dibuka, dashboard langsung menampilkan **periode bulan ini**. Kalau periode bulan ini belum ada, yang tampil adalah periode terdekat. Kalau belum ada periode sama sekali, periode bulan ini dibuat otomatis sebagai *draft* (belum ada tagihan, generate tetap dari menu Periode & Generate). Ganti periodenya lewat pilihan *Periode*, termasuk *Semua periode*.
- **Grafik 14 hari**: uang masuk per hari, untuk melihat pola, misalnya ramai tiap tanggal berapa.

## 3. Review Suspend: bersikap tegas tapi manusiawi

Pelanggan muncul di **Review Suspend** setelah melewati jatuh tempo lebih dari batas hari di Konfigurasi (bawaan 15 hari). Untuk tiap pelanggan Anda punya dua pilihan:

- **Beri Toleransi**: isi tanggal batas dan catatan, misalnya *"janji bayar tgl 20, sudah konfirmasi via WA"*. Pelanggan tidak akan muncul lagi sampai tanggal itu.
- **Suspend**: internet diisolir lewat router. Status layanan baru berubah **setelah router memastikan** isolir berhasil. Hasilnya bisa dipantau di **Jaringan → Tindakan Jaringan**.

> Setelah migrasi data lama, banyak pelanggan langsung muncul di Review Suspend karena memang menunggak. Berikan toleransi bertahap, jangan suspend semuanya sekaligus.

## 4. Review Restore: menyalakan kembali

Begitu tunggakan lunas, pelanggan muncul di **Review Restore**. Pilih pelanggan, lalu klik restore. Internet menyala setelah router mengonfirmasi.

## 5. Kompensasi gangguan

Ada gangguan yang membuat internet mati lama? Buka **Penagihan → Kompensasi → Ajukan**:

- **Downtime**: isi jam mulai dan selesai gangguan. Potongan dihitung sesuai lamanya.
- **Persentase**: potongan sekian persen dari harga paket.

Klik **Hitung** untuk melihat nominalnya, lalu **Ajukan**. Potongan baru berlaku setelah **disetujui**, dan masuk ke tagihan pelanggan tersebut (atau tagihan berikutnya bila tagihan bulan itu sudah lunas).

## 6. Ubah paket

Dari detail pelanggan, klik tombol **ubah paket** di layanan:

- **Naik paket (upgrade)**: berlaku langsung, selisih harga dihitung per hari.
- **Turun paket (downgrade)**: berlaku mulai bulan depan.

Profil PPPoE di router **tidak** berubah otomatis. Minta tim jaringan menyesuaikannya.

## 6b. Pelanggan dedicated (harga kesepakatan)

**Menyiapkan katalog (sekali):** di **Katalog Layanan**, buat katalog dengan **Jenis Layanan** *Dedicated*, lalu buat paket di dalamnya (mis. "Dedicated 200 Mbps"). Harga paket hanya acuan. Mitra reseller **tidak** dibuat di sini (lihat 6c).

**Menambah layanan:** pilih paket dedicated. Kolom harga berubah menjadi:

- **Harga pokok kesepakatan** (hasil kesepakatan sales) dan **bandwidth** download/upload (kosong = sama dengan paket);
- **Komponen harga**: bawaan *Biaya admin* dan *BHP USO*, dihitung dari harga pokok dengan persen dari Konfigurasi → Layanan. Persennya boleh diubah untuk pelanggan ini, atau tambah baris sendiri (persen / nominal tetap, dari harga pokok, subtotal, atau komponen lain);
- **Total tagihan per bulan** terhitung otomatis. Tidak ada PPN.

Contoh: pokok Rp 5.000.000 + admin 10% (Rp 500.000) + BHP USO 1,75% (Rp 87.500) = **Rp 5.587.500/bulan**. Dua pelanggan 200 Mbps boleh berbeda harganya.

Upgrade/downgrade lewat **Ubah Paket** (isi harga pokok & bandwidth baru; aturan prorata sama seperti paket biasa). Pelanggan dedicated **tidak** muncul di Review Suspend: bila menunggak, suspend manual lewat Edit Layanan. Monitoring koneksinya diatur di Jaringan (lihat panduan Jaringan → Monitoring IP).

## 6c. Mitra reseller (menu Mitra Reseller)

Mitra (mis. ambil 300 Mbps lalu dijual sendiri) punya **menu sendiri: Mitra Reseller → Daftar Mitra**. Semua mitra memakai satu layanan "Mitra Reseller" yang dibuat otomatis, jadi tidak perlu membuat katalog/paket, dan mitra tidak muncul di halaman Layanan.

**Mendaftarkan mitra:** klik **Daftarkan Mitra**, isi:

- **Akun Gudang (role mitra)** (opsional): akun mitra di web gudang. Nama, email, No. HP, dan alamat terisi dari akun itu. Satu akun hanya untuk satu mitra. Tombol **Daftarkan sebagai Mitra** di **Akses User** membuka form ini dengan akunnya sudah terpilih;
- **Data mitra**: nama, penanggung jawab (PIC), No. HP, email, alamat. Tidak perlu (dan tidak bisa) memilih pelanggan dari menu Pelanggan; mitra tidak tercampur dengan pelanggan SKYTAMA. Pelanggan milik mitra dikelola di sistem mitra sendiri;
- **Bandwidth** download/upload;
- **Tarif mitra**: *Biaya admin* dan *BHP USO* (persen dari harga pokok, bawaan dari Konfigurasi → Layanan, boleh beda per mitra) atau komponen lain. Kolom *Simulasi Harga Pokok* hanya contoh hitungan;
- **Harga Internet per Mbps / bulan** (kosong = bawaan di Konfigurasi → Layanan, boleh beda per mitra) dan **Tanggal Cair** cashback.

**Upgrade bandwidth:** buka **Ubah Data & Tarif**, ganti bandwidth (atau harga per Mbps), isi **Berlaku Mulai** dan keterangan. Perubahan tercatat di **Riwayat bandwidth**; bulan yang terkena dihitung prorata per hari (mis. 15 hari 300 Mbps + 16 hari 500 Mbps).

**Invoice tiap bulan:** buka mitranya, di **Buat invoice bulanan** pilih bulan dan isi **Harga Pokok** = total penjualan mitra bulan itu. Rincian admin + BHP USO + total langsung terlihat sebelum disimpan. Contoh: pokok Rp 5.000.000 + admin 10% (Rp 500.000) + BHP USO 1,75% (Rp 87.500) = **Rp 5.587.500**. Bulan berikutnya penjualan berbeda → nominal berbeda. Isi juga **Jam Gangguan (SLA)**: total jam koneksi mitra terganggu bulan itu. Angka awalnya saran dari monitoring IP; ubah bila perlu. Satu invoice per bulan; salah ketik bisa diperbaiki dengan **Ubah nominal** (termasuk jam gangguan) selama invoice belum dibayar. Invoice mitra dibayar seperti tagihan biasa (Kasir / Billing). Mitra tidak ikut generate tagihan bulanan maupun Review Suspend. **Ubah Tarif** hanya berlaku untuk invoice berikutnya.

**Cashback** dihitung otomatis per invoice, tidak diisi manual:

> Cashback = total invoice − (harga internet per Mbps × bandwidth + biaya admin + BHP USO)

Biaya internet diprorata per hari bila bandwidth berubah di tengah bulan, dan dipotong sesuai jam gangguan. Contoh: 300 Mbps × Rp 10.000 = Rp 3.000.000; invoice Rp 5.587.500 (pokok 5 jt + admin 500 rb + BHP USO 87,5 rb) → cashback Rp 5.587.500 − Rp 3.000.000 − Rp 587.500 = **Rp 2.000.000**. Bila penjualan di bawah biaya internet, cashback 0. Perkiraan cashback tampil di form sebelum invoice disimpan, dan di kolom **Cashback** daftar invoice.

Cashback tidak tercetak di invoice dan tidak mengurangi tagihan. Setiap invoice mitra **lunas** dengan cashback di atas 0, muncul dokumen di **Mitra Reseller → Revenue Share**:

1. Status *Menunggu dicairkan*, tanggal cair = tanggal cair berikutnya setelah lunas. Filter *Jatuh tempo cair* menampilkan yang sudah waktunya.
2. Buka dokumennya untuk mengubah nominal/tanggal bila perlu, lalu **Tandai Dicairkan** (metode & no. referensi transfer). Tombol **Dokumen** mencetak bukti revenue share terpisah dari invoice.
3. Bila pembayaran tagihan dibatalkan, revenue share yang belum dicairkan ikut batal otomatis.

**Login mitra:** akun Gudang ber-role *mitra* yang sudah ditautkan bisa login ke web Billing dengan akun gudangnya. Mitra hanya melihat **Halaman Mitra** miliknya sendiri: bandwidth, status koneksi IP, rincian tarif, invoice per bulan (bisa dicetak) beserta status bayar, dan cashback. Mitra tidak bisa membuka menu lain atau data mitra/pelanggan lain. Akun mitra yang belum ditautkan melihat pesan untuk menghubungi admin.

## 7. Deposit, refund, dan layanan diputus

- **Deposit**: titipan uang pelanggan. Otomatis dipakai untuk tagihan berikutnya.
- **Putus layanan**: hari yang sudah dibayar tetapi tidak terpakai menjadi saldo. Saldo dipakai dulu untuk tunggakan, sisanya masuk **Refund Pelanggan** untuk dibayarkan kembali.

## 8. Notifikasi WhatsApp

Di **Sistem → Notifikasi** Anda bisa melihat antrian pesan dan statusnya (menunggu, terkirim, gagal). Halaman ini live. Pesan gagal bisa dikirim lagi dengan tombol **Kirim Ulang**. Untuk tagihan tertentu, gunakan tombol **Kirim Pengingat** di detail tagihan.

### Mengisi nama alias sekaligus

Untuk pelanggan lama yang di lapangan dikenal dengan nama lain, buka **Customer → Isi Nama Alias**:

1. Klik **Unduh Daftar Pelanggan**. File sudah berisi semua pelanggan.
2. Isi kolom kuning **Nama Alias**. Biarkan kosong bila tidak berubah, atau isi **-** untuk menghapus.
3. Unggah file, periksa daftar perubahannya, lalu **Simpan**.

Hanya nama alias yang berubah. Nama KTP dan tagihan tidak tersentuh.

Di template pesan WhatsApp (**Konfigurasi → Notifikasi**) tersedia `{alias}` untuk menyapa dengan nama alias. Template bawaan tetap memakai `{nama}` (nama KTP).

## 9. Laporan

| Laporan | Untuk apa |
|---|---|
| Laporan Billing | Rekap tagihan per periode |
| Rekap Bayar Tahunan | Tabel pelanggan × bulan seperti rekap manual: cek cepat siapa yang belum bayar, per desa atau per paket |
| Laporan Pembayaran | Uang masuk per metode / bank, dan status verifikasi |
| Piutang & Umur Piutang | Siapa yang menunggak dan sudah berapa lama |
| Target Penagihan | Pencapaian Target 1 / Target 2 bulan ini |

Semua laporan bisa dicetak (Ctrl+P). Menu dan tombol tidak ikut tercetak.

### Rekap Bayar Tahunan

Buka **Laporan → Rekap Bayar Tahunan**. Satu baris untuk setiap pelanggan, dikelompokkan per desa, dengan kolom Jan sampai bulan ini, lalu Paket, Nominal, dan Sisa tunggakan. Saring dengan Tahun, Desa, Paket, atau *Ada tunggakan*. Klik **Cetak** (otomatis landscape) atau **Unduh Excel**. Arahkan kursor ke sebuah kotak untuk melihat rinciannya, dan klik kotak itu untuk membuka tagihannya.

Cara membaca isi kolom bulan (angka dalam **ribuan rupiah**, 150 = Rp150.000):

| Tampilan | Artinya |
|---|---|
| **150** (hijau) | Lunas. Angkanya uang yang dibayar untuk bulan itu. |
| Kosong | **Belum lunas.** Kalau berwarna merah muda, sudah lewat jatuh tempo. |
| **50** + *sisa 100* (oranye) | Baru dibayar sebagian. |
| *lunas* (biru) | Lunas dari deposit: dibayar di muka, atau kelebihan bayar bulan sebelumnya. |
| *komp* / garis ungu di bawah | Ada potongan kompensasi gangguan. *komp* saja = lunas karena kompensasi. |
| – (abu-abu) | Belum ada tagihan (belum berlangganan atau belum di-generate). |

