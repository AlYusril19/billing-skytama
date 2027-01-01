# Matriks Role & Permission (dibuat otomatis)

> **Jangan edit manual.** Dibuat oleh `php docs/tools/gen_permissions.php` pada 2026-12-31 18:45 dari `App\Support\Permissions`, isi role di database `by_claude_billing`, dan middleware `perm:` di route.
> Penjelasan konsep (siapa boleh apa, PIC vs admin, aturan relasi): [README.md](README.md).

Total **85 permission** dalam 24 grup. Role di database: `superadmin`, `admin`, `operator`, `kolektif`, `kasir`, `kasir-magang`.

Legenda: ✓ = dimiliki role saat ini (database). `D` = default bawaan untuk role sistem (`Permissions::DEFAULTS`). Superadmin juga lolos semua pengecekan lewat `Gate::before` (user dengan role Gudang `superadmin` atau role Billing `superadmin`).

## Customer

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `customers.view` | Lihat customer & riwayat tagihannya | ✓ | ✓ D | ✓ D |  |  |  | 7 route |
| `customers.create` | Tambah customer | ✓ | ✓ D | ✓ D |  |  |  | 11 route |
| `customers.update` | Ubah customer | ✓ | ✓ D | ✓ D |  |  |  | 7 route |
| `customers.archive` | Arsipkan & pulihkan customer | ✓ | ✓ D |  |  |  |  | 3 route |

## Rating Pelanggan

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `customer-ratings.view` | Lihat rating pelanggan semu (prioritas gangguan & kandidat undian) | ✓ | ✓ D | ✓ D |  |  |  | 3 route |

## Layanan Pelanggan

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `services.view` | Lihat layanan pelanggan | ✓ | ✓ D | ✓ D |  |  |  | 3 route |
| `services.create` | Tambah layanan | ✓ | ✓ D | ✓ D |  |  |  | 6 route |
| `services.update` | Ubah layanan | ✓ | ✓ D | ✓ D |  |  |  | 2 route |
| `services.delete` | Hapus layanan | ✓ | ✓ D |  |  |  |  | 1 route |
| `services.first-billing` | Pilih kebijakan tagihan awal (prorata / bulan berikutnya) | ✓ | ✓ D | ✓ D |  |  |  | ⚠️ tidak dipakai di route (dicek di controller/view) |
| `services.change-package` | Ubah paket layanan (upgrade / downgrade) | ✓ | ✓ D | ✓ D |  |  |  | 7 route |

## Paket & Katalog

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `catalog.view` | Lihat paket & katalog layanan | ✓ | ✓ D |  |  |  |  | 2 route |
| `catalog.manage` | Kelola paket & katalog layanan | ✓ | ✓ D |  |  |  |  | 12 route |

## Billing

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `billings.view` | Lihat tagihan & invoice | ✓ | ✓ D | ✓ D |  |  |  | 9 route |
| `billing-periods.view` | Lihat periode billing | ✓ | ✓ D | ✓ D |  |  |  | 3 route |
| `billing-periods.manage` | Buat periode & generate tagihan | ✓ | ✓ D | ✓ |  |  |  | 8 route |
| `billings.suspension` | Proses suspend / toleransi | ✓ | ✓ D | ✓ |  |  |  | 2 route |
| `billings.takedown` | Take down & koreksi tagihan pelanggan biasa yang salah input (tanpa persetujuan), dan setujui pengajuan operator | ✓ | ✓ D |  |  |  |  | 6 route |
| `billings.takedown-request` | Ajukan take down & koreksi tagihan pelanggan biasa (menunggu persetujuan admin) | ✓ |  | ✓ D |  |  |  | 4 route |
| `billings.manual-request` | Ajukan tagihan manual masa migrasi (menunggu persetujuan superadmin / owner) | ✓ | ✓ D |  |  |  |  | 3 route |
| `billings.manual-approve` | Setujui / simpan langsung tagihan manual masa migrasi dan atur batas waktunya (untuk superadmin / owner) | ✓ |  |  |  |  |  | 6 route |
| `billing.prorate` | Atur konfigurasi prorata | ✓ | ✓ D |  |  |  |  | ⚠️ tidak dipakai di route (dicek di controller/view) |
| `billing.opening-balance` | Impor & batalkan saldo awal (migrasi piutang dari pembukuan lama) | ✓ | ✓ D |  |  |  |  | 12 route |

