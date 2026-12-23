# Panduan Agent AI — Web Billing

Aturan dan peta proyek ini ada di dokumen berikut. Baca sebelum mengubah apa pun:

1. [docs/AI_GUIDELINES.md](docs/AI_GUIDELINES.md) — prinsip kerja, larangan tanpa izin, pola wajib, peta cepat.
2. [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md) — konvensi & checklist fitur.
3. [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) — letak kode. Indeks lengkap: [docs/README.md](docs/README.md).

Port dev 8081, DB clone `by_claude_billing` (jangan sentuh DB `billing` asli).

## Commit & versi (bila owner minta commit)

- Pakai **Semantic Versioning** (semver.org): `MAJOR.MINOR.PATCH`, tanpa "Beta", tanpa angka ke-4.
  - **MAJOR** naik bila ada perubahan besar yang merombak arsitektur atau tidak kompatibel dengan versi lama:
    perombakan total tampilan, respons/kontrak API berubah sehingga web lain wajib ikut diubah, atau alur lama
    dihapus. MINOR dan PATCH kembali ke 0.
  - **MINOR** naik hanya untuk **fitur utama baru** yang berdiri sendiri dan kompatibel ke belakang: modul, menu, atau
    alur kerja yang sebelumnya tidak ada. PATCH kembali ke 0.
  - **PATCH** naik untuk perbaikan bug, peningkatan performa, tambalan keamanan, dokumentasi, dan **pengembangan
    fitur yang sudah ada**: tombol, tampilan, filter, kolom, popup, atau fungsi tambahan yang masih satu alur dengannya.
  - Cara memutuskan: "apakah ini fitur utama baru, atau lanjutan fitur yang sudah ada?" Lanjutan → PATCH, walaupun
    di `CHANGELOG.md` tertulis `### Added`. Ragu → PATCH.
- Pesan commit rilis: `vX.Y.Z: ringkasan singkat` (contoh `v1.12.0: ekspor laporan stok ke Excel`). Isi detail di
  badan commit. Commit kecil yang bukan rilis (mis. hanya docs/aturan) boleh tanpa nomor versi.
- Satu commit rilis = satu nomor versi, tidak dipakai ulang. Bila owner minta push, buat juga tag beranotasi
  `git tag -a vX.Y.Z -m "ringkasan"` dan push tag-nya (`git push <remote> vX.Y.Z`).
- Format lama ("Beta-...", "Version ...", "Version-1.9.10.x", "Billing_v0.1.x") adalah riwayat; jangan diubah.
- Versi terakhir format lama: `Billing_v0.1.30` → rilis berikutnya `v1.0.0` (sudah production; menurut SemVer
  versi 0.x hanya untuk tahap pengembangan), lalu lanjut sesuai aturan di atas.
- Branch lokal `master` di-push ke `origin` branch `main`: `git push origin HEAD:main` (tag: `git push origin vX.Y.Z`).

## Ketergantungan ke Web Gudang

Billing memakai API gudang hanya untuk login dan akun: `POST /api/auth/login` (`application=billing`),
`GET /api/auth/me`, `POST /api/auth/logout`, `PUT /api/user/update` (password, biodata, ID Telegram),
`PUT /api/user/profile-update` (foto, dikirim POST + `_method=PUT`), dan (sejak Gudang v1.9.2)
`GET /api/get-user-mitra` untuk menyalin akun mitra yang belum pernah login, lewat
`App\Services\Auth\ApiAuthService`. Di test, gudang selalu dipalsukan (`FakesGudang`).

- Kontrak endpoint: `C:\xampp\htdocs\gudang-by-claude\docs\API.md` §4 dan §7.6.
- Perilaku gudang v1.7 (token akun nonaktif 401, logout mencabut token): [docs/TROUBLESHOOTING.md](docs/TROUBLESHOOTING.md) bagian Login.
