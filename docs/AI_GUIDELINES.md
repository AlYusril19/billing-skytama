# Panduan untuk AI / Asisten Kode

Pedoman bagi asisten AI (Claude, Copilot, dan sejenisnya) maupun developer baru yang mengubah proyek ini. Baca bersama [DEVELOPMENT.md](DEVELOPMENT.md), yang berisi konvensi dan checklist fitur, dan [ARCHITECTURE.md](ARCHITECTURE.md), yang menjelaskan letak kode.

## 1. Prinsip kerja

1. **Audit dulu, ubah kemudian.**
   - Baca service, test, dan dokumen modul sebelum menulis kode.
   - Jangan refactor di luar lingkup permintaan tanpa persetujuan pemilik.
2. **Jangan berasumsi tentang uang.** Perubahan apa pun yang dapat mengubah nominal tagihan, deposit, kompensasi, refund, atau target **wajib ditanyakan dulu** ke pemilik proyek. Contohnya prorata, pembulatan, urutan alokasi, atau jatuh tempo.
3. **Kode adalah sumber kebenaran.** Bila dokumen berbeda dengan kode, laporkan, lalu perbaiki dokumennya. Jangan mengubah kode hanya agar cocok dengan dokumen.
4. **Jangan mengklaim tanpa bukti.**
   - "Test lulus" hanya ditulis setelah `php artisan test` benar-benar dijalankan, dengan menyebut angkanya.
   - "Sudah diuji ke router atau Duitku" hanya ditulis bila memang dilakukan.
5. **Fitur yang belum selesai tidak diisi dengan tebakan.** Tandai sebagai belum ada, lalu tanyakan.

## 2. Hal yang dilarang tanpa izin eksplisit

- Mengubah atau menghapus **migration yang sudah ada**. Perubahan skema selalu lewat migration baru.
- Menjalankan perintah yang menghapus atau mereset data (`migrate:fresh`, `db:wipe`, `TRUNCATE`, `DELETE` massal) di database mana pun selain database test in-memory.
- Menyentuh database `billing`. Itu backup milik pemilik. Database dev adalah `by_claude_billing`.
- Membaca lalu menampilkan isi `.env`, token, API key, password router, atau kredensial Gudang. Mengetik password user di form login.
- Meng-commit, push, membuat PR, atau deploy tanpa diminta. Commit hanya bila diminta, dan jangan pernah meng-commit `.env`, dump `.sql`, `storage/`, `mobile/kolektif/node_modules`, atau APK.
- Menghapus view Blade. Proyek ini API-first, tetapi view tetap dipakai produksi.
- Mengaktifkan kembali kebijakan tagihan awal `full_next`. Kebijakan ini disembunyikan atas permintaan pemilik.
- Mengubah `audit_logs`. Tabel ini append-only.

## 3. Pola yang wajib diikuti

| Topik | Aturan |
|---|---|
| Aturan bisnis | Di `app/Services/<Domain>`. Web, API, portal, dan perintah terjadwal memanggil service yang sama. |
| Error bisnis | `throw new DomainException('pesan Indonesia')`. Web menampilkannya lewat flash `error`, API mengembalikan 422. |
| Transaksi | `DB::transaction()` dan `lockForUpdate()` pada baris yang dihitung ulang (tagihan, customer, periode). |
| Uang | Kolom `decimal`, dibulatkan dengan `round(..., 2)`. API mengirim nominal sebagai string. |
| Overdue | Dihitung dari `due_date`, tidak pernah disimpan. |
| Hak akses | Permission baru ditambahkan di `App\Support\Permissions`, dipasang dengan `perm:` di route web **dan** API, ditampilkan dengan `@can` di Blade, lalu dibuat migration sinkronisasinya. Petugas kolektif tidak boleh memegang hak pembayaran atau pengesahan. |
| Audit | Trait `Auditable` untuk model master. `AuditLogger::record()` untuk kejadian khusus, dalam transaksi yang sama dengan perubahannya. |
| Notifikasi | Ditulis ke antrian `notification_logs` setelah commit, dibungkus `rescue()`. Gagal kirim tidak boleh membatalkan transaksi. |
| Sistem luar | Gudang, Duitku, RouterOS, Fonnte, dan Telegram selalu dipalsukan di test (`FakesGudang`, `Http::fake`, `RouterOsClient` palsu). |
| Rate limit | Limiter bernama (`throttle:action`, dan lainnya). Jangan `throttle:N,1`. |
| Teks | Bahasa Indonesia untuk user. Nama kelas dan method dalam Bahasa Inggris. |

## 4. Sebelum menyatakan selesai

1. `php artisan test` (atau minimal folder modul terkait), dengan hasil yang disebut jelas.
2. `vendor/bin/pint --dirty`
3. Bila route berubah: `python docs/tools/gen_routes.py`.
4. Bila permission berubah: `php docs/tools/gen_permissions.php`.
5. Bila skema berubah: `php artisan migrate` di dev, lalu `php docs/tools/gen_schema.php`.
6. Perbarui dokumen modul terkait, `DECISIONS.md` untuk keputusan baru, dan `changelog/CHANGELOG.md`.
7. Untuk perubahan tampilan, buka halamannya di browser (Apache XAMPP, bukan `php artisan serve` untuk uji banyak tab).

## 5. Peta cepat

| Butuh | Lihat |
|---|---|
| Letak kode per modul | [ARCHITECTURE.md](ARCHITECTURE.md) bagian 6 |
| Semua URL dan permission-nya | [ROUTES.md](ROUTES.md), dibuat otomatis |
| Skema tabel | [database/SCHEMA.md](database/SCHEMA.md), dibuat otomatis |
| Matriks role | [permissions/PERMISSIONS.md](permissions/PERMISSIONS.md), dibuat otomatis |
| Aturan bisnis | [modules/BUSINESS-LOGIC.md](modules/BUSINESS-LOGIC.md) |
| Alasan desain | [DECISIONS.md](DECISIONS.md) |
| Kendala yang pernah terjadi | [TROUBLESHOOTING.md](TROUBLESHOOTING.md) |
