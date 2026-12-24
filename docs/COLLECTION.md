# Penagihan Kolektif (Collection Management)

Fitur ini dipakai untuk:

- menunjuk petugas penagihan dari user yang sudah ada (termasuk tim Gudang),
- membagi pelanggan per individu atau per desa untuk setiap periode Billing,
- mencatat hasil kunjungan dan setoran petugas,
- mengesahkan setoran menjadi pembayaran,
- mengukur pencapaian target per petugas, tim, dan desa.

Menu sidebar ada di grup **Penagihan Kolektif**: Tugas Saya, Penugasan, PIC Desa, Petugas & Tim, Pengesahan Setoran, dan Laporan & Target.

## 1. Keputusan yang dipakai

Keputusan ini dibuat oleh user pada 2026-11-27.

| Topik | Keputusan |
|---|---|
| Uang yang diterima petugas | Dicatat sebagai **setoran** berstatus *pending*. Admin/Finance yang **mengesahkan**, lalu Payment dibuat lewat `PaymentService::record()` yang sudah ada. Billing baru bisa lunas setelah disahkan. |
| Atribusi pencapaian | **Hanya pembayaran lewat petugas**, yaitu setoran yang sudah disahkan. Transfer ke kantor, Duitku, dan alokasi deposit tetap mengurangi outstanding, tetapi ditampilkan terpisah sebagai "dibayar lewat jalur lain". |
| Cakupan daftar periode | Billing periode itu **ditambah tunggakan** periode sebelumnya yang belum lunas |
| Role | Role sistem baru **`kolektif`** |

## 2. Hasil audit

- **Siapa yang boleh jadi petugas:** hanya user yang **tidak** bisa mencatat pembayaran langsung. Admin, operator, superadmin, dan role lain yang punya `payments.create` ditolak, karena mereka menangani pembayaran tanpa persetujuan siapa pun. Aturan ada di `CollectorService::ineligibleReason()`. Petugas yang kemudian diberi role admin/operator ditandai merah di halaman Petugas & Tim dan tidak bisa menerima tugas baru.
- **User:** petugas memakai tabel `users` yang sudah ada (salinan user Gudang). User Gudang harus **pernah login ke Billing sekali** agar muncul di daftar calon petugas. Tidak ada akun atau tabel user baru.
- **Role:** sebelumnya belum ada role kolektif. Role sistem `kolektif` ditambahkan. Saat ditunjuk, petugas yang belum punya akses tugas otomatis mendapat role ini. Role lain user tidak diubah.
- **Desa:** tidak ada model Village. Desa adalah teks bebas di `customers.village`. Pencocokan memakai **kunci normalisasi** (spasi dirapikan dan huruf kecil), jadi "Kalikatir" sama dengan "  KALIKATIR ". Ejaan yang benar-benar berbeda, seperti "kalikatir cihuy", tetap dianggap desa lain. Customer tanpa desa hanya bisa ditugaskan per individu.
- **Outstanding:** memakai `Billing::outstandingAmount()`, yaitu total dikurangi semua pembayaran, termasuk pembayaran parsial dan deposit yang sudah dialokasikan. Billing yang dibatalkan tidak dihitung.
- **Pembayaran:** Billing belum punya mekanisme approval, jadi approval ada di level setoran kolektif. Pembayaran lain (kasir, Duitku, deposit) tidak berubah.

## 3. Database

Semua tabel baru. Tidak ada tabel Billing yang diubah.

| Tabel | Isi |
|---|---|
| `collection_teams` | Tim / kelompok penagihan |
| `collection_collectors` | Petugas: `user_id` (unik), tim, aktif/nonaktif, tanggal aktif & nonaktif. Baris tidak pernah dihapus. |
| `collection_village_pics` | PIC desa: `village_key`, petugas, `started_at`/`ended_at`. Saat PIC diganti, baris lama ditutup dan baris baru dibuat. |
| `collection_assignments` | Penugasan customer per periode: petugas (null = belum ada), sumber `individual`/`village`/`unassigned`, snapshot desa dan tim, **`responsibility_amount`** (snapshot outstanding), status kunjungan terakhir, `assigned_at`/`ended_at`/`end_reason` |
| `collection_assignment_billings` | Billing yang tercakup beserta `outstanding_snapshot` |
| `collection_visits` | Hasil kunjungan: status, catatan, alasan, janji bayar |
| `collection_receipts` | Setoran: nominal, billing, tanggal terima, metode, referensi, foto bukti (disk privat), status `pending`/`approved`/`rejected`/`cancelled` (disahkan lalu dibatalkan karena salah catat, tidak dihitung), `payment_id` (unik) |
| `collection_collector_targets` | Target per petugas (`user_id`) atau tim (`team_id`) per periode. `is_custom=false` adalah snapshot saat daftar dibuat. |

