# Decision 001

Customer Address

Diputuskan alamat disimpan langsung di tabel customers.

Alasan:

- Menghindari redundancy.
- Belum membutuhkan histori alamat.
- Lebih sederhana untuk proses billing.

Tanggal:
28 Juli 2026

# Decision 002

Authentication

Billing menggunakan sinkronisasi user dari Gudang melalui API.

Local users menggunakan master_user_id.

Alasan:

- Single source of truth.
- Billing tetap dapat memakai Laravel Auth.

# Decision 003

UI Framework

Menggunakan Sneat Bootstrap 5.

Alasan:

- Konsisten dengan Gudang.
- Konsisten dengan Teknisi.

# Decision 004

Semua form wajib menggunakan Blade Component.

Tidak diperbolehkan membuat input Bootstrap secara langsung kecuali untuk kebutuhan khusus.

Alasan:

- Konsistensi.
- Kemudahan maintenance.
- Mengurangi duplikasi kode.

Status:
Accepted

Tanggal:
28 Juli 2026
---

## Overdue dihitung, bukan disimpan (Phase 7)

Status billing tersimpan hanya `unpaid`, `paid`, `cancelled`.
"Overdue" dihitung otomatis: status `unpaid` dan hari ini sudah melewati `due_date`
(jatuh tempo hari ini belum overdue). Aturan tunggal ada di `App\Models\Billing`
(`isOverdue()`, `daysPastDue()`, `outstandingAmount()`, scope `overdue()`).

Alasan:

- Tidak perlu job untuk mengubah status setiap hari; selalu akurat.
- Satu definisi untuk dashboard, laporan, suspend, dan API.

Status:
Accepted

Tanggal:
24 November 2026

---

## Generate billing idempotent & mode penagihan (Phase 7)

Generate periode boleh diulang: hanya layanan aktif yang belum punya billing di periode
tersebut yang ditagih (dijaga index unik `billing_period_id + customer_service_id`).
Mode `global` memakai `billing_date` periode; mode `per_service` memakai `billing_day` layanan.
Generate otomatis lewat scheduler `billing:generate-monthly` (default nonaktif).

Status:
Accepted

Tanggal:
24 November 2026

---

## Notifikasi lewat antrian tabel, bukan queue worker (Phase 8)

Semua pesan dicatat dulu di `notification_logs` (pending) lalu dikirim oleh scheduler
`notifications:dispatch` setiap menit pada jam 07:00–21:00 WIB. Tidak memakai `queue:work`
karena server XAMPP/Windows hanya menjalankan `schedule:run`. Keuntungan: riwayat & status
kirim terlihat di aplikasi, kirim ulang mudah, pesan otomatis anti-dobel (`dedupe_key` unik),
dan pelanggan tidak menerima pesan tengah malam. Kegagalan notifikasi tidak pernah
membatalkan generate atau pembayaran.

WhatsApp memakai driver yang dapat diganti (`log` default, `fonnte`); provider lain cukup
menambah kelas `ChannelDriver`. Token provider hanya di `.env`.

Status:
Accepted

Tanggal:
24 November 2026

---

## Hak akses: spatie/laravel-permission, role Billing terpisah dari role Gudang (Phase 10)

Akun tetap dikelola Gudang (login, password, status). Hak akses Billing memakai
`spatie/laravel-permission` dengan **permission tetap di kode** (`App\Support\Permissions`) dan
role yang dapat diatur dari UI. Kolom `users.role` tetap berisi role Gudang (disinkronkan saat
login & validasi token) dan tidak dipakai sebagai role Billing, kecuali `superadmin` Gudang yang
otomatis punya semua akses (`Gate::before`) agar tidak ada yang terkunci di luar.

Role bawaan: superadmin, admin, operator; role lain dibuat sendiri. User tanpa role Billing
melihat halaman "Belum ada akses". API key (`X-API-Key`) adalah prinsipal sistem dengan izin
dari `BILLING_API_PERMISSIONS` (default hanya baca). Sanctum tidak dipakai: token API tetap token
Gudang, agar tidak ada dua sistem token.

Status:
Accepted

Tanggal:
25 November 2026

---

## Audit trail append-only buatan sendiri (Phase 10)

Tabel `audit_logs` + `AuditLogger`, bukan paket activity log. Alasan: perlu event bisnis
(generate, suspend massal, login gagal) yang tidak terlihat oleh event model, dan catatan harus
append-only. Perlindungan berlapis: tidak ada route ubah/hapus, model menolak update/delete,
trigger database menolak UPDATE/DELETE. Tanpa foreign key ke `users` (nama pelaksana disimpan
sebagai snapshot). Audit bisnis ditulis dalam transaksi yang sama dengan perubahannya.
Password/token tidak disimpan; NIK/NPWP disamarkan. Hash chain belum dipakai (dapat ditambah
bila perlu bukti anti-manipulasi oleh admin database).

Status:
Accepted

Tanggal:
25 November 2026

---

## Ringkasan billing dihitung di database (kinerja)

Dashboard, laporan billing, piutang, umur piutang, dan review suspend sebelumnya memuat seluruh
tagihan ke memori PHP lalu menjumlahkannya (±2–3 detik pada 20 ribu tagihan). Sekarang memakai
`BillingStatsService`: SUM/COUNT dengan join total pembayaran per billing, kelompok umur memakai
batas tanggal yang dihitung di PHP (query portabel MySQL/SQLite). Aturan bisnis tidak berubah —
dibuktikan `BillingStatsTest` yang membandingkan hasil SQL dengan perhitungan model lama.
Daftar umur piutang kini dipaginasi. Index baru: `billings(status, due_date)`,
`billings(customer_id, status)`, `customer_services(status)`, `payments(payment_date)`.

Status:
Accepted

Tanggal:
25 November 2026

---

## Payment gateway Duitku: link publik aplikasi + Duitku POP, status hanya dari callback

Pelanggan menerima link `/bayar/{invoice}` bertanda tangan (signed URL) dari aplikasi, bukan URL
Duitku langsung, sehingga link tetap berlaku walau invoice Duitku kedaluwarsa (invoice baru dibuat
otomatis sebesar sisa tagihan saat itu). Integrasi memakai Duitku POP *Create Invoice* (halaman
pilihan metode bayar milik Duitku) dengan signature HMAC-SHA256 sesuai dokumentasi Duitku
(April 2026; MD5/SHA256 lama sudah usang). Tabel `online_payments` menyimpan setiap invoice.

Status hanya berubah lewat callback terverifikasi (signature, merchant code, nominal, opsional IP)
atau API cek status Duitku; return URL hanya untuk tampilan. Pencatatan memakai `PaymentService`
yang sama dengan kasir (lock baris billing), diklaim atomik sehingga callback ulang tidak
mencatat ganda. Pembayaran yang masuk setelah tagihan lunas tidak ditolak (uang sudah diterima)
tetapi ditandai *perlu dicek* dan dikirim ke admin. Biaya transaksi ditanggung merchant.

Status:
Accepted

Tanggal:
25 November 2026

---

## Integrasi MikroTik: protokol API RouterOS, tindakan dengan persetujuan & verifikasi (Phase 11)

Router campuran RouterOS v6 dan v7, PPPoE secret lokal di setiap router (tanpa RADIUS).
Keputusan (audit Phase 11, K1–K11):

- **K1** Protokol API RouterOS (8728/8729) karena REST hanya ada di v7. Client ditulis sendiri
  (`RouterOsApiClient`, tanpa paket & tanpa `ext-sockets`), login v6.43+ dan challenge MD5 lama.
- **K2** Suspend = ganti profile secret ke profile isolir router (`expired`) lalu putus sesi aktif;
  router tanpa profile isolir memakai disable secret. Profile asal disimpan untuk restore.
- **K3** Pengajuan (`network.actions.request`) dan persetujuan (`network.actions.approve`) dipisah;
  pemegang izin setuju langsung menyetujui pengajuannya sendiri.
- **K4** Status layanan hanya berubah setelah perubahan di router dibaca ulang dan cocok.
  Layanan belum dipetakan tetap memakai perilaku lama (status Billing saja) selama masa transisi;
  `NETWORK_REQUIRE_MAPPING=true` untuk mewajibkan pemetaan.
- **K5** Pemetaan memperluas tabel `service_connections` yang sudah ada (kosong), bukan tabel baru.
- **K6** Password PPPoE tidak disimpan di Billing (kolom `pppoe_password` dihapus).
- **K7** Sinkronisasi hanya membaca; Billing tidak membuat / menghapus secret.
- **K8** Arsip customer membuat permintaan suspend yang menunggu persetujuan.
- **K9** Eksekusi lewat job antrian `network` (worker systemd di Debian; worker dari scheduler di XAMPP).
  Retry dikelola di tabel (`attempts`, `next_attempt_at`), hanya untuk gangguan koneksi, maks. 3×.
- **K10** Siap restore = tidak ada tagihan bersisa yang lewat batas suspend; selain itu wajib alasan.
  Pembayaran tidak pernah memulihkan layanan otomatis.
- **K11** Form layanan menolak perubahan aktif ↔ suspend untuk layanan terpetakan.

Perintah ke router dibatasi pada `/ppp/secret` (baca, set profile/disabled), `/ppp/active`
(baca, remove), `/ppp/profile` dan `/system/identity|resource` (baca). Password router terenkripsi
`APP_KEY`, disembunyikan dari JSON, audit, dan log. Satu layanan hanya boleh punya satu tindakan terbuka
(dikunci per baris layanan) dan eksekusi diklaim atomik sehingga tidak berjalan ganda.

Status:
Accepted

Tanggal:
25 November 2026

## Prorata, deposit, kompensasi & target penagihan (25 Nov 2026)

Keputusan bisnis dikonfirmasi user sebelum implementasi (D1–D14 + jawaban lanjutan):

- **Siklus** = tanggal tagihan s/d sehari sebelum tanggal tagihan berikutnya; tagihan dibayar di
  muka (periode November = layanan 5 Nov – 4 Des). Pembagi = hari aktual siklus.
- **Prorata aktivasi** dari tanggal aktivasi s/d akhir siklus, inklusif (29 Okt – 4 Nov = 7 hari),
  dibulatkan ke rupiah penuh (setengah ke atas). Konfigurasi `prorate_enabled` (default 0 agar
  perilaku lama tidak berubah sampai diaktifkan admin dengan permission `billing.prorate`).
- **Prorata suspend**: tagihan siklus berjalan dipotong ke hari aktif; selama suspend tidak ditagih;
  restore ditagih prorata dari tanggal restore. Bulan terminasi tetap penuh.
- **Tagihan awal**: `prorate_only` / `prorate_next` / `full_next`. Revisi 26 Nov 2026 (hasil uji
  coba user): bagian bulan berikutnya langsung dibuat sebagai **tagihan** periode berikutnya
  (bukan deposit), sehingga total prorata + bulan depan tertagih. Jatuh tempo mengikuti aturan
  billing; generate periode itu tidak menagih ulang. Jatuh tempo prorata ≥ tanggal mulai.
- **Deposit** dicatat terpisah dari payment (uang masuk di tanggal diterima). Alokasi membuat
  payment bermetode `deposit` agar semua laporan yang menjumlah `payments` tetap konsisten;
  tagihan yang dibayar dari deposit dikeluarkan dari target penagihan. Alokasi otomatis saat
  tagihan dibuat. Kelebihan pembayaran (form dengan centang, Duitku) melunasi tagihan lain
  customer yang belum lunas lebih dulu (pembayaran biasa + bukti bayar per tagihan, dihitung
  pendapatan/target), baru sisanya menjadi deposit (revisi 26 Nov 2026).
  Kelebihan karena tagihan turun (prorata suspend) dipindah lewat payment `deposit` negatif +
  deposit non-kas, sehingga payment historis tidak diubah.
