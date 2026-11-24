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