## 4. Aturan penugasan

Kode: `App\Services\Collection\AssignmentService`.

- **PIC desa adalah pemilik tetap.** Saat PIC ditetapkan, semua pelanggan desa itu yang punya kewajiban di **periode berjalan** (periode terbaru yang sudah punya tagihan) langsung menjadi tanggung jawab PIC, tanpa perlu klik "Buat Daftar". Penugasan aktif yang bersumber dari desa ikut pindah. Untuk PIC lama, jalankan `AssignmentService::syncVillagePics()` (sudah dijalankan sekali di DB dev pada 2026-11-27).
- **Penugasan darurat** (sumber `individual`): penugasan ke petugas selain PIC, misalnya saat PIC sakit. Aturannya:
  - **Hanya berlaku untuk periode itu.** Daftar periode berikutnya otomatis kembali ke PIC desa.
  - Saat PIC diganti, penugasan darurat yang sedang berjalan tidak ikut diambil alih.
  - Menugaskan ke PIC desa itu sendiri, atau memakai tombol "Kembalikan ke PIC desa", mengembalikan sumbernya menjadi PIC desa.
  - Pelanggan tanpa desa atau tanpa PIC juga ditugaskan lewat form ini, dan harus ditugaskan ulang setiap periode.
- **Membuat daftar periode** (tombol "Buat / Lengkapi Daftar"): setiap customer yang punya billing belum lunas di cakupan periode dan belum ada di daftar diberi penugasan ke PIC desanya. Jika desanya belum punya PIC, customer masuk daftar "Belum ada petugas".
- **Satu penugasan aktif per customer per periode.** Customer dikunci (`lockForUpdate`) agar dua admin tidak bisa membuat dua PIC aktif bersamaan.
- **Pindah petugas / ganti PIC:** baris lama ditutup (`reassigned` / `village_pic_changed`) dan baris baru dibuat dengan snapshot outstanding saat itu. Riwayat tidak dihapus.
- **Periode berikutnya:** penugasan aktif periode lama ditutup (`next_period`), karena tunggakannya ikut ke daftar baru. Dengan begitu satu billing tidak ditagih di dua tugas.
- **Lunas:** customer dengan outstanding 0 tidak tampil di tugas aktif petugas. Datanya tetap ada untuk laporan.
- **Mengeluarkan dari daftar** (`excluded`) wajib disertai alasan. Customer yang dikeluarkan tidak ditambahkan lagi saat daftar dilengkapi.
- Petugas tidak bisa dinonaktifkan selama masih memegang penugasan aktif atau PIC desa.

## 5. Laporan penagihan dan kwitansi

Kode: `App\Services\Collection\FieldService::report()`.

Petugas mengisi satu form singkat di halaman tugas, diawali pertanyaan **"Apakah pelanggan membayar?"**.

**Pilihan Bayar** (butuh izin `collection.receive-payment`)

- Nominal otomatis terisi sebesar sisa tagihan yang belum disetor.
- **Lunas** (nominal = sisa): kunjungan otomatis tercatat "Berhasil ditagih" dengan catatan *"Sudah dikunjungi dan bayar lunas."*
- **Sebagian** (nominal < sisa): form menampilkan kekurangannya, lalu **alasan wajib diisi**. Janji pelunasan boleh diisi. Kunjungan tercatat "Membayar sebagian".
- Nominal dibagi ke **tagihan tertua lebih dulu**, dengan satu setoran *pending* per tagihan. Total setoran tidak boleh melebihi sisa tagihan dikurangi setoran yang masih *pending*.
- Tanggal terima, metode (Tunai / Transfer / QRIS), dan foto bukti (opsional) bisa diisi. **Nomor referensi tidak lagi diminta**, karena kwitansi dibuat sistem.
- Setelah disimpan, petugas langsung diarahkan ke **kwitansi** untuk dicetak atau diperlihatkan ke pelanggan.

**Pilihan Tidak bayar** (butuh izin `collection.visit`)

- Petugas memilih satu keterangan: Pelanggan tidak berada di tempat, Belum bisa membayar, Meminta perpanjangan waktu, Perlu tindak lanjut admin, atau Sudah dikunjungi (lainnya).
- Alasan wajib untuk "Belum bisa membayar", "Meminta perpanjangan", dan "Perlu tindak lanjut admin". Janji bayar boleh diisi.

**Status kunjungan tidak pernah mengubah billing atau layanan.**

**Kwitansi** (`GET /kolektif/kwitansi/{visit}`)