- **Kompensasi** memotong `billings.discount` lewat `compensation_applications` setelah disetujui;
  sisa / tagihan lunas → tagihan berikutnya (bukan deposit, agar tidak terhitung uang terkumpul).
  Downtime lintas siklus dipecah; tumpang tindih & persentase ganda per periode ditolak.
  Koreksi hanya lewat pembatalan beralasan selama potongannya belum ada di tagihan lunas.
- **Target penagihan** (laporan & acuan bonus staf admin) — revisi 26 Nov 2026, seperti target
  pendapatan: target = total tagihan layanan di periode M − bagian yang sudah dibayar deposit;
  pencapaian bulan M = tagihan (periode mana pun) yang lunas di bulan M + deposit diterima di bulan M
  − refund. Pelunasan tunggakan menaikkan pencapaian bulan pelunasannya (bisa > 100%); bayar
  sebagian belum dihitung; layanan yang disuspend sejak bulan sebelumnya tidak punya tagihan
  sehingga tidak masuk target. Target 1/2 disnapshot per periode saat generate. Hanya admin.
- Konkurensi: semua perubahan saldo mengunci baris customer → billing → deposit (urutan sama).
- **Isi saldo lewat Duitku** (permintaan lanjutan): `online_payments.billing_id` dibuat nullable +
  kolom `purpose` (`billing` | `deposit`). Link dibuat admin (`deposits.create` + `payments.online`),
  callback sukses → deposit `online` dengan kunci idempotensi per transaksi. Tidak langsung melunasi
  tagihan lama; saldo dipakai otomatis saat tagihan berikutnya dibuat atau lewat "Bayar dari Saldo".
- **Deposit hanya tanpa tunggakan** (permintaan user): setoran admin/API, isi saldo Duitku (dan
  portal pelanggan nanti), serta pembayaran di muka ditolak selama ada tagihan belum lunas; dicek di
  `DepositService` setelah baris customer dikunci. Jalur untuk pelanggan bertunggakan = bayar tagihan
  dengan kelebihan → deposit. Kelebihan bayar & penyesuaian sistem tidak terkena aturan ini.

## 1 customer = 1 layanan & ubah paket (26 Nov 2026)

- **Aturan ISP**: satu customer satu layanan, dijaga di model (`CustomerService::creating`) dan di
  form/API (customer dikunci saat membuat layanan). Ganti kecepatan = ubah paket; berhenti lalu
  berlangganan lagi = aktifkan kembali layanan yang diputus (prorata seperti restore). Alasan: riwayat
  tagihan, saldo, dan pemetaan PPPoE tetap di satu nomor layanan.
- **Upgrade = prorata selisih** (dipilih user): tagihan siklus berjalan dihitung ulang per tanggal
  harga (`price_changes` di `prorate_snapshot`, dibulatkan sekali). Suspend/restore berikutnya tetap
  memakai rincian harga itu. Tanpa prorata (konfigurasi) upgrade dijadwalkan ke siklus berikutnya.
- **Downgrade = siklus berikutnya** (dipilih user): siklus berjalan sudah dibayar di muka, tanpa refund.
  Harga baru dibaca saat generate (`PackageChangeService::priceAt`), jadi generate sebelum tanggal
  efektif sudah benar; scheduler hanya mengganti paket di layanan.
- Paket/harga layanan berjalan tidak bisa diubah lewat form edit (sebelumnya bisa tanpa jejak).
  Riwayat di tabel `service_package_changes`; permission baru `services.change-package`.
- Router: profile PPPoE tidak diubah otomatis (paket belum punya pemetaan profile).

## Bayar di awal / bayar di akhir & refund putus (26 Nov 2026)

- Data nyata punya dua aturan bayar dengan tanggal tagih sama (5): `prepaid` (default) dan
  `postpaid` (aturan lama). Disimpan per layanan (`customer_services.billing_term`) dan disalin ke
  tagihan. Bayar di akhir: periode M menagih siklus pemakaian M−1 (dipilih user: tagihan 5 Des =
  pemakaian 5 Nov – 4 Des). Kompensasi gangguan siklus M−1 memotong tagihan periode M.
- Putus di tengah siklus (dipilih user): bayar di awal pasti refund — sisa hari terbayar menjadi saldo,
  saldo melunasi tunggakan, sisanya antrian refund yang dibayar admin (`service_refunds` → refund
  deposit). Bayar di akhir pasti tagihan baru — tagihan akhir pemakaian langsung terbit, jatuh tempo
  hari itu. Suspend bayar di awal: sisa hari menjadi saldo untuk restore (bukan refund tunai).
- Putus & bayar di akhir dihitung per hari walau `prorate_enabled` nonaktif (tanpa itu pemakaian
  bayar di akhir hilang / bayar di awal tidak pernah refund). Prorata suspend/restore bayar di awal
  tetap mengikuti konfigurasi seperti sebelumnya. Revisi atas keputusan lama "putus = tetap 1 bulan".
- Arsip customer memutus layanan satu per satu (bukan update massal) agar tagihan akhir & refund ikut
  terproses.
- Ubah paket bayar di akhir: tagihan terbit belakangan, jadi harga per tanggal dibaca dari riwayat
  ubah paket (`PackageChangeService::pricingFor`) saat generate.

## Portal pelanggan & pembayaran online mandiri — Phase 12 (26 Nov 2026)

- Akun pelanggan = tabel `customer_accounts` + guard `customer` (session) dan token portal sendiri untuk
  API. Tidak memakai tabel `users`/Gudang, tidak punya role/permission admin. Sesi admin dan pelanggan
  di browser yang sama tidak saling memberi akses.
- Pembuatan akun (dipilih user): undangan admin lewat WhatsApp **dan** aktivasi mandiri yang harus
  disetujui admin. Akun tidak pernah dibuat massal/otomatis; password selalu dibuat pelanggan sendiri.
  Login: No. Pelanggan atau No. HP (No. HP dipakai >1 akun → harus pakai No. Pelanggan).
- Pembayaran online dari portal = **sisa tagihan penuh** (dipilih user; kebijakan parsial lama tidak
  diubah — parsial tetap hanya lewat admin).
- Metode bayar dipilih di **popup Duitku POP di dalam web Skytama** (dipilih user): `checkout.process`
  dari `duitku.js`, cadangan redirect `payment_url`. Metode yang tampil mengikuti aktivasi akun merchant.
- Gateway di balik kontrak `PaymentGatewayClient` (implementasi `DuitkuClient`); ganti provider = binding
  baru, alur Billing/Payment/deposit tetap di `OnlinePaymentService`.
- Profil (dipilih user): email diubah langsung; No. HP & alamat lewat persetujuan admin; nama/NIK/
  kepemilikan layanan hanya oleh admin.
- Isi saldo dari portal memakai aturan deposit yang ada (ditolak selama ada tunggakan); uang tercatat
  sebagai deposit, bukan pembayaran tagihan, dan dialokasikan otomatis saat tagihan terbit.
- Tagihan `cancelled` tidak ditampilkan ke pelanggan. Riwayat refund ditampilkan (uang milik pelanggan).
- Rate limit portal memakai limiter bernama (`portal`, `portal-sensitive`, `portal-status`,
  `portal-auth`, `portal-request`) karena throttle bertumpuk `throttle:N,1` di Laravel memakai satu
  kunci per user/IP untuk semua route (batas ketat ikut terpakai oleh request biasa).
- Route admin, API, dan halaman bayar publik ikut dipindah ke limiter bernama dengan angka yang sama:
  `login` (10/menit per IP), `sensitive` (10), `notify` (20), `action` (30) — tiga terakhir berkunci
  per route + user — serta `api` (60 per user), `public-pay` (30 per IP), `gateway-callback` (120 per IP).
  Batas per route kini berdiri sendiri; sebelumnya semua route berbagi satu hitungan per user/IP.

## NIK customer unik (2026-11-27)

- NIK wajib unik, termasuk terhadap customer yang diarsipkan (validasi web/API + indeks unik
  `customers.nik`). Pesan: "NIK sudah dipakai customer lain (termasuk arsip)."
- Migration `2026_11_30_100000_add_unique_nik_to_customers_table`: bila ada NIK ganda, customer
  paling lama tetap memakai NIK aslinya; yang lain diberi NIK dummy `99` + ID customer (16 digit)
  dan dicatat di audit log. NIK asli customer tersebut perlu dilengkapi ulang oleh admin.

## No. HP & NPWP customer unik (2026-11-27)

- **Diubah 2026-12-04:** No. HP tidak lagi wajib maupun unik (lihat "No. HP customer boleh kosong & boleh sama" di bawah). Aturan NPWP tetap.
- No. HP dan NPWP wajib unik (termasuk arsip), dibandingkan ternormalisasi (`App\Rules\UniqueCustomerContact`):
  No. HP lewat `NotificationService::normalizePhone` ("0857…" = "62857…" = "+62 857…"), NPWP angkanya saja.
  NPWP "-" diperlakukan kosong. Indeks unik `customers.phone` & `customers.npwp` sebagai pengaman terakhir.
- Migration `2026_11_30_110000_add_unique_phone_npwp_to_customers_table`: customer paling lama memakai nilai
  aslinya; NPWP ganda (dan "-") dikosongkan, No. HP ganda diganti `DUMMY-<id>` (bukan nomor WhatsApp valid,
  jadi tidak ada pesan terkirim). Dicatat di audit log; admin perlu melengkapi data aslinya.

## Import customer dari Excel (2026-11-27)

- Library `openspout/openspout` (baca/tulis .xlsx, tanpa ekstensi GD, hemat memori). PhpSpreadsheet tidak
  dipakai karena butuh GD yang tidak aktif di XAMPP.
- Hanya data customer; layanan tetap lewat form (kebijakan tagihan awal / prorata per pelanggan).
- Unggah → pratinjau (error per nomor baris Excel) → simpan. Semua atau tidak sama sekali; divalidasi ulang
  di dalam transaksi saat disimpan. Pratinjau disimpan di cache 30 menit, token sekali pakai milik pengunggah.
- Template menyertakan 1000 baris berformat teks di kolom NIK / No. HP / NPWP (OpenSpout tidak menulis sel
  kosong, jadi diisi spasi yang diabaikan saat import). NIK yang terbaca sebagai angka ditolak karena digitnya
  sudah dibulatkan Excel. Satu entri audit `customer.imported` + entri `created` per customer.

## Saldo awal / migrasi piutang saat cut-over (2026-11-29)

**Masalah.** Billing akan dipakai di perusahaan yang sudah berjalan. Ada pelanggan yang menunggak beberapa bulan tidak berurutan, bayar sebagian, atau bayar di muka. Sistem sebelumnya hanya mengenal tagihan hasil generate.

**Keputusan** (opsi B, K1–K9 disetujui pemilik):

- Setiap bulan tunggakan diimpor dari Excel sebagai tagihan `opening` di periode bulan asalnya. Periode baru dibuat berstatus `closed`.
- **Nominal = sisa yang belum dibayar.** Jumlah yang sudah dibayar sebelum cut-over hanya menjadi keterangan. Alasannya, total pembayaran dijumlahkan di 18 file; pembayaran "migrasi" bisa bocor ke laporan kas.
- Jatuh tempo memakai tanggal asli. Penunggak lama diberi toleransi massal lewat Review Suspend.
- Bayar di muka menjadi deposit `opening` yang bukan kas.
- Pelunasan tunggakan lama setelah cut-over dihitung ke target bulan lunas, sesuai aturan target yang ada.
- Posting harus cocok dengan total kontrol dari pembukuan lama. Batch bisa dibatalkan selama belum ada transaksi.
- Tagihan saldo awal tidak pernah dihitung ulang oleh prorata, kompensasi, atau ubah paket.

**Alternatif yang ditolak:**

