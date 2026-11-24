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