- Nomor kwitansi berformat `KW-YYYYMMDD-000123` (disimpan di `collection_visits.receipt_number`).
- Isinya: profil perusahaan dari Konfigurasi Billing, nama pelanggan, rincian per tagihan, total, terbilang, status LUNAS / PEMBAYARAN SEBAGIAN, dan **"Diterima oleh: (nama petugas), Petugas Kolektif"** beserta tempat tanda tangan.
- Ukurannya pas untuk printer thermal maupun kertas biasa.
- Kwitansi hanya bisa dibuka oleh petugas pemiliknya atau admin/finance.
- Saat setoran disahkan, nomor kwitansi menjadi `reference_number` pada Payment, sehingga bisa dilacak dari pembayaran.
- **Cetak ulang:** di halaman **Riwayat** petugas (bagian Kwitansi) dan di riwayat setoran halaman tugas ada tombol **Cetak ulang**, untuk kwitansi yang gagal tercetak atau salinan untuk pelanggan. Kwitansi cetak ulang diberi label *"CETAK ULANG ke-N · tanggal jam · nama"*, dan setiap cetak ulang tercatat di audit (`collection.kwitansi_reprinted`). Hanya petugas pemilik atau admin/finance yang bisa mencetak ulang.

**Pengesahan** (`collection.approve-payment`)

- Baris setoran dikunci, lalu `PaymentService::record()` dipanggil.
- Setoran tidak bisa disahkan dua kali, dan petugas tidak bisa mengesahkan setorannya sendiri.
- Jika billing sudah lunas lewat jalur lain, pengesahan ditolak dan setoran harus ditolak dengan alasan.

## 6. Pencapaian dan target

Kode: `App\Services\Collection\CollectionPerformanceService`.

**Rumus**

```
Pencapaian (%) = setoran petugas yang disahkan pada penugasannya
                 ÷ tanggung jawab (snapshot outstanding saat ditugaskan) × 100
```

**Aturan perhitungan**

- Pembayaran parsial dihitung sesuai nominal setoran yang disahkan.
- Pembayaran sebelum penugasan tidak dihitung, karena sudah mengurangi snapshot.
- Billing yang dibatalkan dikeluarkan dari tanggung jawab.
- Satu setoran hanya milik satu penugasan, jadi tidak ada yang terhitung dua kali.
- Penugasan yang ditutup karena pindah petugas menyimpan angkanya sendiri. Pencapaian petugas lama tidak berubah surut.
- **Total tim, desa, dan seluruh kolektif** menghitung tanggung jawab setiap customer **sekali per periode** (snapshot penugasan pertamanya), supaya perpindahan petugas tidak menggandakan nominal.

**Urutan target yang dipakai**

1. Target khusus petugas.
2. Target khusus tim.
3. Snapshot target petugas.
4. Snapshot target tim.
5. Target umum perusahaan periode itu (`CollectionTargetService::targetsFor`, default 95% / 100%).

Snapshot dibuat saat daftar periode dibuat, sehingga perubahan target umum di kemudian hari tidak mengubah laporan lama. **Mengatur target kolektif tidak mengubah target perusahaan** (`collection_targets` dan konfigurasi `collection_target_1/2`).

Laporan Perusahaan (menu Target Penagihan) tetap memakai aturannya sendiri, di mana deposit dihitung saat diterima. Karena itu angkanya memang berbeda dengan laporan kolektif.

## 7. Permission

Permission kolektif dibagi menjadi grup **Petugas Kolektif (tugas sendiri)** dan **Administrasi Penagihan Kolektif**. Pengesahan setoran (`collection.approve-payment`) ada di grup **Pembayaran & Pengesahan**.

Aturan relasi (ketergantungan, larangan menggabungkan permission petugas dengan hak pembayaran/pengesahan) dan paket permission dijelaskan di [PAYMENTS.md](PAYMENTS.md) bagian 2–3.

- Hanya petugas aktif (terdaftar di Petugas & Tim) yang melihat **Tugas Saya**. Admin dan superadmin tidak, walaupun punya permission.
- Isolasi data dicek di backend: `collector_user_id` harus sama dengan user yang login, jika tidak hasilnya 403.

## 8. Audit trail

Modul audit: **Penagihan Kolektif**. Yang dicatat:

- Penunjukan, perubahan, dan penonaktifan petugas, termasuk role yang diberikan.
- Tim.
- Pembuatan daftar periode.
- Setiap penugasan, beserta admin pemberi tugas dan nominal tanggung jawab.
- Penutupan penugasan (pindah, PIC diganti, dikeluarkan).
- PIC desa.
- Kunjungan.
- Setoran, pengesahan, dan penolakan.
- Pembayaran (`payment.recorded` dari PaymentService).
- Target khusus.

## 9. API

Prefix `/api/v1/collection`. Autentikasi memakai Bearer token Gudang. Endpoint `my/*` membutuhkan user login, bukan API key. Detail lengkap ada di [ROUTES.md](ROUTES.md).