- Rekonstruksi penuh (generate periode lama): prorata dan harga lama bisa berbeda, notifikasi terkirim, target bulan lalu berubah.
- Satu saldo tunggakan per pelanggan: rincian bulan hilang.

Lihat [modules/OPENING-BALANCE.md](modules/OPENING-BALANCE.md).

## Logout otomatis saat tidak aktif (2026-11-29)

**Masalah.** Laptop atau HP petugas bisa ditinggal dalam keadaan terbuka. Siapa pun bisa memakai sesi yang masih login.

**Keputusan:**

- Logout setelah **10 menit** tanpa aktivitas (`SESSION_IDLE_TIMEOUT`, bisa diubah, `0` = mati). Aktivitas = gerak mouse, klik, ketik, scroll, sentuh, atau membuka halaman.
- **Dua lapis.** Browser (`idle.js`) memberi peringatan hitung mundur 1 menit sebelumnya lalu logout. Server (`LogoutIdleSession`) menegakkan batas yang sama ditambah 60 detik, untuk kasus JS tidak jalan atau laptop tidur.
- **Polling live tidak dihitung aktivitas.** Kalau dihitung, dashboard yang dibiarkan terbuka membuat sesi hidup selamanya.
- Aktivitas dibagi antar-tab lewat `localStorage`: bekerja di satu tab Billing menjaga tab lain tetap masuk, dan logout di satu tab menutup semuanya.
- Ping ke server hanya dikirim saat ada aktivitas, paling sering tiap 30 detik. Selama user diam tidak ada request tambahan.
- Hanya untuk admin web. Portal pelanggan dan API (token/API key) tidak terpengaruh.

**Alternatif yang ditolak:** memperpendek `SESSION_LIFETIME`. Cara ini tidak bisa memberi peringatan, dan polling live akan terus memperpanjang sesi.

## Nama alias pelanggan (2026-11-30)

**Masalah.** Pelanggan lama mendaftar sebelum ada sistem dengan nama bebas. Sekarang data memakai nama KTP, padahal penagihan di lapangan sudah terbiasa dengan nama lama.

**Keputusan** (disetujui pemilik, label "Nama Alias"):

- `customers.name` tetap **nama KTP**, karena nama ini yang dipakai untuk invoice, bukti bayar, dan pembayaran online. Kolom baru `customers.alias` (opsional, maks. 150 karakter) menyimpan nama lapangan. Boleh berisi lebih dari satu nama, misalnya "Ferdi / P. Sulis".
- **Pencarian** di semua daftar memeriksa nama KTP dan alias (`Customer::scopeNameLike`, `scopeSearch`, plus `orWhereHas('customer', alias)` pada pencarian berbasis snapshot `billings.customer_name`).
- **Tampilan** lewat `<x-customer-name>`:
  - admin, invoice, kwitansi: "Nama KTP (alias)" (`displayName()`);
  - daftar petugas, App Offline, Rekap Bayar Tahunan: alias besar dengan "KTP: …" kecil (`fieldName()`).
- Alias yang sama dengan nama KTP disimpan kosong.
- Snapshot tagihan (`billings.customer_name`) tidak diubah. Alias dibaca dari relasi customer.
- WhatsApp: placeholder baru `{alias}`. Template bawaan tidak diubah (tetap `{nama}`).
- Pengisian massal: template Excel berisi semua pelanggan, lalu unggah, pratinjau, dan simpan. Sel kosong berarti tidak diubah, "-" menghapus. Setiap perubahan teraudit per pelanggan.

**Alternatif yang ditolak:**

- Mengganti `name` dengan nama lama, karena tidak cocok dengan KTP.
- Memakai kolom `pic`/`notes`, karena tidak ikut dicari dan artinya jadi ganda.
- Membuat dua data pelanggan, karena tagihan terpecah.

## Kasir loket tunai (2026-11-30)

**Masalah.** Kantor menerima pembayaran tunai seperti kasir, tetapi belum ada kwitansi dan pencatatannya butuh banyak klik.

**Keputusan** (disetujui pemilik):

- Peran bawaan baru **`kasir`** dengan satu hak, `cashier.operate`. Kasir hanya bisa membuka layar Kasir (cari pelanggan, pilih tagihan, uang diterima, kembalian, simpan dan cetak) dan **laporan kas miliknya sendiri hari ini**. `cashier.report` (admin) membuka laporan semua kasir di tanggal mana pun.
- Metode **hanya tunai**. Pembayaran langsung sah tanpa pengesahan, karena uang langsung masuk kas kantor. Ini berbeda dengan kolektif, yang uangnya masih dipegang petugas.
- Satu transaksi menjadi satu `cashier_receipts` (`KWK-yymmdd-nnnn`). Setiap tagihan tetap mendapat baris `payments` sendiri (`cash`, `cashier_receipt_id`, referensi nomor KWK) lewat `PaymentService::record`, sehingga notifikasi, audit, laporan, dan target berjalan seperti biasa. Pembayaran kasir tidak dihitung sebagai hasil kolektif.
- Uang dipakai untuk tagihan terpilih, jatuh tempo terlama dulu; tagihan terakhir boleh terbayar sebagian. Kelebihan menjadi kembalian, atau deposit (sumber `manual`) bila pelanggan tidak punya tunggakan lagi.
- `cashier.operate` termasuk `PAYMENT_AUTHORITY`, jadi tidak boleh digabung dengan hak petugas kolektif.
- Kwitansi 58mm (`receipts/thermal`) dipakai bersama oleh kasir dan admin. Admin bisa mencetak kwitansi untuk pembayaran apa pun dari detail tagihan dan Laporan Pembayaran (`KWP-…`, satu pembayaran). Cetak ulang diberi tanda dan diaudit.

**Alternatif yang ditolak:** admin memakai alur kolektif tanpa pengesahan. Laporan target petugas jadi tercampur, admin harus ditugaskan per desa, dan muncul pengecualian aturan pengesahan.

## Batas cetak ulang kwitansi (2026-11-30)

**Masalah.** Kwitansi bisa dicetak berkali-kali tanpa batas. Ini rawan disalahgunakan (kwitansi ganda), tetapi kasir dan petugas tetap butuh cetak ulang bila printer macet atau perangkat restart.

**Keputusan** (diminta pemilik):

- Berlaku untuk kwitansi kasir (`KWK`), kwitansi pembayaran admin (`KWP`), dan kwitansi kolektif (web dan App Offline).
- Cetak pertama selalu boleh. Cetak ulang mandiri **maksimal 3 kali dan hanya di hari transaksi** (dihitung dalam WIB, apa pun zona waktu server).
- Di luar itu perlu **persetujuan admin** (`receipt_reprint_requests`). Satu persetujuan = satu kali cetak; statusnya menjadi `used`.
- Hak baru **`receipts.reprint`** (default admin; superadmin otomatis): cetak ulang tanpa batas dan menyetujui permintaan.
- Setiap pembukaan dalam mode cetak dicatat di `receipt_prints` (`original`/`reprint`, dasar izin `first`/`own_limit`/`admin`/`approved`). Membuka kwitansi tanpa `?cetak`/`?ulang` hanya mode lihat: CSS print menyembunyikan kertas. Di mode cetak, dialog cetak hanya bisa dipakai sekali per pembukaan.
- App Offline menegakkan batas yang sama secara lokal (hitungan cetak di perangkat). Permintaan persetujuan hanya bisa diajukan lewat web setelah data tersinkron.

**Batasan yang disadari:** batas di browser tidak bisa mencegah tangkapan layar. Tujuannya mencegah kwitansi ganda yang tidak tercatat, bukan DRM.

## Halaman Kesehatan Server (2026-11-30)

Superadmin butuh tahu paket apa yang kurang di server. `ServerHealthService` memeriksa PHP yang melayani web (bukan CLI): ekstensi wajib dan per fitur, php.ini, konfigurasi Laravel, scheduler, antrian, dan integrasi. Scheduler dideteksi lewat penanda `system:scheduler_heartbeat` yang ditulis tiap menit oleh `schedule:run`. Nilai rahasia (APP_KEY, token) tidak pernah ditampilkan; hanya "terisi" atau "kosong".

## Notification Center in-app (2026-11-30)

**Masalah.** Approval tersebar di banyak halaman (setoran kolektif, cetak ulang kwitansi, jaringan, kompensasi, portal, konflik sinkron). Badge menu sudah menghitung antrean, tetapi user tidak punya kotak masuk pribadi, dan pengaju (mis. petugas kolektif) tidak tahu kapan pengajuannya diputuskan.

**Keputusan.**

- Tabel sendiri `user_notifications`, bukan `notifications` bawaan Laravel: filter server-side butuh kolom nyata (kategori, modul, pengirim, status approval, prioritas, referensi) dan arsip.
- Notification Center **tidak** menjadi approval engine. Persetujuan tetap di modul asal; notifikasi hanya menunjuk ke sana. `approval_status` di notifikasi disinkronkan dari objek sumber (event + penyegaran saat ditampilkan).
- Event `ApprovalRequested` / `ApprovalDecided` / `ActivityOccurred` memakai `ShouldDispatchAfterCommit`: tidak ada notifikasi bila transaksi gagal. Listener dibungkus `rescue()` agar notifikasi tidak bisa menggagalkan proses bisnis.
- Penerima dari permission penindak (spatie) + superadmin, user aktif saja; pelaku tidak menerima notifikasi tindakannya sendiri. Kabar keputusan hanya ke pengaju (admin tidak otomatis menjadi PIC kolektor).
- **Badge = belum dibaca milik user.** Jumlah approval menunggu dihitung terpisah dari tabel sumber (`LiveSummaryService::approvals()`), sehingga tidak hilang karena notifikasi dibaca/diarsipkan. Approval yang masih menunggu tidak bisa diarsipkan.
- Tidak ada permission baru: kepemilikan dicek lewat `$user->inboxNotifications()`; id milik user lain → 404.
- Tanpa WebSocket (XAMPP & Debian tanpa proses Reverb): memakai polling `/live/summary` yang sudah ada.
- Kategori `comment` dan `mention` disiapkan strukturnya; sumbernya diisi oleh Diskusi (lihat bagian berikut).

Detail: [NOTIFICATION_CENTER.md](NOTIFICATION_CENTER.md).

## "Page Expired" (419) tidak lagi berulang saat Refresh (2026-12-03)

**Masalah.** Formulir yang dikirim setelah sesi habis menampilkan halaman bawaan "419 Page Expired". Halaman itu hasil POST, jadi Refresh mengirim ulang formulir dengan token lama dan 419 muncul lagi terus-menerus.

**Keputusan.** `App\Support\ExpiredFormRedirect` (didaftarkan di `bootstrap/app.php`) mengubah 419 pada kiriman formulir menjadi redirect: bila sesi sudah habis ke halaman login (admin atau portal) dengan pesan, lalu kembali ke halaman asal setelah login; bila masih login ke halaman formulir dengan isian dipertahankan (kecuali password/token) dan pesan agar dikirim ulang. Referer dari situs lain diabaikan. Permintaan JSON/AJAX tetap 419 karena sudah ditangani `live.js` dan `idle.js`.

**Tambahan (2026-12-27).** Pengalihan itu masih membuat user login dua kali bila halaman login lama terbuka. Form login admin dan portal kini mengambil token baru tepat sebelum dikirim (`public/assets/js/login-segar.js`, atribut `data-login-segar`), jadi login langsung berhasil.

## Diskusi (komentar + @mention) dan chat privat (2026-12-03)

**Masalah.** Evaluasi antar user (mis. "tolong cek pembayaran ini", "pelanggan minta ditagih tanggal 10") lewat WhatsApp pribadi, terlepas dari datanya dan tidak terarah.

**Keputusan.**

