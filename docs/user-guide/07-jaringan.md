# Panduan Jaringan & Teknisi

Bagian ini untuk tim yang memantau **router MikroTik** dan **koneksi PPPoE pelanggan**, serta yang menjalankan isolir (suspend) dan penyambungan kembali (restore).

## Dashboard Jaringan: pusat pantauan

Buka **Jaringan → Dashboard Jaringan**. Halaman ini **live** dan diperbarui setiap 15 detik, jadi cocok dibiarkan terbuka di layar monitor kantor.

| Bagian | Artinya |
|---|---|
| **Router Online** | Berapa router aktif yang bisa dihubungi. Merah berarti ada router yang mati atau tidak terjangkau. |
| **PPPoE Online** | Pelanggan yang sedang tersambung, dari semua pelanggan yang sudah dipetakan. |
| **Belum Dipetakan** | Layanan yang belum dihubungkan ke akun PPPoE di router. Suspend untuk layanan ini tidak bisa lewat router. |
| **Menunggu Persetujuan** | Permintaan suspend / restore yang perlu disetujui. |
| **Kartu router** | CPU, memori, sesi aktif, uptime, dan kapan terakhir dicek. Warna batang: hijau aman, kuning mulai tinggi, merah perlu perhatian. |
| **Diagram PPPoE** | Perbandingan pelanggan online, tidak online, dan belum dipetakan. |
| **Tindakan Terbaru** | 10 suspend / restore terakhir beserta statusnya. |

Data router dibaca otomatis **setiap 5 menit**. Mau tahu kondisi router saat ini juga? Klik **Cek sekarang** pada kartunya. Hasilnya muncul sebagai pemberitahuan di pojok kanan bawah.

> Router tiba-tiba merah? Cek dulu listrik dan koneksi (VPN) ke router, lalu tekan **Cek sekarang**. Admin juga otomatis mendapat pesan Telegram bila router mati lebih dari 10 menit.

## Monitoring Client: siapa yang down

Menu **Jaringan → Monitoring Client** (hak *Lihat monitoring client & router* atau *Lihat dashboard jaringan*). Halaman diperbarui otomatis tiap 30 detik; datanya dari pengecekan router tiap 2 menit.

- Yang dipantau hanya pelanggan yang **sudah dipetakan** ke PPPoE, layanannya **aktif**, dan tidak sedang diisolir. Pelanggan suspend, isolir, pending, putus, atau terarsip tidak pernah dihitung down.
- **Down** = PPPoE terputus 5 menit atau lebih. Di bawah itu tampil **Baru terputus** (biasanya hanya reconnect).
- **Tidak diketahui** = router-nya sedang tidak merespons, jadi status client belum bisa dipastikan.
- **Belum pernah online** = sejak dipetakan belum pernah terlihat tersambung.
- Tombol **Router / Desa** mengelompokkan ringkasan per router atau per desa (dari isian Desa di data pelanggan). Klik nama router/desa untuk melihat client-nya. Filter Desa `-` menampilkan pelanggan yang desanya belum diisi.
- Kotak kuning "Data monitoring belum diperbarui" berarti scheduler tidak berjalan; klik **Cek sekarang** di Dashboard Jaringan.

Notifikasi (lonceng di web dan Telegram grup jaringan):

- **Router tidak merespons** lebih dari 10 menit, lalu **Router kembali online** beserta lama gangguannya.
- **Kemungkinan gangguan Desa X / router Y**: minimal 3 client dan minimal 30% client di desa/router itu down bersamaan, lalu kabar saat sudah pulih.
- Client yang down sendirian tidak dikirim ke Telegram satu per satu.

## Pelanggan dedicated & mitra: monitoring IP

Pelanggan **dedicated** dan **mitra** (reseller) tidak memakai PPPoE. Mereka dipantau lewat **IP client**:

1. Buka **Jaringan → Pemetaan PPPoE**, cari pelanggannya (berlabel *Dedicated* / *Mitra · tanpa PPPoE*), klik **Atur IP** (untuk mitra juga bisa dari tombol **Monitoring IP** di halaman mitra).
2. Isi **Alamat IP client** yang bisa dijangkau dari server billing (IP publik atau lewat VPN).
3. Pilih **Metode**: *Ping (ICMP)*, atau *TCP connect (port)* bila perangkat client memblokir ping (isi port, misalnya 80, 443, atau 8291).
4. Klik **Simpan & Cek Sekarang**. Hasil cek pertama (merespons / tidak, latensi) langsung tampil.

Setelah itu server mengecek IP tersebut **setiap menit**:

- Di **Monitoring Client**, pelanggan ini bertanda **Dedicated** dan **Prioritas tinggi**, dengan IP, latensi, dan packet loss. Filter **Jenis → Dedicated (IP)** untuk melihat semuanya; kartu **Dedicated Down** menghitung yang sedang down.
- **Down** = IP tidak merespons 3 menit atau lebih. Di bawah itu tampil *Baru terputus*.
- Tidak ada notifikasi Telegram/WhatsApp per pelanggan. Aplikasi teknisi membaca tanda `priority: high` dari API monitoring dan menjadikannya tiket prioritas tinggi.
- Pelanggan dedicated/mitra yang disuspend, putus, atau diarsipkan tidak dipantau.
- Kosongkan alamat IP lalu simpan untuk berhenti memantau.