| Endpoint | Fungsi |
|---|---|
| `GET my/summary?billing_period_id=` | Ringkasan dan target petugas |
| `GET my/tasks?village=&include_paid=` | Tugas aktif milik sendiri |
| `GET my/tasks/{id}` | Detail tugas: billing dan setoran |
| `POST my/tasks/{id}/report` | **Laporan cepat** (dipakai form web). `outcome` = `paid` (`amount`, `received_at`, `payment_method`, `reason` wajib bila sebagian, `proof`) atau `not_paid` (`status`, `reason`, `promised_date`), plus `notes`. Respons: status kunjungan, `receipt_number`, `kwitansi_url`. |
| `POST my/tasks/{id}/visits` | `status`, `notes`, `reason`, `promised_date` |
| `POST my/tasks/{id}/receipts` | Setoran untuk satu tagihan tertentu (tanpa kwitansi). Multipart: `billing_id`, `amount`, `received_at`, `payment_method` (cash/transfer/qris), `notes`, `proof` (foto) |
| `GET assignments?billing_period_id=&collector_user_id=` | Daftar penugasan (admin). Isi `collector_user_id=none` untuk yang belum punya petugas. |
| `POST assignments` | `billing_period_id`, `customer_ids[]`, `collector_user_id`, `notes` |
| `POST periods/{id}/generate` | Membuat daftar periode |
| `GET villages` | Daftar desa |
| `POST villages/pic` | `villages[]`, `collector_user_id` |
| `GET receipts?status=` | Daftar setoran |
| `POST receipts/{id}/approve` | Mengesahkan setoran |
| `POST receipts/{id}/reject` | Menolak setoran (`review_note` wajib) |
| `GET report?billing_period_id=` | Laporan kolektif |

### API offline-first

| Endpoint | Fungsi |
|---|---|
| `GET my/offline/snapshot` | Data untuk bekerja offline: identitas petugas (tanpa token), izin, tugas aktif + pelanggan + billing (`outstanding`, `available` = outstanding − setoran pending), setoran & 5 kunjungan terakhir, ringkasan pencapaian, konflik milik petugas, opsi (metode, status tidak bayar, bank). Khusus petugas aktif. |
| `POST my/offline/sync` | Satu transaksi offline (multipart bila ada `proof`). Field = laporan cepat + `client_uuid` (UUID, kunci idempotency), `assignment_id`, `recorded_at` (waktu perangkat ISO-8601 **dengan offset zona waktu HP**, mis. `2026-11-29T01:40:00+07:00`; tanggal pencatatan dinilai menurut zona HP), `app_version`. **201** baru diproses, **200** kiriman ulang (`duplicate: true`, hasil pertama). `status` = `accepted` atau `conflict`. Data tidak valid → 422 (tidak disimpan). |
| `POST my/offline/items` | `uuids[]` (maks. 200) → status tiap transaksi (`accepted`, `conflict` + hasil pemeriksaan, atau `unknown`). |
| `POST my/offline/heartbeat` | Perangkat melaporkan `pending_count`, `failed_count`, `last_success_at`, `app_version`. |
| `GET sync/status` | Admin: status sinkronisasi per petugas. |
| `GET sync/conflicts?state=open\|resolved\|all&user_id=` | Admin: transaksi yang perlu diperiksa. |
| `POST sync/conflicts/{id}/resolve` | `resolution` (`handled`/`dismissed`) + `resolution_note` wajib. Tidak membuat setoran / pembayaran. |

PWA memakai endpoint yang sama lewat session web: `/kolektif/app/api/{snapshot,sync,items,heartbeat,session}` (cookie + CSRF), sehingga token Gudang tidak pernah disimpan di HP.

## 10. Offline-first (PWA petugas)

Dibuka di **`/kolektif/app`** (menu *App Offline* / tombol di *Tugas Saya*). Bisa dipasang di Android (Chrome → *Tambahkan ke layar utama*). Tidak ada app Android terpisah dan tidak ada build step.

### Syarat penting: HTTPS

Service worker hanya berjalan di **HTTPS** atau `localhost`/`127.0.0.1`. Lewat `http://<IP-LAN>:8081` app tetap bisa dibuka online dan menyimpan ke IndexedDB, tetapi **tidak bisa dibuka saat offline** (shell tidak ter-cache). Produksi wajib HTTPS. Untuk uji di HP pada jaringan lokal:

- Chrome Android → `chrome://flags/#unsafely-treat-insecure-origin-as-secure` → isi `http://<IP>:<port>` → Relaunch, **atau**
- USB debugging + `chrome://inspect` → *Port forwarding* `8082 → localhost:8082`, lalu buka `http://localhost:8082/kolektif/app` di HP.

### Komponen