- Komentar **polymorphic** (`comments` + `comment_mentions`) dengan daftar objek yang diizinkan di `CommentSubjects::TYPES`: tagihan, pembayaran, setoran, penugasan, kunjungan. Hak baca/tulis = hak melihat objeknya (permission view modul **atau** pemilik bisnis: petugas yang ditugasi/menyetor/berkunjung, pencatat pembayaran). Tidak ada permission baru.
- **Petugas kolektif boleh membaca & membalas** diskusi objek miliknya (tugas, setoran, kunjungan, tagihan yang sedang ditugaskan kepadanya) walau tidak punya `collection.view`, agar evaluasi bisa diarahkan langsung kepadanya. (Keputusan default; bisa dipersempit di `ownerIds()`.)
- `@mention` hanya ke user yang berhak melihat objek; ditolak di server. Notifikasi `mention` ke yang disebut, `comment` ke peserta diskusi + pemilik objek, lewat `ActivityOccurred` (setelah commit).
- Hanya penulis yang bisa menghapus (soft delete), tidak ada edit — jejak evaluasi tetap terbaca.
- **Chat 1-on-1 privat penuh**: hanya dua peserta yang bisa membaca; superadmin pun 404; isi chat tidak masuk audit log. (Keputusan default yang menyangkut privasi; bila perusahaan butuh pengawasan, perlu keputusan & pemberitahuan ke user terlebih dulu.)
- Chat memakai polling (4 detik saat percakapan terbuka, badge via `/live/summary`), konsisten dengan keputusan tanpa WebSocket. Pesan chat tidak masuk Notification Center agar kotak masuk tetap berisi hal yang perlu ditindak.

Detail: [NOTIFICATION_CENTER.md](NOTIFICATION_CENTER.md) bagian 13–14.

## Gambar di chat privat dikompres ≤ 250 KB (2026-12-03)

**Masalah.** User ingin mengirim foto (nota, bukti, kondisi lapangan) di chat. Foto HP 3–12 MB memboroskan kuota petugas dan disk server.

**Keputusan.**

- Tidak ada ukuran minimal; hasil akhir **maks. 250 KB**, sekecil mungkin dengan kualitas masih terbaca: WebP, sisi terpanjang ≤ 1600 px, kualitas diturunkan bertahap lalu dimensi diperkecil sampai muat.
- Kompres **dua kali**: di browser (hemat kuota & waktu unggah) dan di server dengan GD (jaminan batas, membuang EXIF/lokasi GPS, memastikan file memang gambar). Tidak menambah dependensi (Intervention Image tidak dipakai).
- File di disk privat, hanya lewat route yang mengecek peserta. Gambar mengikuti aturan privasi chat (admin/superadmin pun tidak bisa membuka).

## Status online & enkripsi chat (2026-12-03)

**Masalah.** User ingin tahu apakah lawan bicara sedang aktif, dan chat harus benar-benar tidak terbaca user lain, termasuk lewat database, backup, atau cache browser.

**Keputusan.**

- Online dari `users.last_seen_at` (middleware `TrackPresence`, maks. 1 tulis/menit), bukan tabel `sessions`: tidak bergantung pada `SESSION_DRIVER` dan menyimpan "terakhir aktif". Online = ≤ 3 menit. Semua user chat bisa melihat status online sesama user Billing (tidak ada opsi sembunyikan; keputusan default).
- Isi pesan dienkripsi (cast `encrypted`) dan file gambar dienkripsi AES-256-GCM biner (`ChatFileCipher`) dengan `APP_KEY`. Pesan & gambar lama dienkripsi oleh migration. Enkripsi biner dipilih karena `Crypt::encryptString` membuat file ±1,8x lebih besar (melewati batas 250 KB).
- Ini enkripsi **saat tersimpan** dengan kunci server, **bukan end-to-end**: orang yang memegang `APP_KEY` sekaligus database (admin server) secara teknis masih bisa mendekripsi. End-to-end butuh kunci per perangkat dan tidak cocok dengan login lewat Gudang di banyak perangkat.
- Route chat diberi `PrivateNoStore` (no-store, no-referrer, noindex). User nonaktif tidak bisa membuka chat lagi.

## Balas, data tertaut, dan pesan suara di chat (2026-12-03)

**Masalah.** Chat dipakai untuk evaluasi kerja, tetapi pesan tidak menunjuk pesan atau data mana yang dibahas. Rekan juga ingin mengirim pesan suara tanpa membebani kuota dan disk.

**Keputusan.**

- Reply = `reply_to_id` di percakapan yang sama, kutipan + lompat ke pesan asli.
- Data dibahas = `ref_type`/`ref_id` dengan daftar objek yang sama seperti Diskusi (`CommentSubjects`), dimulai dari tombol **Bahas via chat**. Hak lihat mengikuti objeknya: pengirim harus berhak; penerima tanpa hak hanya melihat jenisnya. Data menempel di satu pesan; balasan membawa label topiknya. Tautkan data dari dalam chat (cari tagihan dsb.) belum dibuat.
- Pesan suara dikompres **saat merekam** (Opus 16 kbps mono, ±105 KB/menit) karena server tanpa ffmpeg. Server memeriksa format, durasi, dan bitrate (menolak rekaman tak terkompres), lalu menyimpan terenkripsi seperti gambar. Batas 5 menit / 1,5 MB.

## Keterangan tagihan belum dibayar di kwitansi (2026-12-03)

**Masalah.** Pelanggan sering tidak tahu masih punya tagihan lain setelah membayar satu bulan.

**Keputusan.** Kwitansi kasir, admin (58mm), dan kolektif (web) menampilkan blok *Tagihan belum dibayar* dari `App\Services\Receipts\UnpaidBillingsSummary`: semua tagihan `unpaid` pelanggan, sisa = sisa sistem dikurangi setoran kolektif yang masih *pending* (uangnya sudah di tangan petugas), urut periode, maks. 6 baris lalu "+N tagihan lain", plus total. Dihitung **saat kwitansi dibuka/dicetak**, sehingga cetak ulang memakai kondisi terbaru dan mencantumkan waktu "per …" (Asia/Jakarta). Bila tidak ada, tertulis "Tidak ada tagihan lain yang belum dibayar". App Offline menghitungnya saat transaksi disimpan dari data unduhan terakhir (alokasi ke tagihan terlama, sama dengan server) dan mencetaknya lewat `escpos.js`; transaksi lama tanpa data ini dicetak tanpa blok. Hanya informasi, tidak mengubah nominal tagihan.

## Rating pelanggan semu 1–10 (2026-12-03)

**Masalah.** Saat ada gangguan jaringan atau antrean tiket teknisi, belum ada dasar untuk memilih pelanggan yang didahulukan. Ke depan juga dibutuhkan daftar kandidat undian berhadiah. Data ini akan diambil web teknisi, yang merupakan aplikasi terpisah.

**Keputusan.**

- Rating dihitung otomatis dari data Billing yang sudah ada, bukan diisi manual. Komponen dan bobotnya: ketepatan bayar 30, tunggakan saat ini 25, lama berlangganan 15, nilai paket 10, riwayat suspend 10, janji bayar ke kolektif 5, bayar mandiri (bukan ditagih petugas) 5. Skor = 1 + round(mentah × 9 / 100). Bobot, ambang, dan versi rumus ada di `config/rating.php`. Setiap baris menyimpan `formula_version`.
- Disimpan di tabel turunan `customer_ratings` (1 baris per pelanggan), **bukan** kolom di `customers`. Tabel ini boleh dikosongkan dan dihitung ulang kapan saja. Rating murni penanda: tidak mengubah nominal tagihan, status layanan, suspend, atau notifikasi, dan tidak ditampilkan ke pelanggan.
- Pelanggan terarsip/blacklist, prospek, dan layanan pending/terminated **dikecualikan** (tidak punya baris; barisnya dihapus saat hitung ulang). Dikecualikan dipilih alih-alih ditandai karena pelanggan terarsip bukan lagi pelanggan aktif yang dilayani teknisi atau ikut undian. API tetap menyaring arsip walau barisnya belum dibersihkan.
- Hanya pembayaran sah yang dihitung. Setoran kolektif pending tidak dihitung, sesuai aturan pending ≠ lunas. Tagihan saldo awal tidak dinilai ketepatannya (tanggalnya berasal dari pembukuan lama), tetapi tetap dihitung sebagai tunggakan.
- Dihitung harian 04:00 WIB lewat `customers:rate` (idempoten, upsert per pelanggan, per 500 pelanggan dengan query agregat). Tidak dihitung ulang seketika setiap ada pembayaran, karena prioritas teknisi tidak membutuhkan ketelitian per menit dan cara ini menghindari beban di jalur pembayaran.
- Kandidat undian: skor ≥ 8, layanan aktif, tanpa tagihan lewat jatuh tempo, berlangganan ≥ 3 bulan. Endpoint boleh melonggarkan skor dan lama langganan, tetapi syarat aktif dan tanpa tunggakan tidak bisa dilonggarkan.
- Akses lewat API v1 baca-saja dengan permission baru `customer-ratings.view` (admin & operator). Permission ini ikut hak bawaan `X-API-Key` (`*.view`), sehingga web teknisi bisa memakai API key server-to-server. Respons menyertakan alamat, HP, dan koordinat pelanggan karena teknisi membutuhkannya di lapangan. Kolektif dan kasir tidak mendapat permission ini.
- Belum ada UI admin, override manual, atau sinyal dari tiket gangguan. Aplikasi teknisi belum mengirim data ke Billing.

Detail: [modules/CUSTOMER-RATING.md](modules/CUSTOMER-RATING.md).

## No. HP customer boleh kosong & boleh sama (2026-12-04)

**Masalah.** Di lapangan satu nomor WhatsApp sering dipakai beberapa pelanggan (satu keluarga, pemilik beberapa rumah/kios, pengelola), dan sebagian pelanggan tidak punya nomor. Aturan wajib + unik memaksa admin memakai nomor palsu.

**Keputusan.** `phone` di form, API, dan impor Excel menjadi opsional dan tidak dicek unik. Migration `2026_12_12_100000_make_customer_phone_optional_and_not_unique` menghapus indeks unik `customers.phone` dan membuat kolomnya nullable. NIK dan NPWP tetap unik. Dampak: pelanggan tanpa No. HP tidak menerima WhatsApp dan tidak bisa diundang ke portal; login portal dengan No. HP yang dipakai lebih dari satu akun ditolak (pakai kode pelanggan). Nilai `DUMMY-<id>` dari pembersihan 2026-11-30 tidak diubah otomatis; admin bisa mengisi nomor aslinya (nilai lama ada di audit log).

## Status Online/Offline PPPoE di Pemetaan (2026-12-05)

**Masalah.** Pelanggan yang interface `<pppoe-NAMA>`-nya *running* di MikroTik tampil *Offline* di Jaringan → Pemetaan PPPoE. Penyebabnya: (1) saat layanan dipetakan, `ppp_online` di-set `false` dan baru diisi ulang oleh `network:health` (tiap 5 menit) atau `network:sync` (tiap 15 menit); (2) bila scheduler tidak berjalan (heartbeat kosong), status itu tidak pernah diperbarui dan halaman tidak memberi tanda bahwa datanya basi; (3) pencocokan nama sesi ↔ pemetaan harus persis sama.

**Keputusan.**

- Sumber status online tetap `/ppp/active` (setiap sesi aktif = satu interface dinamis `<pppoe-NAMA>` running), tidak membaca `/interface`. Field `name`, `address`, `uptime` sama di ROS6 dan ROS7.
- `PppoeMappingService::map()` ikut membaca `/ppp/active` untuk secret itu (hanya baca) dan langsung mengisi `ppp_online`, `ppp_address`, `ppp_uptime`. Bila pembacaan sesi gagal, pemetaan tetap tersimpan dan status menunggu health check.
- Pencocokan sesi: cocok persis dulu, lalu cocok longgar lewat `PppoeService::nameKey()` (trim, huruf kecil, buang pembungkus `<pppoe-…>`). Cocok persis selalu menang agar dua secret yang hanya beda huruf tidak tertukar.
- `network:sync` kini juga mengisi `network_routers.last_checked_at` karena ikut menyegarkan status online.
- Pemetaan PPPoE (web) menampilkan "Dicek dd/mm HH:MM" berwarna kuning bila health check router terakhir lebih dari 15 menit lalu; API mapping menambah `online_checked_at` dan `online_status_stale`. Tidak ada kolom baru.

