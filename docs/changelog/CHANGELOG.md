# Changelog

Disusun 29 Nov 2026 dari **git log** (10 commit) dan **isi working tree** (sekitar 255 file berubah atau belum dilacak, belum di-commit). Tanggal fitur yang belum di-commit diambil dari nama migration dan catatan keputusan di [../DECISIONS.md](../DECISIONS.md), bukan dari commit.

Changelog lama dari tahap awal (`v0.1.0-dev`, `v0.2.0-dev`, dan seterusnya, isinya komponen UI) disimpan di [../archive/CHANGELOG-awal.md](../archive/CHANGELOG-awal.md).

Status:

- **Rilis**: ada di commit.
- **Selesai (belum di-commit)**: ada di working tree dan test lulus (411 test, 29 Nov 2026), tetapi belum di-commit atau di-deploy.
- **Uji coba**: sedang dicoba pengguna. Perilakunya masih bisa berubah.
- **Belum dikerjakan / rencana**: belum ada kodenya.

---

## Rilis (sudah di-commit)

| Versi | Commit | Tanggal | Isi |
|---|---|---|---|
| v0.0.1 | `dd2714f` | 2026-07-27 | Instalasi Laravel |
| v0.0.2 | `783249f` | 2026-07-27 | Instal Breeze |
| v0.0.3 | `adea247` | 2026-07-27 | Autentikasi (login lewat Gudang) |
| v0.0.4 | `72519ea` | 2026-11-24 | Phase 1–6: master data (customer, katalog, paket), layanan & koneksi, periode & tagihan, pembayaran manual, laporan, API v1 |
| v0.0.5 | `cc2623d` | 2026-11-24 | Phase 7 Billing Automation: generate idempoten, mode `global`/`per_service`, scheduler `billing:generate-monthly`, overdue dihitung |
| v0.0.6 | `a560105` | 2026-11-24 | Phase 8 Notifikasi: antrian `notification_logs`, WhatsApp (Fonnte), Telegram admin; perbaikan layanan & laporan |
| v0.0.7 | `86d963b` | 2026-11-25 | Phase 10 Hak Akses & Audit: spatie permission, role superadmin/admin/operator, `audit_logs` append-only; pembaruan dependensi keamanan |
| v0.0.8 | `dea3260` | 2026-11-25 | Pembayaran online Duitku, perbaikan kinerja (index, agregasi di DB), UI katalog/paket |
| v0.0.9 | `7df3f69` | 2026-11-25 | Foto profil dari Gudang, halaman profil Sneat |
| – | `7a2bb32` | 2026-11-25 | Hapus file kosong `S` yang tidak sengaja ter-commit |

Phase 9 (keuangan & admin: rekonsiliasi, pengeluaran) **dilewati** atas keputusan pemilik. Rekonsiliasi pembayaran kemudian dibuat di revisi pembayaran (lihat di bawah). Modul pengeluaran belum ada.

## Selesai, belum di-commit

Urutan mengikuti tanggal migration.