| Berkas | Isi |
|---|---|
| `resources/views/collection/app/index.blade.php` | Shell app (mandiri, tanpa jQuery). |
| `resources/pwa/kolektif-sw.js` | Service worker (disajikan `GET /kolektif/app/sw.js`, header `Service-Worker-Allowed`). Shell: network-first (timeout 5 dtk) → cache; aset: cache-first berversi. Data API tidak di-cache SW. |
| `public/assets/js/kolektif/app.js` | App: IndexedDB, sync engine, tampilan. |
| `public/assets/vendor/libs/dexie/` | Dexie.js 4.4.7 (Apache-2.0, dari npm, tanpa build). |
| `app/Services/Collection/OfflineSyncService.php` | Snapshot, sync idempotent, deteksi konflik, heartbeat, status, pemeriksaan. |
| `app/Http/Controllers/Api/V1/CollectionSyncController.php` | Dipakai route API v1 **dan** route web PWA. |
| `app/Http/Controllers/Collection/OfflineAppController.php` | Shell, `sw.js`, manifest (sw.js & manifest tanpa login, tidak berisi data). |
| `app/Http/Controllers/Collection/SyncMonitorController.php` | Halaman admin `/kolektif/sinkronisasi`. |

Versi cache = jejak (mtime + ukuran) berkas app; mengubah berkas otomatis memasang service worker baru.

### Data lokal (IndexedDB `skytama-kolektif`)

| Store | Isi |
|---|---|
| `meta` | `currentUserId`, `snap:<user>` (unduhan terakhir tanpa daftar tugas), `sync:<user>` (terakhir sukses / error), `logoutPending` |
| `tasks` | Tugas aktif per user: pelanggan, billing + outstanding snapshot, setoran & kunjungan server |
| `queue` | Transaksi lokal: `uuid`, `userId`, `assignmentId`, `payload`, `recordedAt` (waktu HP), `status` (`pending` → `sending` → `synced`/`conflict`/`failed`), `attempts`, `nextAttemptAt`, `lastError`, `result` |
| `photos` | Foto bukti (dikompres ≤1600 px JPEG), dihapus setelah server mengonfirmasi |

Tidak ada password / token yang disimpan. `navigator.storage.persist()` diminta agar data tidak dibuang browser. Riwayat tersinkron dihapus otomatis setelah 14 hari.

### Tampilan

Dibuat ringkas untuk semua kalangan: kartu sinkronisasi (Menunggu / Gagal / Diperiksa / Terkirim, sinkron terakhir, tombol *Sinkronkan*), pencapaian satu baris, daftar tugas dengan sisa tagihan. Halaman pelanggan: sisa tagihan, tagihan, form laporan, riwayat server dilipat (*Riwayat*). Semua pesan (berhasil simpan, error validasi, hasil sinkron, sesi habis, mode tidak aman) memakai **notifikasi yang hilang sendiri** (4–10 detik sesuai panjang teks, ketuk untuk menutup, diantre agar tidak saling menimpa). Sesi habis juga ditandai lencana *Login ulang* di header.

### Alur

1. **Persiapan awal (online):** buka `/kolektif/app` sekali → SW memasang cache, app mengunduh snapshot.
2. **Offline:** daftar tugas, billing & outstanding snapshot, laporan bayar (lunas/sebagian, transfer + bank, foto) atau tidak bayar (tidak di tempat, belum bisa bayar, janji bayar, dst.), catatan, progres sementara. Setiap laporan disimpan di IndexedDB dengan UUID + waktu HP, status **Menunggu Sinkronisasi**. Sisa tagihan di HP = `available` snapshot − setoran lokal yang belum tercermin di server, jadi petugas tidak menagih dua kali.
3. **Sinkronisasi** terpicu saat: app dibuka, event `online`, app kembali tampil, interval 30 detik (bila ada antrean jatuh tempo / snapshot > 15 menit), tombol *Sinkronkan sekarang*. Tidak bergantung pada Background Sync API.
4. Antrean dikirim **satu per satu** (urut waktu catat). Item ditandai `sending` sebelum dikirim; bila app ditutup / koneksi putus, saat dibuka kembali `sending` → `pending` dan dikirim ulang. Server mengembalikan hasil pertama (`duplicate`), jadi tidak ada data ganda. Lokal hanya ditandai tersinkron setelah balasan server.
5. Gagal jaringan / 5xx / 409 / 429 → tetap `pending`, backoff eksponensial (5 dtk … 10 mnt); tombol manual mengabaikan backoff. 422 → `failed` (bisa *Coba lagi* atau *Hapus*). 401/419 → CSRF disegarkan; bila sesi habis muncul *Login ulang* dan antrean tetap aman. 403 → pesan ditampilkan, antrean tetap.
6. Setelah antrean: status konflik disegarkan (`items`), snapshot diunduh ulang, heartbeat dikirim.

### Aturan server