## Memetakan pelanggan ke PPPoE

Di **Jaringan → Pemetaan PPPoE**, hubungkan setiap layanan dengan **router dan username PPPoE**-nya. Setelah dipetakan:

- status online / offline pelanggan terlihat di Billing;
- suspend dan restore dijalankan langsung ke router.

Gunakan filter **Secret hilang** untuk menemukan layanan yang akun PPPoE-nya tidak ada lagi di router.

Filter dan halaman daftar tidak hilang setelah memetakan. Contoh: pilih Jaringan **Belum dipetakan** dan Router tertentu, klik **Petakan**, lalu simpan. Anda kembali ke daftar dengan filter yang sama, dan layanan yang baru dipetakan sudah keluar dari daftar, jadi bisa langsung lanjut ke layanan berikutnya. Tombol **Kembali** dan halaman **Atur IP** (dedicated/mitra) juga membawa filter itu.

Tombol **Simpan & petakan berikutnya** di halaman Petakan menyimpan, lalu langsung membuka layanan berikutnya pada filter yang sama (tanpa filter Jaringan: layanan berikutnya yang belum dipetakan). Bila sudah habis, Anda kembali ke daftar.

### Saran pasangan otomatis (migrasi awal)

Untuk memetakan banyak pelanggan sekaligus, buka **Pemetaan PPPoE → Saran pasangan otomatis**. Billing mencocokkan layanan yang belum dipetakan dengan secret yang belum dipakai (dari sinkron terakhir tiap router) berdasarkan **kemiripan nama**, jadi nama secret tidak perlu sama persis. Contoh yang tetap ketemu: `budi.santoso-dlm`, `budisantoso2`, `santoso_budi`, `bu_siti_aminah`, `m.rizky` (untuk Muhammad Rizki). Nama, alias, dan nama usaha pelanggan ikut dicocokkan, begitu juga kode pelanggan / nomor layanan bila tertulis di nama secret.

- Kolom **Kemiripan** menunjukkan skor 0–100% dan alasannya (kode cocok, nama sama, kata nama cocok, ejaan mirip, nama termuat).
- Pasangan ≥ 85% yang tidak **ambigu** sudah dicentang. Yang lain periksa dulu. *Ambigu* berarti ada secret lain dengan skor hampir sama; pilih yang benar dari daftar secret di baris itu.
- Hanya nama depan yang sama (mis. secret `budi` untuk Budi Santoso) tidak dianggap yakin, jadi tidak dicentang otomatis.
- Klik **Petakan yang dicentang** (maksimal 100 sekali simpan). Setiap secret tetap dicek ke router seperti pemetaan biasa; yang gagal (secret sudah tidak ada, dipakai layanan lain) dilaporkan dan dilewati.
- Tidak ada yang dipetakan tanpa dicentang admin. Catatan pemetaan menandai bahwa pasangan berasal dari saran.

Bila sebuah secret tidak muncul, jalankan **Sinkron** router dulu atau turunkan **Kemiripan minimal**.

## Suspend & restore: bagaimana prosesnya

1. Admin memilih pelanggan di **Review Suspend** (atau **Review Restore**).
2. Terbentuk **tindakan jaringan**. Bila pengaju tidak punya hak menyetujui, tindakan menunggu persetujuan.
3. Sistem mengubah profil PPPoE pelanggan di router (ke profil isolir, misalnya `expired`, atau kembali ke profil normal), lalu **memastikan** perubahan itu benar-benar terjadi.
4. Baru setelah terverifikasi, status layanan di Billing berubah.

Pantau semuanya di **Jaringan → Tindakan Jaringan** (live, setiap 10 detik). Status berjalan dari *menunggu* → *disetujui* → *berjalan* → **berhasil** atau **gagal**. Tindakan yang gagal karena router tidak terjangkau akan **dicoba ulang otomatis**. Bisa juga dicoba ulang manual lewat tombol **Ulangi** di halaman detailnya.

## Ubah paket pelanggan

Billing **tidak** mengubah profil kecepatan PPPoE di router saat pelanggan ganti paket. Setelah admin mengubah paket, sesuaikan profilnya di router secara manual.

Untuk pelanggan dedicated, **Ubah Paket** meminta harga pokok kesepakatan baru dan bandwidth baru. Total tagihan (pokok + biaya admin + BHP USO) dihitung otomatis; riwayat bandwidth dan harga tampil di kolom Riwayat Ubah Paket. Bandwidth mitra reseller diubah di **Mitra Reseller → Ubah Tarif**. Limit bandwidth di perangkat tetap diubah manual.

## Menambah router baru

Menu **Jaringan → Router MikroTik → Tambah Router** (butuh hak kelola router). Isi alamat, port API, user, dan password. Password disimpan terenkripsi. Isi juga **profil isolir**. Setelah disimpan, klik **Tes Koneksi** di halaman router sebelum dipakai.

Billing memakai satu koneksi API yang tetap terbuka untuk memantau router, jadi di log MikroTik hanya muncul sekitar satu baris *logged in via api* per jam, ditambah saat suspend/restore, Tes Koneksi, atau Cek sekarang.
