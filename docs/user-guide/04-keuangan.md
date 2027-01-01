# Panduan Keuangan: Verifikasi & Rekonsiliasi

Tugas utama Anda adalah memastikan **setiap rupiah yang tercatat di Billing benar-benar masuk ke rekening atau kas perusahaan**.

## Arti "verifikasi"

Pembayaran yang dicatat kasir langsung melunasi tagihan, tanpa menunggu siapa pun, supaya pelayanan cepat. Tugas Anda adalah **memberi tanda centang** bahwa pembayaran itu **cocok dengan mutasi bank atau bukti yang ada**.

Verifikasi **tidak mengubah** status tagihan. Fungsinya sebagai stempel "sudah dicek keuangan".

## Langkah harian

1. Buka **Laporan → Laporan Pembayaran**.
2. Pilih rentang tanggal, misalnya tombol **Hari ini** atau **Bulan ini**.
3. Pilih **Rekening tujuan** (rekening perusahaan yang mutasinya Anda buka), atau filter **Metode = Transfer Bank** dan pilih **bank asal**, misalnya BRI. Rekap *per rekening tujuan* di kartu Rekap Transfer Bank menunjukkan total yang seharusnya masuk ke tiap rekening.
4. Buka mutasi rekening tersebut, lalu cocokkan **nominal, tanggal, dan nama pengirim**. Pilihan *Transfer tanpa rekening tujuan* menampilkan data lama yang belum diisi rekeningnya (bisa dilengkapi lewat Ubah Info).
5. Yang cocok: klik tombol **✓ verifikasi** di baris tersebut, atau centang beberapa sekaligus lalu verifikasi massal (butuh hak rekonsiliasi).
6. Yang **tidak** ditemukan di mutasi: jangan diverifikasi. Tanyakan ke kasir yang mencatatnya (namanya tertera) dan tulis catatan.

> Rekap di bagian atas laporan memisahkan **transfer tanpa nomor referensi**. Kelompok ini biasanya paling perlu diperhatikan.

## Pelanggan bayar lebih atau langsung 2 bulan

Contoh: tagihan Rp150.000, pelanggan transfer Rp300.000. Tagihannya lunas dan Rp150.000 sisanya masuk **deposit**. Di Laporan Pembayaran:

- Kolom **Nominal** berisi Rp150.000 (bagian tagihan). Di bawahnya tertulis **Uang diterima Rp300.000** dan ke mana sisanya masuk. Cocokkan angka *Uang diterima* ini dengan mutasi bank.
- **Rekap Transfer Bank** punya kolom *Uang masuk*, yaitu tagihan ditambah kelebihan ke deposit.
- Bulan depan, tagihan yang dibayar dari saldo muncul dengan metode deposit. Itu **bukan uang baru**, jadi tidak dihitung lagi di baris **= Uang diterima**.

Deposit yang dicatat tersendiri lewat menu Deposit (bukan kelebihan bayar) tidak punya baris di tabel ini. Jumlahnya ada di kartu **Uang Masuk (Kas)**.

## Membatalkan verifikasi

Salah centang? Verifikasi bisa dibatalkan, tetapi **wajib menulis alasan**. Alasan ini tercatat di riwayat aktivitas.

## Mengubah info pembayaran

Dengan hak **kelola info pembayaran**, Anda bisa memperbaiki *metode, rekening tujuan, bank asal, nomor referensi, rekening pengirim, dan catatan*.

**Nominal, tanggal bayar, dan tagihan tidak bisa diubah** oleh siapa pun lewat aplikasi. Bila nominalnya salah, koordinasikan dengan admin untuk koreksi yang tercatat.

## Pembayaran online (Duitku)

Pembayaran online tercatat **otomatis** begitu Duitku mengonfirmasi. Di **Penagihan → Pembayaran Online** (halaman live) Anda bisa memantau:

- **Menunggu Bayar**: pelanggan sudah membuka link tetapi belum membayar.
- **Perlu Dicek**: transaksi yang statusnya janggal. Klik **Cek Status** untuk menanyakan ulang ke Duitku.

Setiap malam sistem juga mencocokkan ulang transaksi online secara otomatis.

### Biaya admin & uang bersih

Setiap transaksi online yang **lunas** menampilkan tiga angka di kolom nominal:

- **Admin**: biaya admin Duitku untuk transaksi itu.
- **Bersih**: uang yang benar-benar masuk ke rekening perusahaan.
- **Cair**: tanggal pencairan (settlement) dari Duitku, bila sudah diketahui.

Keterangan di atas tabel menjelaskan siapa yang menanggung biaya admin. Bila ditanggung perusahaan: uang bersih = nominal − biaya admin.

Biaya admin diambil **otomatis** dari Duitku kira-kira tiap 30 menit. Tulisan kuning *Biaya admin belum diketahui* berarti datanya belum ada. Isi sendiri:

1. Klik tombol **Biaya admin** di baris transaksi.
2. Ketik biayanya (rupiah), lalu simpan.
3. Angka yang diisi manual diberi label **manual**.

Cocokkan **uang bersih** dengan mutasi pencairan Duitku di rekening perusahaan.

## Pendapatan bersih per desa

Buka **Laporan → Pendapatan Bersih**, pilih **Bulan** dan **Desa**. Tanpa memilih desa, semua desa tampil dalam satu tabel. Klik nama desa untuk melihat transaksinya satu per satu, lalu cocokkan dengan mutasi bank dan catatan kas.

**Bersih = uang masuk − biaya Duitku − refund − revenue share.**

- Bulan dihitung dari **tanggal uang diterima**, bukan bulan tagihannya. Tunggakan Agustus yang dibayar Desember masuk Desember.
- Refund dan revenue share mengurangi di bulan uangnya **dibayarkan**. Yang belum dicairkan, dibatalkan, atau dijadikan saldo deposit tidak mengurangi.
- Titip deposit dihitung saat uangnya diterima. Saat saldonya dipakai membayar tagihan, tidak dihitung lagi.
- Tunai yang belum ditekan **Terima** oleh admin belum dihitung; jumlahnya tampil di kartu tersendiri.
- Transfer yang belum dicocokkan tetap dihitung dan ditandai *Belum diverifikasi* di daftar transaksi.
- Desa mengikuti data pelanggan saat ini. Pengeluaran lain (gaji, listrik, alat) tidak dicatat di Billing, jadi tidak ikut mengurangi.

- **Tagihan manual (migrasi)**: isi kolom *Dibayar sebelum migrasi* masuk ke **bulan tagihannya**, bukan bulan saat diisi. Tampil di kolom *Sebelum migrasi*. Pembayaran yang dicatat lewat tombol Bayar tetap mengikuti tanggal bayarnya, jadi isi tanggal bayar yang sebenarnya.

Selain kolom *Sebelum migrasi*, totalnya sama dengan yang dikirim ke web finance.

## Target penagihan

Buka **Laporan → Target Penagihan**:

- **Target** = total tagihan bulan ini, dikurangi bagian yang dibayar dari saldo deposit.
- **Pencapaian** = tagihan yang lunas di bulan ini (termasuk pelunasan tunggakan bulan lalu), ditambah deposit yang diterima, dikurangi refund.

Pencapaian bisa lebih dari 100%, misalnya karena banyak tunggakan lama yang terlunasi.

## Kebiasaan baik

- Lakukan pencocokan **setiap hari**, supaya selisih tidak menumpuk.
- Tulis catatan yang jelas saat menemukan selisih. Rekan berikutnya akan sangat terbantu.