- Billing **tidak pernah** lunas karena catatan offline: transaksi diterima menjadi kunjungan + setoran **pending** lewat `FieldService::report()`; pengesahan admin/operator → `PaymentService::record()` seperti biasa.
- Server menghitung ulang: petugas aktif, `collector_user_id` cocok, penugasan masih aktif, izin, sisa tagihan terbaru (outstanding − setoran pending semua petugas, dengan lock).
- Tanggal diukur terhadap tanggal pencatatan di HP (transaksi kemarin tetap sah): `received_at` ≤ tanggal catat, `promised_date` ≥ tanggal catat. Jam HP > 10 menit lebih cepat dari server atau transaksi > 62 hari → 422. Selisih kecil dipotong ke waktu server.
- `collection_visits.client_uuid` unik + `collection_sync_items.client_uuid` unik → kiriman bersamaan dengan UUID sama juga tidak ganda. UUID milik petugas lain → 422.
- Kunjungan offline yang dicatat lebih awal tidak menimpa status kunjungan terakhir yang lebih baru.
- HP menganggap lunas tetapi sisa di server lebih besar → diterima sebagai bayar sebagian dengan alasan otomatis.

### Konflik → daftar pemeriksaan

Item konflik **tidak membuat kunjungan / setoran / pembayaran** dan tidak menimpa apa pun; payload + foto disimpan di `collection_sync_items`.

| Kode | Kapan |
|---|---|
| `collector_inactive` | Petugas dinonaktifkan saat HP masih menyimpan transaksi |
| `assignment_missing` | Penugasan tidak ada |
| `assignment_moved` | Pelanggan dipindah ke petugas lain / PIC desa diganti |
| `assignment_ended` | Penugasan ditutup (dikeluarkan) |
| `billing_settled` | Semua tagihan lunas / batal / sudah tersetor penuh |
| `amount_exceeds_outstanding` | Nominal melebihi sisa terbaru (mis. sudah dibayar sebagian lewat kanal lain) |
| `not_permitted` | Izin terima setoran / kunjungan dicabut |
| `invalid` | Aturan server lain menolak saat diproses |

Admin/Finance memeriksa di **`/kolektif/sinkronisasi`** (melihat: `collection.view` atau `collection.approve-payment`; menandai: `collection.approve-payment`): *Sudah ditangani* / *Diabaikan* + catatan wajib. Bila uang memang diterima, catat lewat jalur yang ada lalu tulis catatannya. Petugas melihat hasil pemeriksaan di antrean app. Halaman yang sama menampilkan status tiap petugas: unduhan terakhir, transaksi terakhir diterima, sinkron penuh terakhir, antrean & gagal (laporan HP), konflik terbuka, diterima hari ini. Daftar *Pengesahan Setoran* menandai setoran offline dengan waktu catat di HP.

### Mode Penyamaran / penyimpanan tidak permanen

Di mode Penyamaran (Incognito) semua data hilang saat tab ditutup. App tidak menebak "incognito"; penyimpanan dianggap **aman** hanya bila ada bukti positif:

- app dibuka sebagai **aplikasi terpasang** (`display-mode: standalone`; mode Penyamaran tidak bisa memasang/membuka app terpasang), atau
- browser memberi **penyimpanan permanen** (`navigator.storage.persisted()` = true; tidak pernah diberikan di Penyamaran).

Bila tidak aman:
- **Mencatat saat offline diblokir** (form menolak dengan petunjuk memasang app).
- Saat online, catatan tetap boleh disimpan tetapi langsung dikirim; muncul peringatan merah "jangan tutup halaman" dan browser menanyakan konfirmasi (`beforeunload`) bila tab ditutup saat masih ada transaksi belum terkirim.
- Kartu sinkronisasi menampilkan *Mode: Tab browser · penyimpanan TIDAK permanen*.
- Heartbeat melaporkan `display_mode` (`standalone`/`browser`) dan `storage_persisted`; halaman admin `/kolektif/sinkronisasi` memberi lencana **Aplikasi terpasang** / **Tab browser** / **Tab browser · penyimpanan tidak permanen** per petugas (kolom `collection_sync_states.display_mode`, `storage_persisted`).

Aturan kerja yang disarankan: petugas wajib memakai app terpasang (ikon di layar utama).

### Logout & ganti akun

- Menu *Keluar* di app: bila masih ada transaksi belum terkirim, logout diblokir; tersedia *Sinkronkan sekarang* atau centang konfirmasi untuk tetap keluar. Saat keluar, data tugas (data pelanggan) dan cache shell dihapus; **antrean yang belum terkirim tetap disimpan** (tersembunyi) dan terkirim setelah pemiliknya login lagi. Logout saat offline diselesaikan di server saat online berikutnya.
- Akun lain login di HP yang sama: data tugas akun lama dihapus, antrean akun lama disembunyikan (tidak pernah dikirim dengan sesi akun lain).
- Penyimpanan penuh: penyimpanan laporan dibatalkan utuh, form tetap terisi, muncul pesan *Penyimpanan HP penuh*; unduhan snapshot gagal tidak menghapus data lama.