## Monitoring client jaringan & notifikasi gangguan (2026-12-06)

**Masalah.** Fitur jaringan hanya menunjukkan status online per pemetaan. Belum bisa melihat client mana yang down per router atau per desa, notifikasi router mati hanya ke Telegram admin tanpa kabar pulih, dan belum ada API untuk web monitoring Telegram.

**Keputusan.**

- **Yang dipantau**: hanya layanan yang sudah dipetakan, status `active`, pelanggan tidak terarsip, secret ada, tidak disabled, dan tidak memakai profil isolir. Tidak ada tanda "jangan dipantau" per pelanggan (atas keputusan pemilik: cukup pemetaan yang menentukan).
- **Status client** (`ServiceConnection::monitorState()`): `online`, `reconnecting` (< `NETWORK_CLIENT_DOWN_GRACE_MINUTES`, default 5), `down`, `never_online`, `unknown` (router mati/nonaktif, supaya satu router mati tidak membuat ratusan client "down"), `not_monitored`. Kolom baru `ppp_last_seen_at`, `ppp_down_since`, `ppp_down_event_id`.
- **Riwayat** di `network_monitor_events` (`client` / `router` / `area`, dengan `started_at`, `ended_at`, durasi, `end_reason`), dipangkas 90 hari setelah selesai. Riwayat client dibuka setelah masa tenggang lewat dan ditutup saat online lagi (`up`), saat disuspend/diisolir (`excluded`), atau saat pemetaan diubah/dilepas (`unmapped`).
- **Pengelompokan desa** memakai `customers.village` yang dinormalkan sama seperti PIC desa kolektif (`CollectionVillagePic::keyFor`: trim, spasi ganda, huruf kecil). Kosong = "Tanpa desa".
- **Notifikasi** lewat `NetworkAlertService` ke dua kanal: Pusat Notifikasi web (user ber-permission `network.view` / `network.monitoring.view`, termasuk superadmin) dan Telegram grup jaringan (`telegram_network_chat_ids`, kosong = chat admin). Yang dikirim: router down (> `NETWORK_OFFLINE_ALERT_MINUTES`), router pulih (dengan lama gangguan), dugaan gangguan massal per desa / per router (≥ `NETWORK_OUTAGE_MIN_CLIENTS` = 3 **dan** ≥ `NETWORK_OUTAGE_MIN_PERCENT` = 30% client terpantau yang statusnya diketahui), dan pulihnya. Client yang down sendiri **tidak** dikirim per orang supaya Telegram tidak banjir; cukup tampil di web dan API. Gangguan area tidak dianggap pulih selama ada client berstatus `unknown` di grup itu.
- `network:health` dijalankan **tiap 2 menit** (sebelumnya 5) agar notifikasi "10 menit" tidak molor sampai ±15 menit. Pengecekan tetap hanya membaca router.
- **Halaman** Jaringan → Monitoring Client (live 30 detik) dan **API** `GET /api/v1/network/monitoring/{summary,routers,groups,clients,events}` hanya membaca database. Permission baru `network.monitoring.view` (admin & operator; ikut hak bawaan X-API-Key `*.view`) agar akun/API key monitoring tidak perlu akses jaringan lainnya. Data pelanggan di API dibatasi: nama, alias, kode, no. layanan, desa, PPPoE, IP.
- Badge menu "Monitoring Client" memakai versi SQL (`ServiceConnection::scopeMonitoredDown`) dari status `down` agar tidak memuat semua client.

## Format kode pelanggan diatur admin (2026-12-06)

**Masalah.** Kode pelanggan selalu `CUS` + id 6 digit (`CUS000123`): terlihat polos dan langsung menunjukkan jumlah pelanggan.

**Keputusan.** `App\Services\Customer\CustomerCodeGenerator` membuat kode dari pengaturan grup `customer` di menu Konfigurasi: prefix (huruf/angka, maks. 10), pola dengan token `{PREFIX}` `{TAHUN}` `{TH}` `{BULAN}` `{NOMOR}` (wajib satu `{NOMOR}`), jumlah digit 3–10, nomor awal, dan pengulangan nomor (tidak pernah / tahunan / bulanan). Kode dibuat huruf besar dan dibatasi 30 karakter (batas login portal). Nomor urut disimpan di tabel `code_sequences` per periode reset dan dikunci (`lockForUpdate`) di transaksi pembuatan customer, jadi input bersamaan tidak mendapat nomor sama; kode yang sudah ada (termasuk arsip) dilewati. Migration mengisi nomor terakhir = id customer terbesar sehingga format bawaan melanjutkan penomoran lama. Kode pelanggan yang sudah ada **tidak** diubah, karena dipakai untuk login portal, kwitansi, saldo awal, dan pencarian. Halaman Konfigurasi menampilkan pratinjau kode berikutnya yang ikut berubah saat isian diubah.

## User nonaktif tidak bisa login & tidak menerima notifikasi (2026-12-07)

**Masalah.** Status user (`users.status`, disinkronkan dari Gudang) hanya dicek sesudah login: login dengan akun nonaktif sempat berhasil lalu dikeluarkan di request berikutnya, token API baru ditolak setelah cache validasi (5 menit) habis, dan notifikasi tetap bisa masuk ke akun nonaktif.

**Keputusan.** `User::isActive()` / scope `active()` (status `aktif`, tidak peka huruf besar-kecil) menjadi satu-satunya aturan. `ApiAuthService::authenticate()` menolak akun nonaktif dengan `AccountInactiveException` setelah sinkron dari Gudang dan langsung mencabut token Gudang yang baru terbit; web menampilkan "Akun Anda nonaktif…", API login membalas `403`. `userFromToken()` ikut mengecek status lokal sehingga token lama langsung ditolak, dan `EnsureGudangSessionValid` mengeluarkan sesi web yang masih terbuka. Semua notifikasi in-app lewat `NotificationCenter::send()`, yang kini hanya menulis untuk user aktif (penerima approval memang sudah difilter). Telegram/WhatsApp tidak dikirim ke akun user (hanya ke chat ID grup di Konfigurasi dan ke pelanggan), jadi tidak terpengaruh. Akun yang diaktifkan lagi di Gudang bisa langsung login kembali; notifikasi selama nonaktif tidak dikirim ulang.

**Pilihan user (2026-12-07).** User nonaktif juga hilang dari semua inputan/pilihan: kandidat & daftar petugas kolektif (`CollectorService::ineligibleReason()` menolak akun nonaktif, sehingga ikut menyaring pilihan penugasan, PIC desa, target laporan, dan menolak `appoint`/`assign`), mention, lawan chat, dan daftar Akses User (bawaan hanya aktif, filter Status `aktif`/`nonaktif`/`semua`; role akun nonaktif hanya bisa dicabut). Yang sengaja **tidak** disaring karena bersifat riwayat: filter user di Audit Log, filter kasir di laporan kas, filter petugas di peta lokasi, serta nama di riwayat penugasan/pembayaran/komentar.

## Landing: editor teks kaya & sanitasi HTML (2026-12-07)

**Masalah.** Isi berita, deskripsi layanan/promo, dan info tambahan paket hanya teks biasa: admin tidak bisa membuat judul, daftar, tautan, tabel, atau menyisipkan gambar. Situs publik juga terlalu panjang dan kurang rapi di layar HP.

**Keputusan.**

- **Editor: TinyMCE 7.9.3 community, self-hosted** di `public/vendor/tinymce/` dengan `license_key: 'gpl'` (lisensi GPL-2.0-or-later). Dipilih karena lengkap (tabel, gambar, tempel dari Word) dan bisa dipakai tanpa API key/cloud. Versi 8 tidak dipakai karena lisensinya beralih ke syarat Tiny ("SEE LICENSE"), sedangkan 7.x murni GPL. Hanya plugin yang dipakai yang disalin. Antarmuka berbahasa Inggris (paket bahasa Indonesia tidak ikut, agar tidak menambah lisensi pihak ketiga).
- **Sanitasi di server dengan HTMLPurifier** (`ezyang/htmlpurifier`, LGPL), bukan sanitizer buatan sendiri, karena parser dan whitelist-nya sudah teruji. Dibungkus `Landing\Support\RichText` dan dijalankan **dua kali**: saat simpan (FormRequest web & API) dan saat tampil. Daftar tag/atribut yang diizinkan sama di editor (`valid_elements`) dan server; server tetap yang menentukan.
- **Kompatibel ke belakang:** teks lama tanpa tag HTML tidak diubah di database; ditampilkan sebagai paragraf yang di-escape dan dikonversi ke `<p>` saat dibuka di editor. Deteksi HTML hanya mengenali nama elemen HTML yang dikenal, jadi teks seperti `harga <promo>` tetap dianggap teks biasa.
- **Gambar editor** lewat endpoint sendiri (`landing.admin.editor-images.store`) dengan aturan `ImageStore` yang sama, disimpan di `landing/editor/...`, dan direferensikan dengan URL relatif `/storage/...` supaya benar di domain Billing maupun `LANDING_DOMAIN`. Gambar yang tidak jadi dipakai tidak dibersihkan otomatis (belum ada pelacakan pemakaian; volumenya kecil).
- Field pendek (ringkasan, tagline, keterangan penggunaan, pesan WA) sengaja tetap teks biasa. Nama, kecepatan, dan harga paket tetap dari Billing.
- **Tampilan publik** tetap Blade + CSS/JS polos tanpa build step; perubahan ditaruh sebagai lapisan di akhir `site.css` (lihat LANDING.md bagian 2).

**Tambahan (2026-12-07): pratinjau konten.** Pratinjau dibuat dari isian form yang dikirim ke server (tab baru) dan dirender dengan view situs publik yang sama, bukan pratinjau di dalam halaman admin, agar hasilnya identik dengan yang tayang (CSS, layout, harga dari Billing). Tidak ada draf/rekaman yang disimpan; gambar baru hanya ditampilkan sebagai data URI. Mode HP memakai iframe 390 px berisi salinan halaman yang sama, sehingga media query mobile benar-benar berlaku. Sekalian, URL gambar landing dibentuk dari host yang dibuka (`asset()`), bukan `APP_URL`.

## Layanan dedicated, mitra & revenue share (2026-12-08)

**Masalah.** SKYTAMA punya pelanggan dedicated internet yang harganya hasil kesepakatan sales (dua pelanggan 200 Mbps bisa beda harga), dengan rincian harga berisi biaya admin (persen) dan pajak BHP USO, bisa upgrade dengan harga tertentu, tidak memakai PPPoE, dan perlu dipantau lewat IP dengan prioritas tiket tinggi. Ada juga **mitra/reseller** (mis. ambil 300 Mbps lalu dijual sendiri) yang mendapat cashback di luar invoice.

**Keputusan (dikonfirmasi pengguna).**

