# Rating Pelanggan Semu (1–10)

Status: **selesai, belum di-commit** (3 Des 2026). Data hanya di database dan API v1. Belum ada halaman admin.

## 1. Untuk apa

| Kegunaan | Cara memakai |
|---|---|
| **Prioritas kendala** (gangguan jaringan, tiket teknisi) | Web teknisi mengambil `GET /api/v1/customer-ratings` (bisa dibatasi ke pelanggan terdampak lewat `customer_ids` / `customer_codes` / `village`) lalu mengerjakan dari skor tertinggi |
| **Kandidat undian berhadiah** (rencana) | `GET /api/v1/customer-ratings/raffle-candidates` |

"Semu" berarti nilai ini **hanya penanda internal**. Rating tidak memengaruhi tagihan, akses layanan, suspend, atau notifikasi, dan tidak ditampilkan ke pelanggan. Rating juga tidak ditulis ke tabel `customers`.

## 2. Siapa yang dinilai

- Dinilai: pelanggan yang **tidak terarsip** dan punya layanan berstatus `active` atau `suspended`.
- Tidak dinilai: pelanggan **terarsip/blacklist** (soft delete), prospek tanpa layanan, layanan `pending` atau `terminated`. Barisnya dihapus pada perhitungan penuh berikutnya. API juga tidak pernah menampilkan pelanggan terarsip, walaupun barisnya belum dibersihkan.
- Bila pelanggan punya lebih dari satu layanan aktif (melanggar aturan 1 pelanggan = 1 layanan), yang dinilai adalah layanan terbaru.

## 3. Rumus (versi `2026-12-v1`)

Semua angka ada di [`config/rating.php`](../../config/rating.php). Bila bobot atau ambang diubah, naikkan juga `version`. Setiap baris menyimpan `formula_version` sehingga hasil rumus lama dan baru bisa dibedakan.

Setiap komponen bernilai **0–1**:

```
skor_mentah = Σ (bobot × nilai) × 100 / Σ bobot        → 0..100  (kolom score_raw)
skor        = 1 + round(skor_mentah × 9 / 100)          → 1..10   (kolom score)
```

Rentang riwayat yang dinilai adalah **12 bulan terakhir** (`window_months`). Acuan "hari ini" memakai tanggal WIB.

| Komponen | Bobot | Nilai 1 bila… | Rumus |
|---|---|---|---|
| `punctuality` ketepatan bayar | 30 | selalu bayar ≤ jatuh tempo | Tagihan lunas dengan jatuh tempo dalam rentang (bukan saldo awal atau tagihan gratis Rp 0). Hari terlambat = tanggal `paid_at` (WIB) − `due_date`, minimal 0. Nilai = 1 − rata-rata/30. **Tanpa riwayat = 0,6** (netral). |
| `arrears` tunggakan saat ini | 25 | tidak ada tagihan lewat jatuh tempo | Jumlah tagihan `unpaid` yang lewat jatuh tempo dan masih bersisa (saldo awal ikut dihitung): 0 → 1; 1 → 0,5; 2 → 0,2; ≥3 → 0 |
| `tenure` lama berlangganan | 15 | ≥ 24 bulan | Bulan sejak `activation_date` (atau `installation_date`, atau tanggal layanan dibuat) / 24 |
| `package` nilai paket | 10 | harga paket = acuan | `monthly_price` / harga acuan. Acuan = `package_reference_price`, atau bila kosong harga bulanan tertinggi di antara layanan yang dinilai |
| `suspension` riwayat suspend | 10 | tidak pernah di-suspend | 1 − 0,5 × (jumlah suspend jaringan yang berhasil dalam rentang, tidak termasuk suspend karena arsip, + 1 bila status layanan saat ini `suspended`) |
| `promises` janji bayar | 5 | tidak ada janji / semua ditepati | Janji bayar ke petugas kolektif (`collection_visits.promised_date`) yang tanggalnya + 2 hari sudah lewat. Janji dianggap ditepati bila ada pembayaran sah antara tanggal kunjungan dan tanggal janji + 2 hari. Tanpa janji = 1 |
| `self_pay` bayar mandiri | 5 | semua pembayaran tanpa ditagih petugas | Porsi pembayaran (dalam rentang) yang **bukan** hasil setoran petugas kolektif (loket, transfer, online, saldo). Tanpa pembayaran = 0,5 |

Catatan:

- Hanya **pembayaran sah** yang dihitung. Setoran kolektif yang masih *pending* belum menjadi pembayaran (aturan proyek: pending ≠ lunas).
- Rincian per komponen disimpan di kolom `components` (JSON): `value`, `weight`, `points`, `detail` (data mentah seperti `avg_days_late`, `overdue_billings`, `months`, `suspends`).

Contoh: pelanggan baru 2 bulan, sedang suspend, 2 tunggakan, pernah terlambat 45 hari, ingkar janji, dan selalu ditagih kolektif → mentah ≈ 11 → **skor 2**. Pelanggan 2 tahun, paket termahal, selalu bayar lewat transfer sebelum jatuh tempo → mentah 100 → **skor 10**.

## 4. Tingkat prioritas & kandidat undian

| `tier` | Skor | Label |
|---|---|---|
| `high` | ≥ 8 | Prioritas tinggi |
| `medium` | 5–7 | Prioritas sedang |
| `low` | ≤ 4 | Prioritas rendah |

**Kandidat undian** (`raffle_eligible`, dan endpoint `raffle-candidates`) harus memenuhi semua syarat berikut:

- skor ≥ 8;
- layanan `active`, tidak sedang suspend;
- tidak punya tagihan lewat jatuh tempo (`overdue_count = 0`);
- berlangganan ≥ 3 bulan.

Ambang ini diatur di `rating.raffle`. Endpoint boleh menurunkan skor minimum dan lama berlangganan minimum, tetapi syarat aktif dan tanpa tunggakan selalu berlaku.

## 5. Perhitungan otomatis

```bash
php artisan customers:rate                  # semua pelanggan
php artisan customers:rate --customer=12    # satu/lebih pelanggan saja (boleh berulang)
```

- Terjadwal **setiap hari pukul 04:00 WIB** (`routes/console.php`), setelah generate tagihan (01:00) dan rekonsiliasi online (03:15). Butuh `schedule:run` setiap menit, lihat [../OPERATIONS.md](../OPERATIONS.md).
- **Idempoten**: menjalankan ulang menghasilkan baris yang sama (upsert per `customer_id`). Hanya `calculated_at` yang berubah.
- **Efisien**: pelanggan dibaca per 500. Setiap potongan memakai 6 query agregat (layanan, tagihan lunas, tagihan belum lunas + jumlah bayar, suspend, pembayaran, janji), lalu satu upsert. Tidak ada query per pelanggan (tanpa N+1).
- Rating tidak dihitung ulang seketika saat ada pembayaran. Nilainya diperbarui pada jadwal harian berikutnya, atau jalankan command secara manual.

## 6. Tabel `customer_ratings`

| Kolom | Isi |
|---|---|
| `customer_id` (unik) | Pelanggan |
| `customer_service_id` | Layanan yang dinilai |
| `score` | 1–10 |
| `score_raw` | 0–100, pengurut halus untuk skor yang sama |
| `tier` | `high` / `medium` / `low` |
| `raffle_eligible` | Lolos syarat undian bawaan |
| `service_status` | `active` / `suspended` saat dihitung |
| `tenure_months`, `overdue_count`, `overdue_amount`, `outstanding_amount` | Ringkasan untuk filter (tunggakan = sisa setelah pembayaran sah) |
| `components` | Rincian JSON per komponen |
| `formula_version`, `calculated_at` | Versi rumus & waktu hitung |

Tabel ini adalah tabel turunan. Isinya boleh dikosongkan dan dihitung ulang kapan saja tanpa kehilangan data.

## 7. API (baca saja)

Permission: **`customer-ratings.view`**. Diberikan ke role `admin` dan `operator` oleh migration. Karena berakhiran `.view`, permission ini juga termasuk dalam hak bawaan `X-API-Key` bila `BILLING_API_PERMISSIONS` kosong. Bila variabel itu diisi daftar eksplisit, tambahkan `customer-ratings.view` ke daftarnya. Role `kolektif` dan `kasir` tidak mendapat permission ini.

Kontrak lengkapnya ada di [../API.md](../API.md) bagian 11f.

## 8. Yang belum dibuat

- Halaman admin untuk melihat atau menyesuaikan rating secara manual (override).
- Fitur undian itu sendiri (pengundian, pemenang, riwayat). Yang tersedia baru daftar kandidat.
- Sinyal dari tiket gangguan teknisi (frekuensi keluhan). Aplikasi teknisi terpisah dan belum mengirim data ke Billing.