## Pembayaran & Pengesahan

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `payments.view` | Lihat daftar & laporan seluruh pembayaran | ✓ | ✓ D | ✓ D |  |  |  | 8 route |
| `payments.create` | Catat pembayaran langsung (tanpa persetujuan) | ✓ | ✓ D | ✓ D |  |  |  | 11 route |
| `payments.online` | Buat link & pantau pembayaran online (Duitku) | ✓ | ✓ D | ✓ D |  |  |  | 9 route |
| `collection.approve-payment` | Sahkan / tolak setoran petugas kolektif menjadi pembayaran | ✓ | ✓ D | ✓ D |  |  |  | 15 route |
| `payments.verify` | Verifikasi pembayaran (tandai cocok dengan mutasi / bukti bank) | ✓ | ✓ D |  |  |  |  | 6 route |
| `payments.manage` | Ubah info pembayaran (bank asal, referensi, catatan) & batalkan transaksi salah catat (transaksi mitra menunggu persetujuan) | ✓ | ✓ D |  |  |  |  | 10 route |
| `payments.cancel-approve` | Setujui / tolak pembatalan transaksi mitra yang salah catat, termasuk revenue share (untuk superadmin / owner) | ✓ |  |  |  |  |  | 7 route |
| `payments.reconcile` | Rekonsiliasi bank (rekap per bank & verifikasi massal) | ✓ | ✓ D |  |  |  |  | 2 route |
| `bank-accounts.manage` | Kelola rekening perusahaan (rekening tujuan transfer) | ✓ | ✓ D |  |  |  |  | 10 route |

## Kasir (loket tunai kantor)

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `cashier.operate` | Layani pembayaran tunai di loket, cetak kwitansi 58mm & lihat laporan kas sendiri hari ini | ✓ | ✓ D | ✓ D |  | ✓ D | ✓ D | 15 route |
| `cashier.report` | Lihat laporan kas semua kasir (semua tanggal) | ✓ | ✓ D |  |  |  |  | 6 route |

## Kwitansi

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `receipts.reprint` | Cetak ulang kwitansi tanpa batas & setujui permintaan cetak ulang (kasir, kolektif, petugas) | ✓ | ✓ D |  |  |  |  | 3 route |

## Deposit / Saldo Pelanggan

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `deposits.view` | Lihat saldo, riwayat deposit & alokasi | ✓ | ✓ D | ✓ D |  |  |  | 8 route |
| `deposits.create` | Catat deposit pelanggan | ✓ | ✓ D | ✓ D |  |  |  | 9 route |
| `deposits.allocate` | Alokasikan saldo ke tagihan | ✓ | ✓ D |  |  |  |  | 2 route |
| `deposits.refund` | Refund saldo pelanggan | ✓ | ✓ D |  |  |  |  | 6 route |

## Kompensasi

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `compensations.view` | Lihat kompensasi & laporannya | ✓ | ✓ D | ✓ D |  |  |  | 4 route |
| `compensations.create` | Ajukan kompensasi | ✓ | ✓ D | ✓ D |  |  |  | 5 route |
| `compensations.approve` | Setujui & batalkan kompensasi | ✓ | ✓ D |  |  |  |  | 4 route |
| `compensations.cancel-paid` | Batalkan kompensasi yang sudah memotong tagihan lunas (untuk superadmin) | ✓ |  |  |  |  |  | ⚠️ tidak dipakai di route (dicek di controller/view) |

## Target Penagihan

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `collection-target.view` | Lihat target & realisasi penagihan | ✓ | ✓ D |  |  |  |  | 2 route |
| `collection-target.manage` | Atur Target 1 & Target 2 | ✓ | ✓ D |  |  |  |  | 4 route |

## Web Finance (API)

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `finance.read` | Tarik semua uang masuk & keluar lewat API finance (hanya baca, untuk klien API Web Finance) | ✓ |  |  |  |  |  | 6 route |

## Laporan

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `reports.view` | Lihat laporan, piutang & umur piutang | ✓ | ✓ D | ✓ D |  |  |  | 7 route |

## Notifikasi

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `notifications.view` | Lihat riwayat notifikasi | ✓ | ✓ D |  |  |  |  | 2 route |
| `notifications.remind` | Kirim pengingat tagihan | ✓ | ✓ D | ✓ D |  |  |  | 2 route |
| `notifications.manage` | Kirim ulang, kirim antrian & pesan uji | ✓ | ✓ D |  |  |  |  | 4 route |