- **Jenis layanan di katalog** (`service_catalogs.service_type`): `broadband` | `dedicated` | `mitra`. Mitra = dedicated + cashback; cukup satu paket "Mitra" karena bandwidth & harga diisi per pelanggan (agar katalog/layanan tidak penuh varian mitra). Jenis katalog terkunci setelah paketnya dipakai.
- **Harga** = harga pokok kesepakatan + komponen (`customer_services.base_price`, `price_components`), dihitung `DedicatedPricing`. Rumus bawaan pengguna: *admin = pokok × % admin*, *BHP USO = pokok × % BHP USO*, total = pokok + admin + BHP USO. Pengguna juga minta "rumus custom per layanan", jadi komponen bisa ditambah/diubah: persen dari pokok / subtotal / komponen lain, atau nominal tetap. Persen bawaan global di Konfigurasi (`dedicated_admin_fee_percent` = 0, `dedicated_bhp_uso_percent` = 1,75) dan bisa diubah per pelanggan. Nominal persen dibulatkan ke rupiah. **Tanpa PPN.**
- Total disimpan di `monthly_price`, jadi **mesin tagihan tidak diubah**: generate, tagihan awal, prorata, prepaid/postpaid, suspend/restore, deposit tetap sama. Rincian dicatat di `billings.price_breakdown` untuk detail & invoice.
- **Upgrade/downgrade** lewat Ubah Paket yang sudah ada (harga pokok & bandwidth baru; upgrade prorata selisih dari tanggal efektif, downgrade siklus berikutnya). Riwayat: `service_package_changes.from_speed/to_speed/from_breakdown/to_breakdown`.
- **Isolir:** dedicated/mitra tidak dipetakan ke PPPoE (ditolak) dan **dikecualikan dari Review Suspend**; suspend/putus manual oleh admin (status Billing saja).
- **Monitoring IP** dari server billing (`IpProbe`): perintah sistem `ping` (array argumen, tanpa shell, hanya alamat IP valid; Debian tidak butuh root), atau TCP connect ke port bila ICMP diblokir. `network:ping-dedicated` tiap menit, paralel (`Process::pool`, konkurensi 20). Kolom `service_connections.monitor_method/monitor_port/ip_*`. Down setelah gagal ≥ 3 menit (`DEDICATED_DOWN_GRACE_MINUTES`) → `network_monitor_events` kind `client`, `group_type` `dedicated`, `details.priority` `high`. Router tidak dibaca untuk fitur ini.
- **Prioritas:** API monitoring memberi `type` (`pppoe`/`dedicated`) dan `priority` (`high` untuk dedicated/mitra, selain itu `normal`) pada client dan event, plus filter `priority`/`type`. **Tanpa notifikasi per pelanggan** (pilihan pengguna, sejalan aturan monitoring sebelumnya); dedicated tidak ikut deteksi gangguan area.
- **Revenue share mitra:** cashback per bulan diisi manual per pelanggan mitra + tanggal cair. Dokumen `revenue_shares` dibuat saat tagihan mitra **lunas** (satu per tagihan, terpisah dari invoice, tidak mengurangi tagihan); admin bisa ubah nominal/tanggal lalu menandai dicairkan. Tagihan batal lunas → revenue share yang belum cair batal otomatis. Permission baru `revenue-shares.view` / `revenue-shares.manage` (admin).
- **Asumsi yang perlu dikonfirmasi bila berbeda:** tanggal cair dihitung dari tanggal lunas (bukan akhir periode); cashback memakai nominal layanan saat tagihan lunas (perubahan nominal tidak mengubah dokumen lama).

**Revisi mitra reseller (2026-12-08, permintaan pengguna).** Versi pertama memperlakukan mitra seperti pelanggan biasa (paket "Mitra" di katalog, harga tetap per bulan lewat generate) dan pengguna tidak menemukan menu mitra maupun tempat menghitung admin + BHP USO. Keputusan pengguna:

- **Menu sendiri "Mitra Reseller"** (Daftar Mitra + Revenue Share), permission `mitras.view` / `mitras.manage`. Hanya **satu layanan sistem "Mitra Reseller"** (katalog `service_type = mitra`, kode `MITRA`, dibuat otomatis oleh `MitraService::package()`), disembunyikan dari halaman katalog, paket, daftar layanan, form layanan biasa, Ubah Paket, dan landing. Katalog jenis `mitra` tidak bisa dibuat dari form katalog.
- **Harga pokok diisi tiap bulan** (total penjualan mitra bulan itu, bisa beda tiap bulan), bukan harga tetap. Invoice = pokok + komponen tarif mitra (biaya admin %, BHP USO %, komponen lain; per mitra, bawaan dari Konfigurasi). `BillingService::billMitra()` membuat satu invoice per mitra per periode (snapshot satu bulan kalender penuh, `price_breakdown`), lalu kompensasi/saldo deposit diterapkan seperti tagihan lain; `reviseMitra()` mengubah nominal selama belum ada pembayaran. `customer_services.monthly_price` mitra = 0 dan `base_price` kosong.
- Mitra **tidak ikut** generate bulanan, tagihan awal/prorata, prorata suspend/restore/tagihan akhir (`ServiceBillingLifecycle` melewati mitra), dan Review Suspend. Pembayaran invoice mitra lewat alur pembayaran biasa; monitoring IP mitra tetap (priority high).
- **Data mitra diisi langsung** di menu Mitra (nama, PIC, HP, email, alamat), bukan memilih pelanggan SKYTAMA; pelanggan milik mitra akan dikelola di project terpisah. Agar invoice, pembayaran, kasir, dan deposit tetap memakai alur yang sama, mitra disimpan sebagai baris `customers` dengan `is_mitra = true` (kode `MTR00001`, kolom wajib `nik` diisi kode yang sama). Baris ini disembunyikan dari menu Pelanggan, arsip, pilihan pelanggan di form layanan, API `/customers`, rating pelanggan, dan penugasan penagihan kolektif (invoice mitra ditagih admin); halaman detail/ubah pelanggannya diarahkan ke menu Mitra.
- **Akun Gudang ber-role `mitra` = mitra di Billing, bukan staf.** Akun ini tidak diberi role Billing (Akses User menolak dan menampilkan label *Mitra* + tombol *Daftarkan sebagai Mitra*; `User::hasBillingAccess()` selalu false). Admin menautkannya saat mendaftarkan / mengubah mitra (`customers.mitra_user_id`, unik: satu akun satu mitra; data nama/email/HP/alamat terisi dari Gudang). Setelah login, middleware `billing.access` mengarahkan akun mitra ke **Halaman Mitra** (`/akun-mitra`, hanya baca: tarif, bandwidth, status IP, invoice & cetak invoice, cashback); API `GET /api/v1/mitra/me`. Endpoint lain → 403.
- **Akun mitra yang belum pernah login tetap bisa ditautkan** (permintaan owner 2026-12-15). User lokal biasanya baru dibuat saat login, jadi dulu admin harus menunggu mitra login dulu. Kini `ApiAuthService::syncMitraAccounts($token)` mengambil `GET /api/get-user-mitra` Gudang (v1.9.2) dengan token admin yang sedang login dan menyalin tiap akun lewat `syncUser` (sama seperti login, tanpa sesi / akses). Dipanggil di form tambah / ubah Mitra Reseller (`MitraController@create/edit`) dan Akses User (`UserAccessController@index`). Sekali per 5 menit (cache `gudang_mitra_sync`); Gudang lama (404) / mati / token ditolak = diam, daftar lokal seperti dulu. Hanya akun ber-role `mitra` yang disalin. API `POST/PUT /mitras` tidak memanggilnya (pemanggil API tetap memakai id user lokal). Test: `tests/Feature/Finance/MitraAccountSyncTest.php`.
- **Mitra bayar di akhir** (permintaan pengguna 2026-12-09: "admin hitung di bulan sebelumnya, untuk tagihan di bulan berikutnya"): input bulan = bulan pemakaian, hanya bila bulan itu sudah selesai (SLA & upgrade baru pasti setelah bulan selesai); invoice masuk periode tagihan bulan berikutnya (nomor & jatuh tempo bulan itu), sedangkan `period_start/end` tetap bulan pemakaian. Satu set invoice per periode tagihan = satu per bulan pemakaian.
- **Riwayat bandwidth bisa dikoreksi, invoice bisa di-take down** (permintaan pengguna 2026-12-09): riwayat dikunci per bulan yang sudah ber-invoice aktif (mengubahnya membuat invoice lama tidak cocok); untuk mengoreksi bulan itu, invoice di-take down dulu. Take down = batalkan **semua** invoice mitra bulan itu (internet + pokok berpasangan, cashback dihitung dari keduanya), hanya bila belum ada pembayaran / alokasi saldo, disetujui pemegang permission baru `mitras.invoices.takedown` (tidak diberikan ke admin; superadmin otomatis, owner diberi lewat Peran). Pengaju yang memegang izin itu langsung dijalankan (tetap tercatat). Lewat API butuh token pengguna. Setelah invoice dibuat, bulan berikutnya ditawarkan "pakai hitungan sebelumnya" (salin baris terakhir ke tanggal 1) atau upgrade / harga baru; tanpa aksi pun baris terakhir tetap berlaku.
- **Portal mitra: bayar manual + diskusi tagihan** (permintaan pengguna 2026-12-09): mitra membayar dengan transfer lalu mengirim **konfirmasi + bukti** (bank asal & rekening tujuan); pembayaran baru tercatat setelah admin (`payments.create`) mencocokkan mutasi, agar bukti palsu / salah nominal tidak langsung melunasi. "Chat" mitra = **diskusi per tagihan** memakai sistem komentar yang sudah ada (bukan chat privat), supaya pertanyaan / negosiasi melekat ke invoice dan bisa dibaca semua pengelola mitra; akun mitra tidak bisa mencari / me-mention staf.
- **Satu tagihan + rincian internet sebagai informasi** (penjelasan pengguna 2026-12-09, menggantikan poin "dua invoice" di bawah): yang dibayar mitra hanya **invoice 1 = pokok + admin + BHP USO** (contoh 11.575.000). **Invoice 2 = rincian tagihan internet** (bandwidth prorata − SLA + admin + BHP USO yang sama, contoh 8.715.000) hanya informasi ke mitra: disimpan di `price_breakdown.internet` invoice 1 dan dicetak sebagai lampiran, bukan baris `billings` (tidak masuk piutang / Kasir / penagihan). **Cashback = invoice 1 − invoice 2** (contoh 2.860.000), revenue share dibuat saat invoice 1 lunas. Kolom `billings.invoice_part` dibuang lagi; pokok wajib > 0.
- ~~**Dua invoice per bulan**~~ (diganti poin di atas) (kasus nyata pengguna 2026-12-09, menggantikan rumus satu invoice di bawah): (1) **tagihan internet** = baris per bandwidth berlaku, mis. "Internet Dedicated 275Mbps 1 Oktober - 23 Oktober 2026" = 275 × harga/Mbps × 23 / 30, pembagi 30 (Konfigurasi `mitra_prorate_days`, 0 = jumlah hari bulan itu) sesuai invoice manual pengguna (5.481.667 / 1.470.000 / 280.000), dikurangi potongan SLA, ditambah biaya admin + BHP USO yang dihitung dari pokok; (2) **tagihan pokok** = pokok apa adanya, **tanpa prorata**. Disimpan sebagai dua baris `billings` di periode yang sama: kolom baru `invoice_part` (`main` / `mitra_pokok`), indeks unik jadi (periode, layanan, bagian). Harga per Mbps juga tercatat per tanggal berlaku (contoh pengguna: 26.000 lalu 21.000). **Cashback = tagihan pokok − tagihan internet** (rumus pengguna "tagihan − (harga internet × bandwidth + admin + BHP USO)" dengan tagihan = pokok), minimal 0; revenue share dibuat saat kedua invoice lunas. Jam gangguan tidak lagi diisi otomatis dari monitoring (langsung memotong tagihan), hanya disarankan. Data mitra dev dikosongkan (masih uji coba).
- ~~**Cashback dihitung, bukan nominal tetap**~~ (diganti poin di atas) (revisi pengguna 2026-12-08: "cashback jangan dibuat default"). Rumus pengguna: *cashback = tagihan − (harga internet/Mbps × bandwidth diambil + admin + BHP USO)*. Admin + BHP USO = nominal yang sama di invoice, jadi cashback = harga pokok − biaya internet (minimal 0). Harga per Mbps **per mitra** (`customer_services.price_per_mbps`, bawaan Konfigurasi `mitra_price_per_mbps`). Bandwidth bisa kena prorata: (1) **upgrade** dicatat dengan tanggal berlaku di `mitra_bandwidth_changes` (satu baris per tanggal) → biaya internet = Σ segmen per hari; hari sebelum mitra mulai tidak dihitung; (2) **SLA**: admin mengisi jam gangguan di form invoice (saran dari riwayat monitoring IP `network_monitor_events` kind `client`), biaya internet × (1 − jam / (hari × 24)). Hasilnya disimpan di `billings.price_breakdown.cashback` (`MitraCashback`) dan dihitung ulang saat nominal invoice diubah; `RevenueShareService::accrue` memakai angka itu. Kolom lama `cashback_amount` tidak dipakai mitra lagi (selalu null).


