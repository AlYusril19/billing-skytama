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