| Tanggal | Fitur | Dokumen |
|---|---|---|
| 26 Nov | **Phase 11 MikroTik/PPPoE**: router, pemetaan secret, suspend/restore dengan persetujuan & verifikasi, antrian `network`, health/sync | OPERATIONS.md, DECISIONS.md |
| 27 Nov | **Keuangan**: prorata, deposit/saldo, kompensasi, target penagihan, kebijakan tagihan awal, isi saldo via Duitku | [modules/BUSINESS-LOGIC.md](../modules/BUSINESS-LOGIC.md) |
| 28 Nov | 1 customer = 1 layanan, ubah paket (upgrade prorata, downgrade terjadwal), bayar di awal/akhir, refund putus layanan; identitas customer wajib | DECISIONS.md |
| 29 Nov | **Phase 12 Portal pelanggan**: akun (undangan/aktivasi), bayar online mandiri, permintaan ubah data | OPERATIONS.md, API.md 11b |
| 30 Nov | NIK, no. HP & NPWP unik; import customer dari Excel | DECISIONS.md |
| 1 Des | **Phase 13 Landing page** (modul `landing/`) + permission `landing.*` | [LANDING.md](../LANDING.md) |
| 2 Des | **Penagihan kolektif**: petugas & tim, PIC desa, penugasan darurat 1 periode, kunjungan, kwitansi & cetak ulang, pengesahan setoran, target petugas, riwayat siapa suspend/putus/aktif, Select2 | [COLLECTION.md](../COLLECTION.md) |
| 5 Des (29 Nov) | **Saldo awal / migrasi piutang**: impor tunggakan lama per bulan, bayar sebagian, bayar di muka dari Excel; pratinjau, total kontrol, batal batch; penjaga agar tagihan `opening` tidak dihitung ulang; filter jenis tagihan | [modules/OPENING-BALANCE.md](../modules/OPENING-BALANCE.md) |
| 30 Nov | **Kasir loket tunai & kwitansi 58mm**: peran baru `kasir` (layar Kasir: cari pelanggan, pilih tagihan, uang diterima, kembalian/deposit, simpan & cetak kwitansi KWK 58mm; Laporan Kas harian sendiri). Admin: laporan kas semua kasir & tanggal, cetak kwitansi 58mm untuk pembayaran dari halaman tagihan / Laporan Pembayaran | [DECISIONS.md](../DECISIONS.md), [user-guide/11-loket-kasir.md](../user-guide/11-loket-kasir.md) |
| 3 Des | **Page Expired tidak berulang**: formulir yang kedaluwarsa dialihkan ke login (sesi habis) atau kembali ke formulir dengan isian dipertahankan; Refresh tidak lagi memunculkan 419 | [DECISIONS.md](../DECISIONS.md) |
| 30 Nov | **Batas cetak ulang kwitansi**: kasir, kolektif (web & App Offline), dan petugas maksimal 3x cetak ulang di hari transaksi; di luar itu minta persetujuan admin (Kasir → Izin Cetak Ulang, badge live); hak baru `receipts.reprint`; mode lihat tidak bisa dicetak; tombol kwitansi 58mm di Daftar Billing & Pembayaran Online | [DECISIONS.md](../DECISIONS.md), [user-guide/11-loket-kasir.md](../user-guide/11-loket-kasir.md) |
| 30 Nov | **Notification Center**: lonceng di header (badge belum dibaca, 8 terbaru, ringkasan approval menunggu), halaman Pusat Notifikasi (`/pusat-notifikasi`) dengan tab, filter server-side & pagination, tandai dibaca/arsip; approval dari setoran kolektif, konflik sinkron, cetak ulang kwitansi, jaringan, kompensasi, portal; kabar keputusan ke pengaju; tabel `user_notifications`; event setelah commit; polling tanpa WebSocket | [NOTIFICATION_CENTER.md](../NOTIFICATION_CENTER.md), [user-guide/12-notifikasi.md](../user-guide/12-notifikasi.md) |
| 3 Des | **Diskusi & Pesan**: komentar dengan `@mention` di tagihan, pembayaran, setoran, penugasan, dan kunjungan kolektif (hanya user yang berhak melihat datanya; notifikasi Mention/Diskusi); chat privat 1-on-1 antar user (ikon Pesan di header, badge belum dibaca, tanda dibaca, polling); tabel `comments`, `comment_mentions`, `chat_conversations`, `chat_messages` | [NOTIFICATION_CENTER.md](../NOTIFICATION_CENTER.md) bagian 13–14, [user-guide/12-notifikasi.md](../user-guide/12-notifikasi.md) |
| 3 Des | **Gambar di chat privat**: kirim foto (tombol gambar / tempel), dikompres di browser dan server menjadi maks. 250 KB (WebP, EXIF dibuang), disimpan privat dan hanya bisa dibuka dua peserta | [NOTIFICATION_CENTER.md](../NOTIFICATION_CENTER.md) bagian 14 |
| 3 Des | **Status online & keamanan chat**: status Online / terakhir aktif di profil chat (`users.last_seen_at`); isi chat dan gambar dienkripsi di database/disk; halaman chat tidak di-cache browser; user nonaktif tidak bisa membuka chat | [NOTIFICATION_CENTER.md](../NOTIFICATION_CENTER.md) bagian 14a–14b |
| 3 Des | **Chat: balas, bahas data, pesan suara**: balas pesan dengan kutipan; tombol "Bahas via chat" menautkan tagihan/pembayaran/setoran/penugasan/kunjungan ke pesan (hanya terlihat bagi yang berhak); pesan suara terkompres (Opus 16 kbps, ±105 KB/menit, maks. 5 menit) dan terenkripsi | [NOTIFICATION_CENTER.md](../NOTIFICATION_CENTER.md) bagian 14c |
| 3 Des | **Keterangan tagihan belum dibayar di kwitansi**: kwitansi kasir, admin, kolektif (web) dan App Offline mencantumkan tagihan pelanggan yang masih belum dibayar (per waktu cetak; setoran kolektif yang menunggu persetujuan tidak dihitung tunggakan) | [../DECISIONS.md](../DECISIONS.md) |
| 4 Des | **No. HP pelanggan boleh kosong & boleh sama**: validasi form/API/impor tidak lagi wajib & unik, indeks unik `customers.phone` dihapus | [../DECISIONS.md](../DECISIONS.md) |
| 3 Des | **Rating pelanggan semu 1–10**: tabel `customer_ratings` (skor, tingkat prioritas, kandidat undian, rincian komponen, versi rumus) dihitung harian 04:00 WIB oleh `customers:rate` dari ketepatan bayar, tunggakan, lama langganan, nilai paket, riwayat suspend, janji bayar, dan bayar mandiri; pelanggan terarsip tidak dinilai; API v1 baca-saja `customer-ratings` (daftar prioritas untuk web teknisi, kandidat undian, rating per pelanggan); permission baru `customer-ratings.view` (admin, operator); tanpa UI admin dan tidak mengubah tagihan | [modules/CUSTOMER-RATING.md](../modules/CUSTOMER-RATING.md), [../DECISIONS.md](../DECISIONS.md) |
| 30 Nov | **Kesehatan Server** (superadmin, Sistem → Kesehatan Server): ekstensi PHP yang kurang beserta cara pasang, php.ini, konfigurasi Laravel, scheduler hidup/mati, antrian, integrasi | [user-guide/09-superadmin.md](../user-guide/09-superadmin.md) |
| 30 Nov | **Nama alias pelanggan**: kolom `customers.alias` untuk nama yang dikenal di lapangan (nama KTP tetap di `name`); ikut dicari di semua daftar, tampil "Nama KTP (alias)" di admin/invoice/kwitansi dan alias sebagai nama utama di daftar petugas, App Offline, dan Rekap Bayar; isi massal dari Excel (Customer → Isi Nama Alias); placeholder WhatsApp `{alias}` | [DECISIONS.md](../DECISIONS.md) |
| 30 Nov | **Rekap Bayar Tahunan** (`/billings/payment-matrix`): pelanggan × bulan seperti rekap manual, per desa/paket; kosong = belum lunas, sebagian, dari deposit ("lunas"), kompensasi, lewat jatuh tempo; cetak landscape & unduh Excel; petugas kolektif hanya melihat pelanggan tugasnya | [user-guide/03-admin.md](../user-guide/03-admin.md) |
| 30 Nov | **Filter otomatis & periode dashboard**: semua filter tanpa tombol Cari (berubah langsung, ketikan menunggu jeda 450 ms, hanya isi halaman yang diganti); dashboard otomatis memilih periode bulan ini, atau periode terdekat, atau membuat periode bulan ini (draft) bila belum ada periode | [ARCHITECTURE.md](../ARCHITECTURE.md) bagian 10 |
| 29 Nov | **Logout otomatis saat tidak aktif**: setelah 10 menit tanpa gerak mouse/keyboard/sentuh (atur `SESSION_IDLE_TIMEOUT`), dengan peringatan hitung mundur 1 menit sebelumnya; berlaku di semua tab; server ikut menegakkan bila browser tidak; event audit `auth.idle_logout` | [ARCHITECTURE.md](../ARCHITECTURE.md) bagian 4, [user-guide/01-mulai.md](../user-guide/01-mulai.md) |
| 29 Nov | **Tampilan dinamis & panduan pengguna**: dashboard utama dan jaringan live (grafik 14 hari, kartu router, Cek sekarang), 5 halaman live lain, badge menu + toast, waktu relatif, spinner submit; panduan pengguna per peran di `/panduan` | [ARCHITECTURE.md](../ARCHITECTURE.md) bagian 10, [user-guide/](../user-guide/README.md) |
| 5 Des | **Perbaikan status Online/Offline Pemetaan PPPoE**: saat dipetakan, sesi aktif (`/ppp/active`, = interface `<pppoe-NAMA>` running) langsung dibaca sehingga pelanggan yang tersambung tampil Online beserta IP & uptime, tidak lagi Offline sampai health check berikutnya; pencocokan nama sesi kini toleran huruf besar-kecil, spasi tepi, dan format `<pppoe-NAMA>` (ROS6 & ROS7); sync ikut mengisi waktu cek router; halaman & API pemetaan menandai status yang sudah >15 menit tidak dicek (`online_checked_at`, `online_status_stale`) | [../DECISIONS.md](../DECISIONS.md) |
| 6 Des | **Monitoring client jaringan**: halaman Jaringan → Monitoring Client (client down, baru terputus, tidak diketahui; dikelompokkan per router / per desa; live 30 detik; badge menu), riwayat gangguan `network_monitor_events`, notifikasi web + Telegram untuk router down/pulih dan dugaan gangguan massal per desa/router, Chat ID Telegram jaringan, `network:health` tiap 2 menit, API `GET /api/v1/network/monitoring/*` dan permission baru `network.monitoring.view`; suspend/isolir/terarsip tidak dihitung down | [../DECISIONS.md](../DECISIONS.md), [../API.md](../API.md), [../user-guide/07-jaringan.md](../user-guide/07-jaringan.md) |
| 6 Des | **Format kode pelanggan diatur admin**: Konfigurasi → Kode Pelanggan (prefix, pola dengan token `{PREFIX}` `{TAHUN}` `{TH}` `{BULAN}` `{NOMOR}`, jumlah digit, nomor awal, reset tahunan/bulanan) dengan pratinjau langsung; nomor urut aman di tabel `code_sequences`; kode lama tidak berubah | [../DECISIONS.md](../DECISIONS.md), [../configuration/CONFIGURATION.md](../configuration/CONFIGURATION.md) |
| 7 Des | **User nonaktif diblokir total**: login web & API ditolak dengan pesan "Akun Anda nonaktif" (token Gudang langsung dicabut), token & sesi yang masih terbuka langsung tidak berlaku, dan tidak ada notifikasi apa pun (Notification Center: tugas, approval, mention, jaringan) yang dikirim ke user nonaktif | [../DECISIONS.md](../DECISIONS.md) |
| 7 Des | **User nonaktif hilang dari pilihan**: tidak muncul lagi di kandidat/pilihan petugas kolektif (penugasan, PIC desa, target laporan), mention, chat, dan daftar Akses User (ada filter Status untuk melihatnya); tidak bisa ditunjuk, diberi tugas, atau diberi role baru. Filter riwayat (Audit Log, laporan kas, peta lokasi) tetap menampilkannya. Sekalian diperbaiki: daftar petugas di penugasan sempat kosong karena kolom status tidak ikut terbaca | [../DECISIONS.md](../DECISIONS.md) |
| 7 Des | **Logo perusahaan di landing**: logo yang diunggah di Konfigurasi kini tampil di navbar, favicon, dan gambar share landing (sebelumnya hanya logo berupa URL lengkap yang tampil). API `public/company` ikut mengirim URL lengkap | [../LANDING.md](../LANDING.md) |
| 7 Des | **Landing: tampilan baru & editor teks kaya**: situs publik dirapikan untuk mobile & desktop (hero dengan kartu paket unggulan, bar aksi bawah di mobile, kartu geser horizontal, statistik profil, logo cadangan, animasi muncul). Isi berita, deskripsi layanan & promo, dan informasi tambahan paket memakai editor **TinyMCE 7 self-hosted (GPL)** dengan unggah gambar (`landing/editor`); HTML disanitasi di server dengan **HTMLPurifier** saat simpan dan tampil (script/on*/`javascript:` dibuang). API publik menambah `body_html` / `description_html` / `extra_info_html`. Dependensi baru `ezyang/htmlpurifier` | [../LANDING.md](../LANDING.md) bagian 2 & 6a, [../DECISIONS.md](../DECISIONS.md) |
| 7 Des | **Landing: pratinjau & perbaikan tampilan**: tombol **Pratinjau** di form berita, layanan, promo, dan tampilan paket membuka simulasi halaman website dari isian yang belum disimpan (tab baru, mode HP 390 px, tidak menyimpan apa pun). Tombol slider tidak lagi tertutup strip keunggulan, alamat perusahaan tidak lagi menutupi foto profil (kolase + kartu alamat), galeri masonry, testimoni berinisial, URL gambar landing mengikuti host yang dibuka | [../LANDING.md](../LANDING.md) bagian 2 & 6b |
| 7 Des | **Landing: gambar sampul & berita lainnya**: gambar sampul halaman berita, layanan, dan promo tingginya dibatasi (maks. 440 px, gambar utuh tidak terpotong) dengan tombol **Perbesar** untuk melihat ukuran penuh; gambar promo di beranda tidak lagi memanjang mengikuti poster (tinggi tetap, poster utuh di atas latar blur, bisa diperbesar); gambar kartu layanan bisa diklik ke halaman detail; "Berita lainnya" menjadi daftar ringkas (thumbnail kecil di samping judul) dengan tautan Semua berita; tombol **Login Pelanggan** kini menaut ke `/portal/login` di host yang sedang dibuka (sebelumnya dari `APP_URL`, sehingga error bila situs dibuka lewat IP/port lain) | [../LANDING.md](../LANDING.md) bagian 2 |
| 8 Des | **Layanan dedicated & mitra (reseller)**: jenis layanan di katalog (`broadband`/`dedicated`/`mitra`); harga kesepakatan per pelanggan = harga pokok + komponen (biaya admin %, BHP USO %, komponen custom; tanpa PPN) dengan bandwidth per pelanggan; rincian tampil di form, detail tagihan & invoice (`billings.price_breakdown`); upgrade lewat Ubah Paket dengan harga/bandwidth baru dan riwayat sebelum/sesudah; dikecualikan dari Review Suspend & pemetaan PPPoE; **monitoring IP** (ping ICMP / TCP connect dari server, `network:ping-dedicated` tiap menit) dengan `priority: high` di API monitoring; **revenue share mitra**: cashback manual per pelanggan, dokumen terpisah dari invoice dibuat saat tagihan lunas, dicairkan admin sesuai tanggal cair (menu & API `revenue-shares`, permission `revenue-shares.view/manage`) | [DECISIONS.md](../DECISIONS.md), [API.md](../API.md), [BUSINESS-LOGIC.md](../modules/BUSINESS-LOGIC.md) |
| 8 Des | **Revisi mitra reseller: menu sendiri**: menu **Mitra Reseller** (Daftar Mitra, Revenue Share) dan API `/mitras` (permission `mitras.view/manage`); data mitra (nama, PIC, HP, alamat) diisi langsung tanpa memilih pelanggan SKYTAMA dan tidak tampil di menu Pelanggan (`customers.is_mitra`, kode `MTR00001`); satu layanan sistem "Mitra Reseller" untuk semua mitra, disembunyikan dari katalog, paket, daftar layanan & landing; tarif per mitra (biaya admin %, BHP USO %, komponen lain) dan **invoice bulanan dari harga pokok yang diisi tiap bulan** (penjualan mitra) dengan pratinjau rincian, ubah nominal selama belum dibayar; mitra tidak ikut generate/prorata/Review Suspend. Migration `2026_12_16_100000_add_mitra_reseller_menu` | [DECISIONS.md](../DECISIONS.md), [API.md](../API.md), [03-admin.md](../user-guide/03-admin.md) bagian 6c |
| 8 Des | **Akun mitra dari web gudang**: akun Gudang ber-role `mitra` tidak lagi ditawari role Billing (admin/operator) di Akses User, melainkan ditautkan ke mitra reseller (`customers.mitra_user_id`, pilih akun di form mitra, data terisi dari Gudang). Setelah login, akun mitra hanya melihat **Halaman Mitra** miliknya (`/akun-mitra`: tarif, bandwidth, status IP, invoice & cetak, cashback) dan API `GET /api/v1/mitra/me` | [DECISIONS.md](../DECISIONS.md), [API.md](../API.md), [03-admin.md](../user-guide/03-admin.md) bagian 6c |
| 8 Des | **Cashback mitra dihitung per invoice**: tidak lagi nominal tetap. Cashback = total invoice − (harga internet/Mbps × bandwidth + biaya admin + BHP USO). Harga per Mbps per mitra (bawaan Konfigurasi `mitra_price_per_mbps`); upgrade bandwidth dicatat dengan tanggal berlaku (riwayat bandwidth, prorata per hari); jam gangguan (SLA) diisi saat membuat invoice dengan saran dari monitoring IP. Perkiraan cashback tampil di form invoice; API preview/invoice mengembalikan rincian `cashback` | [DECISIONS.md](../DECISIONS.md), [API.md](../API.md), [03-admin.md](../user-guide/03-admin.md) bagian 6c |
| 3 Des | **Revisi otorisasi pembayaran**: pemisahan PIC vs admin, paket permission, info transfer bank, verifikasi, kelola info, rekonsiliasi, laporan pembayaran | [PAYMENTS.md](../PAYMENTS.md) |