## Rekening tujuan transfer & persiapan API mutasi bank (2026-12-09)

**Masalah.** Pengguna ingin mengambil data mutasi transfer dari bank (API mutasi) dan mencocokkannya otomatis dengan pembayaran di Billing. Pembayaran transfer sudah menyimpan **bank asal** (pengirim), tetapi belum menyimpan **rekening perusahaan mana** yang menerima uang, padahal mutasi diambil per rekening.

**Keputusan.**

- **Tabel sendiri `company_bank_accounts`, bukan grup Konfigurasi.** Alasan: pembayaran perlu merujuknya dengan FK (id stabil untuk pencocokan, tidak bisa terhapus selama dipakai — `restrictOnDelete`), daftarnya bisa banyak dengan status aktif/nonaktif & urutan, dan API mutasi nanti cukup memetakan satu rekening bank ke satu id. Konfigurasi key-value tidak cocok untuk daftar yang dirujuk transaksi. Permission baru `bank-accounts.manage` (default admin), menu *Master Data → Rekening Perusahaan*.
- **Tanpa snapshot teks di pembayaran.** Integritas dijaga dengan mengunci bank & nomor rekening setelah rekening dipakai (nama/keterangan/urutan/status tetap bisa diubah); rekening lama dinonaktifkan, bukan diubah.
- **Kolom `destination_account_id` nullable** di `payments`, `customer_deposits`, `collection_receipts`. Pembayaran lama tetap valid; tidak mengubah nominal atau status tagihan.
- **Wajib vs opsional (dipilih pengguna):** untuk transfer baru, rekening tujuan **wajib selama ada minimal satu rekening aktif** (sebelum admin mendaftarkan rekening, operasional tidak terblokir). Setoran **petugas kolektif** (web & offline) **opsional**; admin bisa melengkapinya lewat Ubah Info setelah disahkan. Ubah Info boleh mempertahankan rekening nonaktif yang sedang dipakai, tetapi tidak memilih rekening nonaktif lain. Kasir loket hanya tunai, jadi tidak berubah.
- **Kelebihan bayar** mewarisi rekening tujuan ke pembayaran tagihan lain & deposit `overpayment`; satu transfer pelanggan bisa menjadi beberapa baris dengan tanggal, rekening & referensi sama — pencocokan mutasi memakai jumlahnya.
- **Belum ada integrasi penyedia mutasi pihak ketiga.** Yang disiapkan: `GET /api/v1/payments/transfers` (wajib rentang tanggal ≤ 92 hari; filter rekening tujuan / `none`, `date_field` tanggal bayar / tanggal transfer, status verifikasi) berisi pembayaran & deposit transfer dengan rekening tujuan, nominal, tanggal, bank & rekening pengirim, referensi, plus rekap per rekening; `GET /api/v1/bank-accounts`; filter `destination_account_id` di `GET /payments` dan Laporan Pembayaran. Penandaan cocok tetap lewat verifikasi yang ada (`POST /payments/{id}/verify`).

## Biaya admin payment gateway & uang bersih untuk finance (2026-12-10)

**Masalah.** Website finance butuh uang yang benar-benar diterima dari payment gateway (sudah dipotong biaya admin) dan besar biaya adminnya. Kolom `online_payments.fee` ada, tetapi hampir selalu kosong: callback Duitku (jalur utama pelunasan) tidak membawa biaya admin, hanya API cek status yang membawanya. Uang bersih dan tanggal pencairan (`settlementDate` dari callback) juga belum tersedia lewat API.

**Keputusan.** Kolom baru `online_payments.net_amount`, `fee_source` (`gateway`/`manual`), `fee_checked_at`, `settlement_date`. Biaya admin diambil dari API cek status Duitku oleh perintah terjadwal `payments:sync-gateway-fees` (menit 15 & 45, maks. 20 transaksi, tiap transaksi dicoba paling sering 6 jam sekali selama 30 hari, dipisah dari `payments:sync-online` karena batas frekuensi API Duitku). Bila Duitku tidak mengembalikan biaya, admin mengisinya manual (web & `PUT /online-payments/{id}/fee`, diaudit). Uang bersih bergantung pada siapa yang menanggung biaya di akun Duitku: `DUITKU_FEE_BEARER=merchant` (bawaan, `net = nominal − biaya`) atau `customer` (`net = nominal`). Nilai uang bersih disimpan saat biaya diketahui agar tidak berubah bila setelan diganti kemudian. Website finance membaca `GET /payments/gateway` (perm `payments.view`, API key hanya-baca bisa), yang memisahkan transaksi dengan biaya belum diketahui (`fee_known: false`, tidak ikut total biaya/bersih). Pelunasan tagihan tidak berubah: tagihan tetap dilunasi sebesar nominal yang dibayar pelanggan. Mutasi bank tetap diinput manual oleh admin (tidak ada integrasi API mutasi bank).

## Koneksi API dari web & klien API per project (2026-12-10)

**Masalah.** Billing terhubung ke banyak sistem (Fonnte, Telegram, Duitku; Gudang untuk login) dan datanya diambil web lain (web teknisi, web finance). Semua alamat & kredensial ada di `.env`, sehingga perubahan butuh akses server; dan hanya ada **satu** API key server-to-server (`BILLING_API_KEY`) yang dipakai bersama, tanpa tahu project mana yang mengakses dan tanpa izin berbeda per project.

**Keputusan.**

- **Tabel `integration_settings` (satu baris per field), bukan grup `configurations`.** Rahasia perlu dienkripsi & disamarkan, field perlu dipetakan ke key `config()` yang sudah dipakai kode, dan tabel `configurations` dikelola permission `configurations.manage` (admin), sementara koneksi ini khusus superadmin. Daftar field ada di kode (`App\Support\Integrations`), bukan di DB.
- **Menimpa `config()` saat runtime**, tidak mengubah kode pemakai: `IntegrationServiceProvider` (provider pertama) menerapkan nilai web di setiap boot dari cache `integration_settings:v1` (isi cache tetap terenkripsi, di-flush saat simpan). `config:cache`/`optimize` dilewati agar nilai web & rahasia tidak ikut dibekukan ke file. Tabel/cache belum ada → `.env`. Field kosong = `.env` (nilai `.env` disimpan sebagai snapshot saat boot).
- **Rahasia** dienkripsi `Crypt` (APP_KEY), tidak pernah dikirim balik ke form/API (hanya `has_web_secret` & tampilan tersamar), audit hanya `[rahasia baru]`.
- **Gudang tetap di `.env` (keputusan pengguna).** Sempat dibuat: Gudang bisa diatur dari web + halaman `/setup/gudang` berkode server. Dibatalkan karena koneksi pertama ke Gudang selalu disiapkan programmer, jadi tidak perlu campur tangan user — dan menghindari risiko alamat login diarahkan ke "Gudang palsu". `services.gudang.*` hanya dibaca dari `.env`; menu Koneksi API mencakup WhatsApp, Telegram, Duitku.
- **Klien API per project (`api_clients`).** Key `skb_` + 48 acak, disimpan SHA-256 (lookup langsung by hash, unik), ditampilkan sekali. Izin per project (bawaan hanya baca) dipasang middleware `AuthenticateApi` ke atribut request `api_permissions`, dipakai `RequirePermission`; atribut lama `api_key_principal` tetap di-set sehingga semua pembatasan "bukan untuk API key" yang ada tetap berlaku. Whitelist IP/CIDR opsional (`IpUtils`). Pemakaian: `last_used_at/ip` (ditulis paling sering 1×/menit), audit mencatat aktor `API <nama> (<kode>)`. Tidak ada log per request (volume besar; audit + terakhir dipakai dianggap cukup).
- **Key `.env` lama tetap berlaku** sebagai cadangan (dicek setelah key project) agar integrasi yang sudah jalan tidak putus.
- **Akses**: halaman & API `/system/*` khusus superadmin (bukan permission baru), API key selalu ditolak.

## Jumlah pelanggan di dashboard: definisi aktif & nonaktif (2026-12-11)

**Masalah.** Dashboard perlu jumlah pelanggan per desa, dengan pelanggan nonaktif dipisah. Status pelanggan ada di dua tempat: `customers.status` (`prospect`/`active`/`inactive`) dan status layanan (`customer_services.status`, termasuk `suspended` = isolir).

**Keputusan (pengguna).** Angka utama = pelanggan berstatus `active`, **termasuk yang isolir** (isolir hanya status layanan; jumlahnya ditampilkan sebagai rincian, yaitu pelanggan aktif yang punya layanan `suspended`). Pelanggan `inactive` (nonaktif/putus) **tidak** masuk angka utama dan hanya tampil lewat tombol *Nonaktif / putus* tersendiri. Prospek ditampilkan sebagai angka terpisah. Pelanggan diarsipkan (soft delete) dan mitra reseller (`is_mitra`) tidak dihitung. Desa dikelompokkan dengan kunci yang sama dengan PIC desa kolektif (`CollectionVillagePic::keyFor`: huruf kecil, spasi dirapikan); nama tampilan = ejaan yang paling sering dipakai; desa kosong = kunci `-` (*Tanpa desa*). Perhitungan di `App\Services\Customer\CustomerStatsService` (satu query agregat, pengelompokan kunci di PHP), dipakai dashboard web dan `GET /api/v1/customers/stats`. Bagian ini tidak ikut pembaruan live 30 detik agar panel nonaktif yang sedang dibuka tidak tertutup.

## Take down invoice mitra di Notification Center (2026-12-15)

**Masalah.** Permintaan take down invoice mitra (lihat "Layanan dedicated, mitra & revenue share") hanya terlihat di halaman Daftar Mitra / detail mitra. Superadmin tidak mendapat notifikasi.

**Keputusan.**

- Sumber approval baru `mitra_takedown` (`MitraTakedownSource`, modul `billing`). Tugas approval dikirim ke pemegang `mitras.invoices.takedown` (dan superadmin), tidak ke pengaju. Tombol tinjau membuka detail mitra, tempat tombol Setujui / Tolak berada. Persetujuan tetap dijalankan di modul mitra.
- Pengaju yang sendiri memegang izin itu langsung dijalankan, jadi tidak ada tugas approval. Keputusan setuju/tolak memperbarui status tugas dan mengabari pengaju.
- Antrean `mitra_takedowns` masuk `LiveSummaryService::APPROVAL_KEYS` (dihitung dari tabel sumber) dan menjadi badge menu Daftar Mitra.
- Permintaan yang sudah menunggu sebelum perubahan ini tidak dibuatkan notifikasi susulan (di DB dev tidak ada yang menunggu).

## Jatuh tempo terpisah dari tanggal tagihan, `due_after_days` (2026-12-16)

