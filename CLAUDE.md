# Panduan Agent AI — Web Billing

Aturan dan peta proyek ini ada di dokumen berikut. Baca sebelum mengubah apa pun:

1. [docs/AI_GUIDELINES.md](docs/AI_GUIDELINES.md) — prinsip kerja, larangan tanpa izin, pola wajib, peta cepat.
2. [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md) — konvensi & checklist fitur.
3. [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) — letak kode. Indeks lengkap: [docs/README.md](docs/README.md).

Port dev 8081, DB clone `by_claude_billing` (jangan sentuh DB `billing` asli).

## Ketergantungan ke Web Gudang

Billing memakai API gudang hanya untuk login dan akun: `POST /api/auth/login` (`application=billing`),
`GET /api/auth/me`, `POST /api/auth/logout`, `PUT /api/user/update` (password, biodata, ID Telegram),
`PUT /api/user/profile-update` (foto, dikirim POST + `_method=PUT`), dan (sejak Gudang v1.9.2)
`GET /api/get-user-mitra` untuk menyalin akun mitra yang belum pernah login, lewat
`App\Services\Auth\ApiAuthService`. Di test, gudang selalu dipalsukan (`FakesGudang`).

- Kontrak endpoint: `C:\xampp\htdocs\gudang-by-claude\docs\API.md` §4 dan §7.6.
- Perilaku gudang v1.7 (token akun nonaktif 401, logout mencabut token): [docs/TROUBLESHOOTING.md](docs/TROUBLESHOOTING.md) bagian Login.