### Database

- `collection_visits`: `client_uuid` (unik), `device_recorded_at`, `server_received_at`, `channel` (`web`/`offline`).
- `collection_receipts`: `device_recorded_at`.
- `collection_sync_items`: log setiap transaksi perangkat (payload, waktu HP & server, status, kode konflik, pemeriksaan).
- `collection_sync_states`: status sinkronisasi terakhir per petugas, termasuk `display_mode` & `storage_persisted` (migrasi `2026_12_04_110000`).

Audit: `collection.sync_accepted`, `collection.sync_conflict`, `collection.sync_duplicate`, `collection.sync_conflict_resolved` (+ audit kunjungan/setoran existing).

### APK Android (Skytama Kolektif)

Petugas disarankan memakai **APK** di `mobile/kolektif/` (Capacitor 7) — memakai `app.js` offline yang sama, ditambah login token (Keystore), data lokal terenkripsi AES-GCM, PIN/sidik jari, tolak root/emulator, blokir screenshot, dan **cetak kwitansi thermal Bluetooth 58mm** langsung dari app. Detail build, keamanan & distribusi: [mobile/kolektif/README.md](../mobile/kolektif/README.md).

Tambahan server untuk APK:
- `collection_visits.client_receipt_code` (unik): nomor kwitansi lapangan yang dicetak offline (`KS<id petugas>-<yymmdd>-<acak>`); diterima lewat field `client_receipt_code` saat sync (harus berprefiks id petugas pengirim), tampil di catatan setoran & kwitansi web. Migrasi `2026_12_04_120000`.
- Snapshot membawa `company` (nama, alamat, telepon untuk kop kwitansi) dan `offline_max_hours` (`COLLECTION_OFFLINE_MAX_HOURS`, bawaan 24): lewat batas ini tanpa sinkron, app menolak input baru.
- Heartbeat `display_mode` = `app` → lencana **APK** di `/kolektif/sinkronisasi`.

### Notifikasi penugasan ke HP petugas

Setiap aksi admin yang mengubah tugas petugas menulis **satu** notifikasi (bukan satu per pelanggan) ke Pusat Notifikasi petugas, yang juga tampil sebagai **notifikasi HP** di APK:

| Aksi admin | Penerima | Contoh judul |
|---|---|---|
| Tugaskan / pindahkan pelanggan | Petugas baru (`collection.assigned`, prioritas tinggi) | "Tugas baru: Agus" / "12 pelanggan baru ditugaskan" (+ nama pelanggan & catatan admin) |
| idem | Petugas lama (`collection.unassigned`) | "3 pelanggan dipindahkan dari tugas Anda" |
| Tetapkan PIC desa | PIC baru (`collection.village_pic`) & PIC lama (`collection.village_pic_ended`) | "Anda PIC desa Kalikatir" |
| Buat daftar penagihan periode | Tiap PIC yang mendapat pelanggan | "15 pelanggan ditugaskan (periode BP202612)" |
| Lepas petugas | Petugas itu (`collection.released`) | "Tugas kolektif Anda dilepas" |

Pengiriman ke HP **tanpa Firebase**: APK mengecek `GET /api/v1/mobile/notifications?after_id=` tiap ±15 menit lewat WorkManager (juga saat app tertutup; batas minimum Android) dan tiap menit saat app dibuka; notifikasi yang sudah tampil ditandai terbaca (`POST /api/v1/mobile/notifications/read`). Notifikasi tugas memicu sinkron otomatis agar tugas baru langsung terunduh. Di HP Xiaomi/MIUI, aktifkan **Autostart** dan hemat baterai **Tanpa batasan** untuk Skytama Kolektif agar cek berkala tidak dihentikan sistem.

### Geotag & lokasi petugas (Peta Petugas)

Data lokasi = **data pribadi** (UU PDP 27/2022): tujuan jelas, transparan, dan dibatasi.

| Data | Kapan dicatat | Disimpan |
|---|---|---|
| **Geotag kunjungan/setoran** (`collection_visits.latitude/longitude/location_accuracy/location_at`) | Saat petugas menyimpan laporan (GPS jalan tanpa internet; dikirim bersama sinkron). Tidak menghalangi simpan bila GPS mati / izin ditolak. | Bersama transaksinya (bukti hadir) |
| **Lokasi berkala** (`collection_locations`) | **Hanya** selama sesi bertugas: petugas menekan *Mulai bertugas* → tiap `COLLECTION_LOCATION_INTERVAL_MINUTES` (bawaan 10) menit → *Selesai*. Notifikasi "Bertugas — lokasi dibagikan" selalu tampil selama sesi (layanan latar depan). Titik di luar sesi ditolak server. | Dihapus otomatis setelah `COLLECTION_LOCATION_RETENTION_DAYS` (bawaan 90) hari, jadwal `collection:purge-locations` 02:30 WIB |
| **Sesi bertugas** (`collection_duty_sessions`) | Mulai/selesai oleh petugas; logout mengakhiri sesi | Ikut dihapus bersama titiknya |