- Konfigurasi `due_after_days` (grup billing, 0–28, bawaan 0): `BillingService::dueDateFor()` = tanggal tagihan (global: `billing_date` periode; per layanan: `billing_day`) + N hari. `billing_date`, siklus (`BillingCycleService`) dan nominal tidak memakai nilai ini.
- Overdue tetap satu aturan (`due_date < hari ini`), jadi jatuh tempo 15 = telat mulai 16. Pengingat, umur piutang, rating, dan Review Suspend ikut bergeser karena semuanya membaca `due_date`.
- Tagihan prorata yang layanannya mulai setelah tanggal tagihan: jatuh tempo = hari pertama layanan + N (tenggang yang sama).
- Saat nilai diubah lewat Konfigurasi, `shiftUnpaidDueDates()` menggeser `due_date` semua tagihan unpaid sebesar selisihnya (kecuali tagihan akhir pemakaian & saldo awal), dicatat di audit `billing.due_dates_shifted`. Alasan: pengguna ingin aturan baru langsung berlaku untuk tagihan bulan berjalan; selisih (bukan hitung ulang) menjaga penyesuaian prorata/manual dan bisa dikembalikan.

## Koneksi API tetap untuk pemantauan router (2026-12-20)

**Masalah.** Setiap `network:health` (tiap 2 menit) dan `network:sync` (tiap 15 menit) membuka koneksi baru dan login ke router. MikroTik mencatat setiap login API (topik `account`), sehingga log router penuh ±34 baris *logged in via api* per jam per router. Billing tidak bisa meminta router berhenti mencatat login, dan mematikan topik `account` di router ikut menyembunyikan login Winbox/SSH.

**Keputusan.**

- Command baru `network:monitor`: satu proses ±60 menit yang menjalankan health tiap 2 menit dan sync tiap 15 menit memakai **satu koneksi per router yang tidak ditutup** (`RouterOsClient::keepAlive()`; selama aktif `disconnect()` diabaikan). Hasilnya ±1 login per jam per router. Perilaku health/sync, notifikasi, dan monitoring client tidak berubah; tetap hanya membaca router.
- Dijadwalkan `everyMinute()->withoutOverlapping(70)->runInBackground()`: selama proses hidup tidak ada proses kedua; setelah berhenti (batas 60 menit) proses baru dimulai menit berikutnya. Mulai ulang berkala sekaligus membatasi risiko proses panjang (memori, koneksi DB, kode lama setelah deploy).
- Koneksi rusak (timeout/router reboot) ditutup otomatis oleh klien dan login ulang di putaran berikutnya. Perubahan host/port/SSL/user/password/timeout router memicu login ulang (dibandingkan dari data koneksi, bukan `updated_at` yang berubah setiap health check).
- `NETWORK_PERSISTENT_MONITOR=false` mengembalikan jadwal lama (`network:health` & `network:sync` terpisah). Command lama tetap ada untuk dijalankan manual.
- Tidak ada perubahan konfigurasi di router.

## Saran pasangan PPPoE berdasarkan kemiripan nama (2026-12-20)

**Masalah.** Saat migrasi, ratusan layanan harus dipetakan ke PPPoE secret satu per satu. Nama secret jarang sama persis dengan nama pelanggan (`budi.santoso-dlm`, `m.rizky`, `bu_siti_aminah`).

**Keputusan.**

- `PppoeMatchSuggester` memberi skor 0–100 per pasangan layanan ↔ secret: kode pelanggan/nomor layanan di nama secret = 100, nama sama setelah dinormalkan = 98, lalu yang tertinggi dari kata nama cocok (urutan bebas, salah 1 huruf, awalan, inisial berbobot 0,6), kemiripan ejaan (`similar_text`/Levenshtein × 0,95), dan nama termuat. Selain kode, skor dibatasi 97. Sapaan & kata umum (pak, bu, toko, rt, …) diabaikan.
- Sumber secret = secret belum dipetakan pada sinkron terakhir (tidak login ke router saat membuka halaman). Kandidat disaring dengan indeks 3 huruf (maks. 40 per layanan); 2000 × 2000 sekitar 2 detik.
- Satu secret hanya disarankan ke satu layanan (skor tertinggi dulu). Ambigu bila kandidat kedua selisih < 5.
- **Tidak pernah memetakan otomatis.** Hanya ≥ 85 dan tidak ambigu yang dicentang bawaan; penyimpanan memakai `PppoeMappingService::map` biasa (cek secret ke router, audit, tolak secret yang sudah dipakai), maks. 100 per kirim.

## API web finance dan jejak uang (2026-12-24)

**Masalah.** Web finance perlu semua uang masuk dan keluar tepat satu kali, sedangkan endpoint lama tumpang tindih, pembayaran yang dibatalkan hilang, dan kas atau rekening sumber tidak tercatat.

**Keputusan.**

- API dibaca langsung dari tabel asli (`FinanceFeed`), bukan dari tabel buku kas salinan yang bisa meleset. Endpoint lama tidak berubah.
- Data lama tidak dilengkapi. Finance mulai dari tanggal tertentu dengan saldo awal sendiri.
- Tunai masuk ke Cash Finance (bawaan) atau Kas Brankas (`cash_accounts`). Kasir loket, APK, dan API lama otomatis Cash Finance.
- Form web uang keluar wajib memilih sumber, dan transfer wajib melampirkan bukti. API lama tetap diterima tanpa keduanya, lalu ditandai `perlu_dicek`.
- Setoran kolektor menjadi uang masuk saat disahkan. Untuk tunai dipakai tanggal pengesahan (`payments.book_date`); `payment_date` dan laporan lama tidak berubah.
- Duitku dikirim kotor dengan biaya terpisah, satu baris per transaksi (`payments.online_payment_id`).
- Revenue share "dijadikan saldo" otomatis membuat deposit nontunai, sekali per revenue share.
- Izin bernama `finance.read`, bukan `.view`, karena izin `.view` otomatis diberikan ke klien API baru dan key lama.
- Pembatalan untuk jenis transaksi selain input manual dikerjakan terpisah, sebelum web finance dipakai.

## Pembatalan untuk semua jenis transaksi (2026-12-24)

**Masalah.** Hanya pembayaran input manual yang bisa dibatalkan. Kasir, setoran, konfirmasi mitra, deposit, refund, dan revenue share yang salah catat tidak punya jalan koreksi, padahal web finance akan menyimpan semuanya berdasarkan id.

**Keputusan (disetujui owner).**

- Pembatalan berarti salah catat, bukan pengembalian uang. Hak aksesnya sama dengan pembatalan pembayaran.
- Satu penerimaan uang dibatalkan utuh. Deposit yang sudah terpakai ditarik dari tagihannya; yang sudah di-refund menunggu refund-nya dibatalkan.
- Baris uang dipindah ke arsip `cancelled_transactions`, bukan ditandai batal, supaya semua laporan dan saldo lama tetap benar tanpa filter baru. Dokumen berstatus (refund layanan, revenue share) cukup berganti status, lalu dibuat penggantinya.
- `revenue_shares.billing_id` tidak lagi unik: satu tagihan bisa punya pencairan batal dan penggantinya.
- Duitku tetap tidak bisa dibatalkan. Data lama yang rinciannya tidak lengkap tetap ditolak.

Rancangan: [superpowers/specs/2026-12-24-pembatalan-transaksi-design.md](superpowers/specs/2026-12-24-pembatalan-transaksi-design.md).

## Tanggal transaksi kasir dalam WIB (2026-12-25)

**Masalah.** Dengan `APP_TIMEZONE=UTC`, transaksi kasir pukul 00.00-07.00 WIB mendapat tanggal kemarin. Pada tanggal 1, uangnya masuk bulan sebelumnya di web finance.

**Keputusan.** `APP_TIMEZONE` tidak diganti, karena semua jam lama akan bergeser 7 jam. Hanya tanggal buku kasir yang dihitung dalam WIB: `payments.book_date` untuk pembayaran dan `received_date` untuk titipan. `payment_date`, laporan kas kasir, dan data lama tidak berubah.

Usulan asal: `finance-by-claude/docs/USULAN-BILLING.md` K2 pilihan A.

## Tema tampilan per pengguna (2026-12-25)

**Masalah.** Owner meminta tampilan Billing diperbarui dan bisa dikustom seperti web teknisi.

**Keputusan.**

- Pilihan dan cara kerjanya mengikuti web teknisi: disimpan per akun di server (`user_themes`), ditulis ke atribut `<html>` supaya halaman tidak berkedip. Hanya lebar menu samping yang disimpan per perangkat.
- Berbeda dari web teknisi, tidak ada saklar di pengaturan: tampilan baru berlaku untuk semua, dan setiap pengguna boleh mengatur temanya.
- Mode gelap tidak ditulis per halaman. `php artisan theme:css` menyalin deklarasi warna dari CSS sumber dan menghitung pasangan gelapnya.
- CSS tema hanya untuk layar (`media="screen"`). Invoice dan pratinjau struk tetap kertas putih di mode gelap.
- Portal pelanggan, halaman bayar, dan login memakai tampilan dasar yang sama tanpa pilihan tema. Landing page dan app kolektif tidak diubah.
- Pengaturnya dibuka dari satu tombol mengambang di tepi kanan (seperti Sneat Pro), atas permintaan owner; tidak ada lagi di bar atas atau menu akun.

## Pencarian menyeluruh di bar atas (2026-12-25)

**Masalah.** Kotak cari di bar atas hanya mencari customer dan tidak tampil untuk kasir, petugas kolektif, dan akun mitra.

**Keputusan.**

- Satu endpoint `GET /cari` untuk semua peran, tanpa permission sendiri. Setiap kelompok hasil hanya dicari bila user punya permission halamannya, jadi pencarian tidak membuka data baru.
- Query memakai service halaman daftar, supaya hasil dan tautan "Lihat semua" selalu sama dengan daftarnya.
- Kasir mendapat pelanggan untuk halaman loket (sama dengan pencarian di loket). Petugas kolektif hanya pelanggan tugasnya. Akun mitra hanya invoice miliknya.
- Pesan privat tidak ikut dicari.

## Terima tunai dari operator dan kasir (2026-12-29)

**Masalah.** Operator bisa memilih kas penerima, dan tunai langsung dianggap masuk kas walau masih dipegang operator atau kasir.

**Keputusan owner.**

- Tunai tertahan di billing sampai dicentang admin, lalu masuk ke satu kas finance. Pemindahan ke brankas owner dicatat di web finance. Ini mengganti pilihan kas dari keputusan 2026-12-24.
- Hanya admin yang mencentang, termasuk untuk tunai yang diterima owner. Karena superadmin selalu lolos `can()`, izinnya dibaca langsung dari role.
- Satu tombol per hari untuk semua orang, dan *Terima semua* untuk beberapa hari (admin libur atau cuti). Awalnya per orang, tetapi uang bisa berpindah dulu (kasir atau owner menyerahkan ke operator), sehingga sistem tidak tahu siapa yang memegangnya.
- Nama dan jumlah per pencatat hanya informasi untuk menelusuri. Serah terima antar orang, pengajuan setor, dan selisih tidak dicatat; kekurangan diselesaikan langsung dengan orangnya.
- Web finance tetap menerima satu baris per pembayaran pelanggan. Tanggalnya tanggal dicentang, supaya saldo kas cocok dengan uang fisik.
- Memakai kolom verifikasi yang sudah ada, bukan tabel setoran atau kas per orang.

## Notifikasi yang selesai pindah ke Riwayat (2026-12-30)

**Masalah.** Lonceng penuh oleh approval yang sudah diputuskan dan notifikasi yang tidak berlaku lagi.

**Keputusan.**

- Owner minta notifikasi selesai dihilangkan. Yang dipakai adalah arsip otomatis, bukan hapus, supaya jejaknya tetap ada dan bisa dikembalikan.
- Approval selesai untuk semua penyetuju begitu satu orang memutuskan. Kabar keputusan ke pengaju tetap tampil sampai dibaca.
- Batas 7 hari (sudah dibaca) dan 30 hari (tidak dibaca, hanya aktivitas & sistem) adalah pilihan bawaan di `InboxService`. Mention dan diskusi yang belum dibaca tidak pernah dipindahkan otomatis.