## Jaringan (MikroTik)

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `network.view` | Lihat dashboard jaringan, router, status PPPoE & riwayat tindakan | ✓ | ✓ D | ✓ D |  |  |  | 19 route |
| `network.monitoring.view` | Lihat monitoring client & router (halaman dan API, mis. web monitoring Telegram) | ✓ | ✓ D | ✓ D |  |  |  | 6 route |
| `network.routers.manage` | Kelola router MikroTik (tambah, ubah, tes koneksi) | ✓ | ✓ D |  |  |  |  | 10 route |
| `network.mapping` | Petakan layanan ke PPPoE secret & jalankan sinkronisasi | ✓ | ✓ D |  |  |  |  | 14 route |
| `network.actions.request` | Ajukan suspend / restore jaringan | ✓ | ✓ D | ✓ D |  |  |  | 5 route |
| `network.actions.approve` | Setujui & jalankan suspend / restore jaringan | ✓ | ✓ D |  |  |  |  | 6 route |

## Mitra Reseller

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `mitras.view` | Lihat daftar mitra reseller, rincian tarif, dan invoice mitra | ✓ | ✓ D |  |  |  |  | 14 route |
| `mitras.manage` | Daftarkan / ubah mitra (bandwidth, tarif admin & BHP USO, cashback), buat / ubah invoice bulanan mitra, dan ajukan take down invoice | ✓ | ✓ D |  |  |  |  | 22 route |
| `mitras.invoices.takedown` | Setujui / tolak take down invoice mitra yang belum dibayar (untuk superadmin / owner) | ✓ |  |  |  |  |  | 4 route |

## Revenue Share Mitra

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `revenue-shares.view` | Lihat cashback / revenue share pelanggan mitra (reseller) | ✓ | ✓ D |  |  |  |  | 5 route |
| `revenue-shares.manage` | Ubah nominal & tanggal cair, cairkan, dan batalkan revenue share mitra | ✓ | ✓ D |  |  |  |  | 6 route |

## Konfigurasi

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `configurations.manage` | Lihat & ubah konfigurasi | ✓ | ✓ D |  |  |  |  | 10 route |

## Hak Akses

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `access.roles` | Kelola role & permission | ✓ | ✓ |  |  |  |  | 11 route |
| `access.users` | Atur role user | ✓ | ✓ |  |  |  |  | 6 route |

## Portal Pelanggan

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `portal.view` | Lihat akun portal & permintaan pelanggan | ✓ | ✓ D | ✓ D |  |  |  | 3 route |
| `portal.manage` | Undang, setujui, nonaktifkan akun portal & proses permintaan ubah data | ✓ | ✓ D | ✓ D |  |  |  | 12 route |

## Audit

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `audit.view` | Lihat riwayat aktivitas & login | ✓ | ✓ D |  |  |  |  | 5 route |

## Petugas Kolektif (tugas sendiri)

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `collection.tasks` | Buka Tugas Saya: daftar tugas, riwayat & pencapaian sendiri | ✓ | ✓ |  | ✓ D |  |  | 25 route |
| `collection.visit` | Catat hasil kunjungan & janji bayar | ✓ | ✓ |  | ✓ D |  |  | 5 route |
| `collection.receive-payment` | Catat setoran dari pelanggan (menunggu pengesahan) | ✓ | ✓ |  | ✓ D |  |  | 5 route |

## Administrasi Penagihan Kolektif

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `collection.view` | Lihat semua penugasan & monitoring penagihan kolektif | ✓ | ✓ D |  |  |  |  | 14 route |
| `collection.assign` | Buat daftar penagihan periode, tugaskan pelanggan & atur PIC desa | ✓ | ✓ D |  |  |  |  | 8 route |
| `collection.reassign` | Pindahkan pelanggan antarpetugas | ✓ | ✓ D |  |  |  |  | 3 route |
| `collection.collectors` | Tunjuk petugas kolektif & kelola tim | ✓ | ✓ D |  |  |  |  | 6 route |
| `collection.report` | Lihat laporan & target penagihan kolektif | ✓ | ✓ D |  |  |  |  | 4 route |
| `collection.target-manage` | Atur target petugas & tim kolektif | ✓ | ✓ D |  |  |  |  | 2 route |
| `collection.location` | Lihat Peta Petugas: lokasi saat bertugas & geotag kunjungan (data pribadi, diaudit) | ✓ | ✓ D |  |  |  |  | 3 route |

## Landing Page