Catatan: beberapa nama migration bertanggal **setelah** hari ini (1–4 Des 2026). Tanggal ini hanya urutan, bukan tanggal kerja. Jangan mengganti nama migration yang mungkin sudah dijalankan di server.

## Uji coba

| Fitur | Status | Catatan |
|---|---|---|
| Penagihan kolektif (web) | Uji coba pengguna di dev dengan data dummy (44 layanan, 66 tagihan) | Data dummy ditandai catatan "Dummy uji kolektif" di dev DB. **Jangan dibawa ke production.** |
| Aplikasi kolektif offline-first: PWA `/kolektif/app`, APK Android `mobile/kolektif` (Capacitor, cetak ESC/POS), API sinkron `collection/my/offline/*`, monitor sinkronisasi | Dibangun 4 Des (nama migration). Test server lulus (`OfflineSyncTest`, 19 test) | Belum ada test otomatis untuk sisi JavaScript/APK dan printer fisik. Butuh HTTPS. Lihat COLLECTION.md bagian 10–12. |
| Pembayaran online Duitku dan portal | Diuji dengan `Http::fake` | Tidak ada catatan uji dengan kredensial sandbox dan callback sungguhan. |
| MikroTik | Diuji dengan klien palsu | Router produksi campuran RouterOS 6/7. Uji ke router sungguhan belum tercatat di repo. |

## Belum dikerjakan / rencana

Sumber: [../ROADMAP.md](../ROADMAP.md) dan keputusan pemilik. ROADMAP.md sendiri belum diperbarui sejak Juli 2026.

- **Ticketing** (Phase 5 di ROADMAP): tiket gangguan, penugasan teknisi, SLA, rating.
- **Technician**: tugas harian, absensi, instalasi, pemakaian material. Belum ada role teknisi di Billing.
- **Keuangan & admin (Phase 9)**: pengeluaran/biaya operasional.
- **Frontend terpisah** (Vue) di atas API v1. Arah proyek API-first, Blade tetap dipakai.
- Laporan jaringan (OLT usage, distribusi paket/pelanggan) di ROADMAP Phase 6.
- Bank pengirim untuk deposit lewat transfer (saat ini hanya pembayaran tagihan yang menyimpannya).
- Kebijakan tagihan awal `full_next` disembunyikan, bukan dihapus. Bisa diaktifkan lagi.