- API petugas (idempotent per `client_uuid`, dikirim ulang aman): `POST /api/v1/collection/my/duty/start`, `.../my/duty/end`, `.../my/locations` (batch ≤500 titik). Antrean lokasi di HP disimpan terenkripsi (Keystore) dan dikirim oleh layanan/worker native walau app tertutup.
- **Peta Petugas** `/kolektif/peta` (izin baru **`collection.location`**, bawaan admin; superadmin otomatis): posisi terakhir, status bertugas, jejak hari itu, titik kunjungan/setoran (Leaflet + OpenStreetMap). Setiap tampilan dicatat di audit `collection.location_viewed` (penyegaran otomatis tiap 2 menit tidak dicatat ulang). API: `GET /api/v1/collection/locations?date=&user_id=`.
- Audit: `collection.duty_started`, `collection.duty_ended`, `collection.location_viewed`.

## 11. Test

Lokasi: `tests/Feature/Collection/` (21 test). Cakupannya:

- **Penugasan:** individual, berdasarkan desa (termasuk normalisasi nama desa), beberapa desa untuk satu petugas, ganti PIC dengan riwayat tetap, override individual, pelanggan tanpa petugas, dan satu PIC aktif per customer.
- **Billing dan pembayaran:** pelanggan dengan beberapa billing dan periode berikutnya, pembayaran parsial, deposit yang dialokasikan, pelanggan lunas.
- **Pencapaian:** perpindahan petugas tanpa mengubah riwayat dan tanpa menggandakan total, target petugas dan tim tanpa mengubah target perusahaan.
- **Kunjungan dan setoran:** kunjungan tidak mengubah billing; setoran → pengesahan → Payment → lunas; batas setoran dan pencegahan ganda; petugas tidak bisa mengesahkan setoran sendiri; penolakan.
- **Akses:** isolasi antarpetugas, user Gudang dengan role kolektif, user tanpa permission, pemisahan hak assign dan reassign.
- **Halaman dan API:** halaman admin dan petugas tampil, API dengan isolasi dan pengesahan.
- **Notifikasi & lokasi** (`LocationAndNotificationTest`, 6 test): satu notifikasi per aksi penugasan (petugas baru & lama), PIC desa & daftar periode, ambil & tandai terbaca lewat API HP; sesi bertugas & titik lokasi idempotent, titik di luar sesi ditolak, sesi petugas lain ditolak, bukan petugas 403; geotag kunjungan offline & validasi koordinat; Peta Petugas hanya `collection.location` + audit; hapus titik > 90 hari, geotag kunjungan tetap.
- **Offline-first** (`OfflineSyncTest`, 19 test; mode kasir APK di `tests/Feature/Finance/MobileCashierApiTest.php`, 4 test): snapshot hanya untuk petugas aktif; setoran offline menjadi pending dengan waktu HP (billing tetap belum lunas sampai disahkan); kirim ulang idempotent (bayar & tidak bayar); UUID petugas lain ditolak; tanggal dinilai dari tanggal & zona waktu HP (WIB dini hari); jam HP terlalu cepat / transaksi terlalu lama; konflik (lunas lewat kanal lain, nominal > outstanding, dua kiriman, penugasan dipindah, petugas nonaktif); nomor kwitansi lapangan APK (prefiks petugas, unik, format); foto offline; kunjungan lama tidak menimpa yang baru; heartbeat & status admin; mode perangkat (aplikasi terpasang / tab browser tidak permanen); pemeriksaan konflik; shell/SW/manifest; API v1.

## 12. Catatan

- Semua pilihan (select) di halaman kolektif memakai **Select2** dengan pencarian dan multi-pilih. Asetnya disimpan lokal di `public/assets/vendor/libs/select2`, berasal dari paket npm `select2` dan `select2-bootstrap-5-theme`, dan dimuat lewat `collection/partials/select2.blade.php`.

- Halaman petugas (Tugas Saya) memakai layout Billing yang responsif dan daftar kartu, sehingga nyaman dipakai di HP. Ada tombol Telepon, WhatsApp, dan Maps, serta foto bukti langsung dari kamera.
- Belum diuji dengan login sungguhan di browser, karena login melalui Gudang. Semua halaman sudah dirender di test.
- Data desa yang ejaannya tidak konsisten sebaiknya dirapikan dulu sebelum PIC desa dipakai.