| Permission | Arti | superadmin | admin | operator | kolektif | kasir | kasir-magang | Dipakai di route |
|---|---|---|---|---|---|---|---|---|
| `landing.view` | Lihat konfigurasi landing page | ✓ | ✓ D |  |  |  |  | 14 route |
| `landing.settings` | Ubah pengaturan landing page (WA admin/sales, profil, SEO, area jangkauan) | ✓ | ✓ D |  |  |  |  | 2 route |
| `landing.banners` | Kelola slider / banner | ✓ | ✓ D |  |  |  |  | 8 route |
| `landing.services` | Kelola layanan tambahan | ✓ | ✓ D |  |  |  |  | 12 route |
| `landing.posts` | Kelola berita & acara | ✓ | ✓ D |  |  |  |  | 14 route |
| `landing.gallery` | Kelola galeri dokumentasi | ✓ | ✓ D |  |  |  |  | 10 route |
| `landing.promos` | Kelola promo paket internet | ✓ | ✓ D |  |  |  |  | 12 route |
| `landing.packages` | Kelola tampilan & status publikasi paket di landing page | ✓ | ✓ D |  |  |  |  | 6 route |

## Ketergantungan (`Permissions::REQUIRES`)

| Permission | Membutuhkan |
|---|---|
| `collection.visit` | `collection.tasks` |
| `collection.receive-payment` | `collection.tasks` |
| `collection.assign` | `collection.view` |
| `collection.reassign` | `collection.view` |
| `collection.collectors` | `collection.view` |
| `collection.target-manage` | `collection.report` |
| `billings.takedown` | `billings.view` |
| `billings.takedown-request` | `billings.view` |
| `billings.manual-request` | `billings.view` |
| `billings.manual-approve` | `billings.view` |
| `compensations.cancel-paid` | `compensations.view`, `compensations.approve` |
| `payments.verify` | `payments.view` |
| `payments.manage` | `payments.view` |
| `payments.cancel-approve` | `payments.view` |
| `payments.reconcile` | `payments.view`, `payments.verify` |
| `bank-accounts.manage` | `payments.view` |
| `collection.approve-payment` | `payments.view` |

## Larangan kombinasi

Permission **petugas kolektif** (`collection.tasks`, `collection.visit`, `collection.receive-payment`) tidak boleh berada dalam satu role, atau gabungan role satu user, bersama permission **pembayaran langsung / pengesahan** (`payments.create`, `collection.approve-payment`, `payments.verify`, `payments.manage`, `payments.cancel-approve`, `payments.reconcile`, `cashier.operate`). Divalidasi di `AccessControlService` dan `CollectorService::ineligibleReason()`.

## Paket permission (`Permissions::PACKAGES`)

| Paket | Untuk | Permission |
|---|---|---|
| Petugas Kolektif | Hanya tugas penagihan sendiri: kunjungan & setoran (menunggu pengesahan). | `collection.tasks`, `collection.visit`, `collection.receive-payment` |
| Admin Penagihan | Kelola petugas, PIC desa, penugasan & target; pantau laporan kolektif. Tanpa hak pembayaran. | `collection.view`, `collection.assign`, `collection.reassign`, `collection.collectors`, `collection.report`, `collection.target-manage` |
| Kasir Loket (tunai) | Layani pembayaran tunai di loket, cetak kwitansi 58mm, laporan kas sendiri hari ini. | `cashier.operate` |
| Pencatat Pembayaran (semua metode) | Catat pembayaran pelanggan langsung dari halaman tagihan (tunai / transfer). | `customers.view`, `billings.view`, `payments.create`, `payments.view` |
| Finance (Verifikasi & Rekonsiliasi) | Cek pembayaran dengan mutasi bank, ubah info bank/referensi, rekonsiliasi, sahkan setoran kolektif. | `payments.view`, `payments.verify`, `payments.manage`, `payments.reconcile`, `collection.approve-payment`, `reports.view` |
| Pengesah Setoran Kolektif | Hanya mengesahkan / menolak setoran petugas kolektif. | `payments.view`, `collection.approve-payment` |

## Permission API key (`X-API-Key`)

Default hanya baca: semua `*.view` kecuali `audit.view`. Bisa diganti lewat env `BILLING_API_PERMISSIONS` (daftar dipisah koma). Saat ini: `customers.view`, `customer-ratings.view`, `services.view`, `catalog.view`, `billings.view`, `billing-periods.view`, `payments.view`, `deposits.view`, `compensations.view`, `collection-target.view`, `reports.view`, `notifications.view`, `network.view`, `network.monitoring.view`, `mitras.view`, `revenue-shares.view`, `portal.view`, `collection.view`, `landing.view`.

## Pemeriksaan konsistensi

- Permission tanpa route `perm:` (dipakai via `@can`, `can()`, atau tidak dipakai): `services.first-billing`, `billing.prorate`, `compensations.cancel-paid`.
- Middleware `perm:` yang memakai nama di luar daftar resmi: tidak ada.
