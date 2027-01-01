# Panduan Admin Penagihan

Sebagai admin, Anda menjaga agar **tagihan terbit tepat waktu, pembayaran tercatat benar, dan pelanggan menunggak ditangani dengan adil**. Panduan ini disusun mengikuti ritme kerja bulanan.

## Kalender kerja bulanan

| Kapan | Apa yang dilakukan | Menu |
|---|---|---|
| Awal bulan (tanggal tagih) | Pastikan tagihan bulan ini sudah terbit | Penagihan → Periode & Generate |
| Sehari setelah jatuh tempo | Pelanggan yang belum bayar mulai dihitung telat | Dashboard, Laporan → Piutang |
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

Tanggal **jatuh tempo** tagihan = tanggal tagih + angka *Jatuh tempo (hari setelah tanggal tagihan)* di **Sistem → Konfigurasi → Penagihan**. Contoh: tanggal tagih 5, isian 10 → jatuh tempo tanggal 15, telat mulai tanggal 16. Nominal tagihan tidak berubah. Pengaturannya dijelaskan di panduan [Superadmin](09-superadmin.md#2-konfigurasi).

Setelah generate, sistem otomatis:

- memotong tagihan dengan **saldo deposit** pelanggan dan **kompensasi** yang sudah disetujui;
- menandai **Lunas** tagihan yang totalnya **Rp 0** (pelanggan yang digratiskan), jadi tidak masuk tunggakan, pengingat, atau Review Suspend. Bila harga 0 itu ternyata salah input, pakai [Take Down & Koreksi](#2c-membetulkan-tagihan-karena-salah-input-layanan);
- mengantrikan WhatsApp *tagihan baru*. Pesan dikirim antara pukul 07.00–21.00.

## 2. Dashboard: memantau tanpa refresh

Dashboard memperbarui diri setiap 30 detik (lihat penanda **● Live**):

- **Hari ini**: uang masuk, tagihan jatuh tempo, setoran menunggu, kondisi router.
- **Menurut pembayaran**: uang yang diterima di bulan itu, apa pun bulan tagihannya. Dipisah: untuk tagihan bulan itu, untuk tagihan bulan lain (mis. tunggakan), dan masuk ke deposit. Pakai ini untuk mencocokkan keuangan.
- **Menurut invoice**: total tagihan periode itu, sudah dibayar (kapan pun uangnya diterima), sisa, lewat jatuh tempo. Saat dibuka, dashboard langsung menampilkan **periode bulan ini**. Kalau periode bulan ini belum ada, yang tampil adalah periode terdekat. Kalau belum ada periode sama sekali, periode bulan ini dibuat otomatis sebagai *draft* (belum ada tagihan, generate tetap dari menu Periode & Generate). Ganti periodenya lewat pilihan *Periode*, termasuk *Semua periode*.
- **Pelanggan** (bila Anda boleh melihat pelanggan): angka besar = **pelanggan aktif**, termasuk yang sedang isolir (jumlah isolirnya tertulis di bawah angka). **Prospek** ditampilkan terpisah. Pelanggan **nonaktif / putus** tidak dicampur ke angka aktif: klik tombol **Nonaktif / putus** untuk membuka jumlahnya per desa. Di sebelah kanan ada **Aktif per desa**: batang perbandingan tiap desa (bagian kuning = isolir, label hijau = pasang baru bulan ini), bisa dicari dengan kotak *Cari desa* dan diurutkan *Terbanyak* atau *A–Z*. Klik nama desa, atau pilih **Desa** di kanan atas kartu, untuk melihat angka satu desa saja: tampil juga porsi desa itu dari seluruh pelanggan aktif dan peringkatnya. Kotak hijau *pasang baru* menghitung pelanggan aktif yang tanggal pasangnya di bulan ini. Semua angka bisa diklik untuk membuka daftar pelanggan yang sudah tersaring (desa + status). Pelanggan yang diarsipkan tidak dihitung. Bagian ini diperbarui saat halaman dimuat ulang, tidak ikut pembaruan 30 detik.
- **Grafik 14 hari**: uang masuk per hari, untuk melihat pola, misalnya ramai tiap tanggal berapa.

## 2a. Mencetak invoice

Klik ikon printer di **Daftar Billing**, atau **Cetak Invoice** di detail tagihan. Jendela cetak langsung muncul tanpa tab baru. Tahan **Ctrl** saat klik untuk membuka invoice di tab baru.

Invoice memakai desain baru: status (Lunas / Belum Lunas / Lewat Jatuh Tempo / Dibatalkan), Tanggal Invoice, Periode, Jatuh Tempo, **Tanggal Bayar**, rincian, riwayat pembayaran, rekening tujuan, dan stempel LUNAS. Desain yang sama dipakai di portal pelanggan dan portal mitra. Rinciannya ada di panduan [Kasir](02-kasir.md#mencetak-invoice).

## 2b. Membatalkan pembayaran yang salah input

Untuk transaksi yang **salah dicatat** (salah tagihan, salah nominal, tercatat dobel). Untuk **pelanggan biasa** cukup admin, langsung dibatalkan. Untuk **mitra** dan **revenue share** harus disetujui **superadmin / owner**. Bila uangnya benar diterima lalu dikembalikan ke pelanggan, jangan dibatalkan; catat sebagai **refund**.

| Yang salah | Tombol Batalkan ada di |
|---|---|
| Pembayaran tagihan | Detail tagihan → riwayat pembayaran, ikon **⨯ merah** |
| Kwitansi kasir loket | **Laporan Kasir**, atau dari detail tagihannya |
| Setoran petugas yang sudah disahkan | Daftar setoran kolektif, atau dari detail tagihannya |
| Konfirmasi transfer mitra | Detail mitra → konfirmasi pembayaran, atau dari detail tagihannya |
| Deposit dan refund saldo | Detail deposit |
| Refund layanan yang sudah dibayar | Menu Refund |
| Revenue share yang sudah dicairkan | Detail revenue share |

1. Klik **Batalkan**. Halaman berikutnya menampilkan isi transaksi dan dampaknya: tagihan yang terbuka lagi dan saldo yang berubah.
2. Tulis alasannya, lalu klik **Batalkan transaksi**. Untuk mitra tombolnya **Ajukan pembatalan**.
3. Khusus mitra dan revenue share: superadmin / owner menerima tugas di lonceng, lalu memutuskan di **Penagihan → Pembatalan Transaksi**: **Setujui** atau **Tolak** (wajib alasan).
4. Setelah dibatalkan, saldo dan status tagihan kembali sendiri dan transaksinya tidak dihitung lagi di laporan. Catat ulang transaksi yang benar seperti biasa.

Yang perlu diingat:

- **Satu penerimaan uang batal seluruhnya.** Kwitansi kasir untuk tiga tagihan membatalkan ketiganya, termasuk titipannya. Begitu juga kelebihan bayar.
- **Deposit yang sudah terpakai** ikut ditarik dari tagihannya, sehingga tagihan itu kembali belum lunas.
- **Saldo sudah di-refund, atau revenue share sudah dicairkan?** Batalkan refund atau pencairannya dulu.
- **Refund layanan dan revenue share** yang batal otomatis dibuatkan antrean bayar baru.
- **Mitra** diberi tahu dan bisa mengirim konfirmasi baru. **Petugas** mencatat setoran baru.
- **Tidak bisa dibatalkan**: Duitku, saldo awal, dan beberapa data lama yang rinciannya tidak lengkap. Alasannya ditampilkan di halaman pembatalan.

## 2c. Membetulkan tagihan karena salah input layanan

Untuk layanan pelanggan biasa yang **salah diinput** (paket, harga, tanggal aktivasi, atau aturan bayar) dan tagihannya terlanjur terbit. Admin bisa langsung mengerjakannya; operator mengajukan dan admin menyetujui.

1. Buka detail tagihan yang salah, lalu klik **Take Down & Koreksi**. Bila beberapa tagihan salah, mulai dari yang **paling lama**.
2. Pilih salah satu:
   - **Betulkan layanan & terbitkan ulang**: isi data layanan yang benar. Tagihan ini dan tagihan sesudahnya dihitung ulang; nomor invoicenya tetap.
   - **Batalkan tagihan saja**: bulan itu tidak ditagih dan layanan tidak berubah.
3. Periksa kotak **Sebelum → sesudah**, tulis alasannya, lalu simpan. Centang kirim WhatsApp bila pelanggan perlu menerima tagihan yang benar.

Tagihan yang dibatalkan bisa ditagih lagi dengan tombol **Terbitkan Ulang** di detailnya. Bila paketnya berganti, sesuaikan profile PPPoE di router.

**Tidak bisa** bila tagihan (atau tagihan sesudahnya) sudah ada pembayaran, ada setoran kolektif yang menunggu, periodenya sudah ditutup, atau sudah dihitung ulang karena suspend / restore. Pembayaran input manual yang salah bisa [dibatalkan dulu](#2b-membatalkan-pembayaran-yang-salah-input). Tanggal aktivasi dan aturan bayar hanya bisa dibetulkan dari tagihan paling lama. Invoice mitra tetap lewat menu Mitra Reseller.

**Menyetujui pengajuan operator.** Pengajuan masuk ke lonceng notifikasi dan menu **Penagihan → Pengajuan Take Down**.

1. Baca alasan dan dampaknya. Angkanya dihitung dari data terbaru setiap halaman dibuka.
2. Klik **Setujui** untuk menjalankannya, atau tulis alasan lalu klik **Tolak**. Operator mendapat kabar keputusannya.

Pengajuan yang tagihannya sudah telanjur dibayar tidak bisa disetujui; tolak saja.

Pelanggan yang memang **pindah paket** (bukan salah input) tetap memakai **Ubah Paket**.

### Tagihan manual selama masa migrasi

Untuk tagihan bulan lama yang nominalnya tidak sama dengan data sebenarnya, termasuk yang tidak bisa di-take down karena sudah dibayar atau periodenya sudah ditutup.

1. Buka **Penagihan → Tagihan Manual (Migrasi)**, lalu pilih pelanggannya. Bisa juga lewat tombol **Tagihan Manual** di detail tagihan atau riwayat pelanggan.
2. Semua bulan pelanggan itu tampil. **Centang** bulan yang salah, boleh beberapa sekaligus.
3. Isi **nominal sebenarnya**, yang **dibayar sebelum migrasi** (bila ada), dan **jatuh tempo**. Pilih *Tidak ditagih* bila bulan itu memang tidak ada tagihannya.
4. Periksa kolom **Sisa nanti**, tulis alasannya, lalu klik **Ajukan**. Tagihan baru berubah setelah disetujui superadmin / owner.

Contoh: Agustus tercatat Rp 120.000, seharusnya Rp 40.000. Centang Agustus, isi 40000, lalu ajukan.

Yang perlu diketahui:

- *Dibayar sebelum migrasi* hanya mengurangi tagihan. Tidak masuk kas atau laporan pembayaran, tetapi dihitung di Laporan → Pendapatan Bersih pada bulan tagihannya.
- Pembayaran yang sudah tercatat di web tidak berubah. Bila pembayarannya lebih besar dari nominal baru, pilih salah satu: centang **Masukkan kelebihan ke saldo deposit** (uangnya memang diterima), atau [batalkan dulu pembayarannya](#2b-membatalkan-pembayaran-yang-salah-input) (salah catat).
- Tagihan yang menjadi belum lunas dengan jatuh tempo lama akan muncul sebagai lewat jatuh tempo dan bisa masuk **Review Suspend**. Mundurkan jatuh temponya bila pelanggan perlu waktu.
- Pelanggan tidak dikirimi WhatsApp. Tagihan yang sudah diisi manual tidak dihitung ulang oleh sistem.
- Satu pelanggan hanya bisa punya satu pengajuan yang menunggu. Pengajuan hanya bisa dibuat selama masih dibuka superadmin.

## 2d. Menerima tunai dari operator dan kasir

1. Buka **Penagihan → Terima Tunai**. Satu kotak berisi seluruh tunai satu hari, dengan jumlah per orang yang mencatatnya.
2. Hitung uangnya, cocokkan dengan total hari itu. Tekan nama orangnya untuk melihat pelanggannya.
3. Tekan **Terima**, sebaiknya setelah loket tutup. Uangnya masuk kas finance dan terkirim ke web finance.

- Habis libur atau cuti? Tekan **Terima semua** untuk menerima semua hari yang menunggu, termasuk hari ini.
- Uangnya kurang? Lihat jumlah per orang, lalu selesaikan langsung dengan orangnya. Uang yang berpindah tangan dulu (mis. kasir ke
  operator) tetap tertulis atas nama yang mencatat.
- Salah tekan? Buka tab **Sudah diterima**, cari harinya, tulis alasannya, lalu **Batalkan penerimaan**. Beri tahu finance.
- Tunai yang Anda catat sendiri langsung masuk kas finance.

## 3. Review Suspend: bersikap tegas tapi manusiawi

Pelanggan muncul di **Review Suspend** setelah melewati jatuh tempo lebih dari batas hari di Konfigurasi (bawaan 15 hari). Jatuh tempo bisa diberi jarak dari tanggal tagih di Konfigurasi (*Jatuh tempo (hari setelah tanggal tagihan)*), mis. tagihan tanggal 5 jatuh tempo tanggal 15. Untuk tiap pelanggan Anda punya dua pilihan:

- **Beri Toleransi**: isi tanggal batas dan catatan, misalnya *"janji bayar tgl 20, sudah konfirmasi via WA"*. Pelanggan tidak akan muncul lagi sampai tanggal itu.
- **Suspend**: internet diisolir lewat router. Status layanan baru berubah **setelah router memastikan** isolir berhasil. Hasilnya bisa dipantau di **Jaringan → Tindakan Jaringan**.

> Setelah migrasi data lama, banyak pelanggan langsung muncul di Review Suspend karena memang menunggak. Berikan toleransi bertahap, jangan suspend semuanya sekaligus.

## 4. Review Restore: menyalakan kembali

Begitu tunggakan lunas, pelanggan muncul di **Review Restore**. Pilih pelanggan, lalu klik restore. Internet menyala setelah router mengonfirmasi.

## 5. Kompensasi gangguan

Ada gangguan yang membuat internet mati lama? Buka **Penagihan → Kompensasi → Ajukan**. Di **Layanan pelanggan**, klik lalu ketik nama, nama alias, No. layanan, kode, desa, atau No. HP untuk mencari pelanggannya. Kemudian pilih metodenya:

- **Downtime**: isi jam mulai dan selesai gangguan. Potongan dihitung sesuai lamanya.
- **Persentase**: potongan sekian persen dari harga paket.

Klik **Hitung** untuk melihat nominalnya, lalu **Ajukan**. Potongan baru berlaku setelah **disetujui**, dan masuk ke tagihan pelanggan tersebut (atau tagihan berikutnya bila tagihan bulan itu sudah lunas).

**Kompensasi salah?** Buka detailnya, isi alasan di **Batalkan Kompensasi**, lalu ajukan ulang yang benar. Tagihannya otomatis kembali ke nominal semula. Bila tagihannya sudah **lunas**, hanya **superadmin** yang bisa membatalkan; tagihan itu kembali belum lunas sebesar potongannya, dan pembayaran yang sudah masuk tetap tercatat.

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

- **Akun Gudang (role mitra)** (opsional): akun mitra di web gudang. Nama, email, No. HP, dan alamat terisi dari akun itu. Satu akun hanya untuk satu mitra. Setelah mitra disimpan, akun login ini **terkunci**: di **Ubah Data & Tarif** akun tampil sebagai teks (bukan pilihan) dan akun lain tidak ditawarkan. Data kontak (nama, email, HP, alamat) tetap bisa diubah. Tombol **Daftarkan sebagai Mitra** di **Akses User** membuka form ini dengan akunnya sudah terpilih;
- **Data mitra**: nama, penanggung jawab (PIC), No. HP, email, alamat. Tidak perlu (dan tidak bisa) memilih pelanggan dari menu Pelanggan; mitra tidak tercampur dengan pelanggan SKYTAMA. Pelanggan milik mitra dikelola di sistem mitra sendiri;
- **Bandwidth** download/upload;
- **Tarif mitra**: *Biaya admin* dan *BHP USO* (persen dari harga pokok, bawaan dari Konfigurasi → Layanan, boleh beda per mitra) atau komponen lain. Kolom *Simulasi Harga Pokok* hanya contoh hitungan;
- **Harga Internet per Mbps / bulan** (kosong = bawaan di Konfigurasi → Layanan, boleh beda per mitra) dan **Tanggal Cair** cashback.

**Upgrade / ubah bandwidth:** di halaman mitra, kartu **Bandwidth {bulan}** menunjukkan bulan berikutnya yang belum punya invoice beserta tagihan internetnya bila tidak diubah:

- **Pakai hitungan sebelumnya**: bandwidth & harga per Mbps bulan lalu dilanjutkan mulai tanggal 1 (tercatat di riwayat). Tanpa klik pun angka terakhir tetap dipakai;
- **Ada upgrade / perubahan harga?**: isi **Berlaku Mulai**, bandwidth, dan harga per Mbps baru, lalu **Catat Perubahan**. Tagihan internet bulan itu dipecah per tanggal, prorata per hari.

Bisa juga lewat **Ubah Data & Tarif** (isi **Berlaku Mulai**).

**Salah catat riwayat bandwidth?** Selama bulannya belum punya invoice, klik **Ubah** di baris **Riwayat bandwidth** untuk memperbaiki tanggal / Mbps / harga, atau **Hapus baris**. Baris di bulan yang sudah punya invoice bertanda **Terkunci**: take down invoice bulan itu dulu.

**Take down invoice** (invoice salah, belum dibayar sama sekali): di daftar invoice mitra klik **Take down**, isi alasan. Invoice mitra bulan itu akan dibatalkan setelah **disetujui superadmin / owner** (izin *mitras.invoices.takedown*). Permintaan yang menunggu tampil di halaman mitra, di **Daftar Mitra** (angka merah di menu), dan sebagai **approval di lonceng / Pusat Notifikasi** penyetuju. Penyetuju klik **Tinjau** di notifikasi (atau buka mitranya), lalu **Setujui take down** atau **Tolak**. Pengaju mendapat kabar keputusannya di lonceng. Bila yang mengajukan sudah punya izin itu, langsung dijalankan. Setelah dibatalkan, riwayat bandwidth bulan itu bisa diperbaiki dan invoice dibuat ulang (nomor sama). Invoice yang sudah ada pembayaran tidak bisa di-take down.

**Invoice tiap bulan (bayar di akhir):** mitra membayar setelah memakai. Pemakaian satu bulan dihitung setelah bulan itu selesai dan ditagih di bulan berikutnya, mis. pemakaian **Oktober** dibuat mulai 1 November dan masuk tagihan **November**. Pemakaian bulan yang belum selesai belum bisa dibuat invoicenya. Buka mitranya, di **Buat invoice bulanan** pilih **Bulan Pemakaian**, isi **Pokok Tagihan** dan **Jam Gangguan (SLA)** (bawaan 0; klik *Pakai saran* untuk memakai angka dari monitoring IP). Sistem membuat **satu tagihan** beserta lampiran rincian internet:

1. **Invoice 1, tagihan ke mitra (yang dibayar):** pokok tagihan (tanpa prorata) + **biaya admin** dan **BHP USO** dari pokok. Contoh pokok Rp 10.000.000, admin 11% + BHP USO 1,75% + admin 3% = Rp 1.575.000 → **Rp 11.575.000**.
2. **Invoice 2, rincian tagihan internet (hanya informasi, tidak perlu dibayar):** satu baris per bandwidth yang berlaku bulan itu, harga bulanan dibagi 30 per hari (Konfigurasi → Layanan *mitra_prorate_days*), dikurangi potongan gangguan, ditambah biaya admin dan BHP USO yang sama:
   - Internet Dedicated 200Mbps 1 November - 2 November 2026 (200 × Rp 21.000 × 2/30) = Rp 280.000
   - Internet Dedicated 350Mbps 3 November - 30 November 2026 (350 × Rp 21.000 × 28/30) = Rp 6.860.000
   - Biaya admin + BHP USO = Rp 1.575.000 → total **Rp 8.715.000**

Rincian kedua invoice dan perkiraan cashback tampil sebelum disimpan. Rincian internet ikut tercetak sebagai lampiran invoice. Satu invoice per bulan pemakaian; salah ketik bisa diperbaiki dengan **Ubah nominal** (pokok dan jam gangguan) selama belum ada pembayaran. Invoice mitra dibayar seperti tagihan biasa (Kasir / Billing). Mitra tidak ikut generate tagihan bulanan maupun Review Suspend. **Ubah Tarif** hanya berlaku untuk invoice berikutnya.

**Cashback** dihitung otomatis per bulan, tidak diisi manual:

> Cashback = invoice 1 (tagihan) − invoice 2 (rincian tagihan internet)

Contoh di atas: Rp 11.575.000 − Rp 8.715.000 = **Rp 2.860.000**. Gangguan (SLA) memotong rincian internet sehingga cashback bertambah. Bila rincian internet lebih besar, cashback 0.

Cashback tidak mengurangi tagihan. Setelah invoice bulan itu lunas (cashback di atas 0), muncul dokumen di **Mitra Reseller → Revenue Share**:

1. Status *Menunggu dicairkan*, tanggal cair = tanggal cair berikutnya setelah lunas. Filter *Jatuh tempo cair* menampilkan yang sudah waktunya.
2. Buka dokumennya untuk mengubah nominal/tanggal bila perlu, lalu **Tandai Dicairkan** (metode & no. referensi transfer). Tombol **Dokumen** mencetak bukti revenue share terpisah dari invoice.
3. Bila pembayaran tagihan dibatalkan, revenue share yang belum dicairkan ikut batal otomatis.

**Login mitra (portal mitra):** akun Gudang ber-role *mitra* yang sudah ditautkan bisa login ke web Billing dengan akun gudangnya. Mitra hanya melihat datanya sendiri: **Dashboard** (tagihan belum dibayar, jatuh tempo, cashback, status koneksi, rekening pembayaran SKYTAMA), **Tagihan**, **Diskusi**, **Cashback**, dan **Panduan** ([13-portal-mitra.md](13-portal-mitra.md)). Mitra tidak bisa membuka menu lain atau data mitra/pelanggan lain. Akun mitra yang belum ditautkan melihat pesan untuk menghubungi admin.

**Konfirmasi pembayaran dari mitra:** mitra mentransfer lalu mengirim bukti dari portalnya (bank asal, atas nama, rekening tujuan SKYTAMA, nominal, tanggal). Admin pemegang izin *payments.create* mendapat notifikasi; daftar yang menunggu tampil di **Daftar Mitra** dan di halaman mitra (**Konfirmasi pembayaran dari mitra**):

1. Klik **Lihat** untuk membuka bukti, lalu cocokkan dengan mutasi rekening tujuan.
2. **Terima**: dicatat sebagai pembayaran transfer biasa (tanggal = tanggal transfer, bank asal & rekening tujuan ikut tercatat). Invoice lunas bila nominalnya menutup sisa, lalu cashback dibuat.
3. **Tolak**: isi alasan; mitra melihat alasannya dan bisa mengirim ulang.

**Diskusi tagihan dengan mitra:** mitra bisa bertanya atau menegosiasikan tagihan di kotak diskusi invoice. Admin pemegang *mitras.manage* mendapat notifikasi setiap komentar mitra. Balas dari tautan **Diskusi** di daftar invoice mitra (atau halaman tagihan); mitra mendapat notifikasi balasan.

## 7. Deposit, refund, dan layanan diputus

- **Deposit**: titipan uang pelanggan. Otomatis dipakai untuk tagihan berikutnya. Deposit via transfer wajib memilih **rekening tujuan** (bila sudah ada rekening aktif).

### Rekening perusahaan (rekening tujuan transfer)

Menu **Master Data → Rekening Perusahaan** (hak *Kelola rekening perusahaan*). Daftarkan semua rekening perusahaan yang menerima transfer pelanggan: bank, nomor rekening (angka saja, sama persis dengan di mutasi), atas nama, keterangan.

- Setelah ada **minimal satu rekening aktif**, setiap pembayaran / deposit **transfer** baru wajib memilih rekening tujuan. Petugas kolektif boleh mengosongkannya.
- Rekening yang sudah dipakai tidak bisa dihapus dan bank/nomornya terkunci. Bila rekening tidak dipakai lagi, ubah statusnya menjadi **Nonaktif** (riwayat tetap utuh).
- Ikon daftar di tiap baris membuka Laporan Pembayaran yang difilter ke rekening itu.
- **Putus layanan**: hari yang sudah dibayar tetapi tidak terpakai menjadi saldo. Saldo dipakai dulu untuk tunggakan, sisanya masuk **Refund Pelanggan** untuk dibayarkan kembali.
- **Uang tunai**: semuanya masuk ke satu kas, **Cash Finance**. Yang diterima operator atau kasir masuk setelah Anda menekan **Terima** (lihat 2d).
- **Membayar refund**: pilih dari rekening atau kas mana uangnya diambil. Untuk transfer, lampirkan foto bukti.

## 8. Notifikasi WhatsApp

Di **Sistem → Notifikasi** Anda bisa melihat antrian pesan dan statusnya (menunggu, terkirim, gagal). Halaman ini live. Pesan gagal bisa dikirim lagi dengan tombol **Kirim Ulang**. Untuk tagihan tertentu, gunakan tombol **Kirim Pengingat** di detail tagihan.

### Menyaring daftar customer

Di menu **Customer**, daftar bisa disaring dengan **Status**, **Layanan** (satu paket, semua paket dalam satu katalog, atau *Belum ada layanan*), dan **Desa**. Semua filter bisa digabung dengan pencarian.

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

Ada dua sudut pandang, pilih di atas tabel:

- **Menurut pembayaran** (bawaan): angka = uang yang **diterima di bulan itu**. Contoh: tunggakan Maret dan Juni masing-masing 120rb dibayar Desember → kolom Desember berisi **240**, Maret dan Juni tertulis *lunas*. Baris *Uang diterima* di bawah sama dengan **Uang masuk** di laporan Pendapatan Bersih (tanpa filter).
- **Menurut invoice**: angka = uang yang membayar **tagihan bulan itu**. Contoh yang sama: Maret 120, Juni 120.

Tunai yang belum ditekan **Terima** oleh admin ditulis *belum diterima* dan tidak ikut dijumlah di *Menurut pembayaran*. *Dibayar sebelum migrasi* selalu masuk ke bulan tagihannya.

Cara membaca isi kolom bulan di *Menurut invoice* (angka dalam **ribuan rupiah**, 150 = Rp150.000):

| Tampilan | Artinya |
|---|---|
| **150** (hijau) | Lunas. Angkanya uang yang dibayar untuk bulan itu. |
| Kosong | **Belum lunas.** Kalau berwarna merah muda, sudah lewat jatuh tempo. |
| **50** + *sisa 100* (oranye) | Baru dibayar sebagian. |
| *lunas* (biru) | Lunas dari deposit: dibayar di muka, atau kelebihan bayar bulan sebelumnya. |
| *komp* / garis ungu di bawah | Ada potongan kompensasi gangguan. *komp* saja = lunas karena kompensasi. |
| – (abu-abu) | Belum ada tagihan (belum berlangganan atau belum di-generate). |

