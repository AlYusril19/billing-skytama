# Panduan Pengguna Skytama Billing

Panduan memakai aplikasi, ditulis dengan bahasa sehari-hari untuk setiap peran. Isi folder ini **juga tampil di aplikasi**, di menu **Bantuan → Panduan Pengguna** (`/panduan`). Di sana setiap user hanya melihat panduan yang sesuai hak aksesnya; superadmin melihat semua.

| File | Untuk siapa | Tampil bila user punya salah satu permission |
|---|---|---|
| [01-mulai.md](01-mulai.md) | Semua pengguna | (semua) |
| [02-kasir.md](02-kasir.md) | Operator / kasir / CS | `payments.create`, `customers.create` |
| [03-admin.md](03-admin.md) | Admin penagihan | `billing-periods.manage`, `billings.suspension`, `compensations.approve` |
| [04-keuangan.md](04-keuangan.md) | Finance | `payments.verify`, `payments.reconcile`, `payments.view` |
| [05-petugas-kolektif.md](05-petugas-kolektif.md) | Petugas lapangan | `collection.tasks` **dan** terdaftar aktif sebagai petugas |
| [06-koordinator-kolektif.md](06-koordinator-kolektif.md) | Koordinator penagihan | `collection.assign`, `collection.collectors`, `collection.approve-payment`, `collection.report` |
| [07-jaringan.md](07-jaringan.md) | Jaringan / teknisi | `network.view` |
| [08-website.md](08-website.md) | Pengelola website | `landing.view` |
| [09-superadmin.md](09-superadmin.md) | Superadmin | `access.roles`, `access.users` |
| [10-kendala.md](10-kendala.md) | Semua pengguna | (semua) |
| [11-loket-kasir.md](11-loket-kasir.md) | Kasir loket: pembayaran tunai, kwitansi 58mm, laporan kas | `cashier.operate`, `cashier.report` |
| [12-notifikasi.md](12-notifikasi.md) | Semua pengguna: lonceng, Pusat Notifikasi, approval yang menunggu, komentar @mention, chat privat | (semua) |
| [13-portal-mitra.md](13-portal-mitra.md) | Mitra reseller: dashboard, bayar & kirim bukti transfer, diskusi tagihan, cashback (juga tampil di menu Panduan portal mitra) | akun Gudang role *mitra* |

Halaman panduan di aplikasi punya **pencarian** (tombol `/`, hasil langsung, kata disorot, lompat ke judul bagian), daftar isi per halaman, bagian yang bisa dilipat, dan tombol salin tautan bagian. Indeks pencarian dibuat dari judul `##`/`###` di file ini dan hanya memuat panduan yang boleh dibaca user (`GET /panduan/indeks`).

Tautan antar-panduan ditulis biasa, mis. `[Kasir](02-kasir.md#mencetak-invoice)`. Di aplikasi tautan itu diarahkan ke halaman panduannya; bila user tidak berhak membuka panduan tujuan, tautan tampil sebagai teks biasa. Anchor = judul bagian dalam huruf kecil dengan tanda hubung (`## 2. Konfigurasi` → `#2-konfigurasi`).

Aturan tampil diatur di `App\Support\UserGuides`. Menambah panduan baru:

1. Tulis file `.md` di folder ini.
2. Daftarkan file itu di `UserGuides::GUIDES`.

Cara menulis:

- Pakai "Anda", kalimat pendek, dan langkah bernomor.
- Sebut nama menu dan tombol **persis** seperti di layar.
- Hindari istilah teknis; kalau terpaksa, jelaskan.
- HTML mentah tidak ditampilkan (Markdown saja).
