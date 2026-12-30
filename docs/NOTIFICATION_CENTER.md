# Notification Center (notifikasi in-app)

Kotak masuk notifikasi untuk **user Billing** (admin, operator, kasir, petugas kolektif, superadmin). Dibuat 30 Nov 2026.

Jangan tertukar dengan modul **Notifikasi** lama (`notification_logs`, `App\Services\Notification\*`, menu Notifikasi): modul itu mengirim WhatsApp/Telegram ke **pelanggan** dan admin. Notification Center tidak mengirim pesan keluar apa pun.

## 1. Ringkasan

| Bagian | Isi |
|---|---|
| Lonceng header | Di sebelah avatar (`layouts/partials/navbar.blade.php`). Badge = notifikasi **belum dibaca milik user sendiri**. Dropdown memuat 8 notifikasi terbaru, ringkasan approval yang menunggu (dihitung terpisah dari unread), tombol "Tandai semua dibaca" dan "Buka Pusat Notifikasi". |
| Halaman | **Pusat Notifikasi** `/pusat-notifikasi` (`inbox.index`): kartu ringkasan (belum dibaca, approval yang bisa ditindak, mention belum dibaca), tab Semua / Approval / Diskusi / Mention / Aktivitas / Riwayat, filter server-side, pagination 20 per halaman. |
| Item | Ikon kategori, judul, ringkasan, modul, pelaku, waktu relatif, status baca, status approval, prioritas, nomor referensi, tautan "Buka"/"Tinjau", menu tandai dibaca/belum dibaca, arsipkan/kembalikan. |
| Pembaruan | Polling `GET /live/summary` (sudah ada, tiap 60 detik) kini membawa `inbox.unread`. Tanpa WebSocket. |

## 2. Arsitektur

```
Service modul asal (dalam DB::transaction)
   │  ApprovalRequested / ApprovalDecided / ActivityOccurred   ← ShouldDispatchAfterCommit
   ▼  (dibuang bila transaksi rollback; dijalankan setelah commit)
Listener (app/Listeners/NotificationCenter, auto-discovery Laravel)
   ▼
NotificationCenter service ── penerima dari permission / aturan bisnis
   ▼
user_notifications (satu baris per penerima; dedupe user + dedupe_key)
   ▲
InboxService (query milik 1 user) ← NotificationCenterController ← lonceng / halaman
LiveSummaryService::approvals()   ← jumlah approval menunggu, langsung dari tabel sumber
```

| Berkas | Peran |
|---|---|
| `database/migrations/2026_12_09_100000_create_user_notifications_table.php` | Tabel `user_notifications` |
| `app/Models/UserNotification.php` | Model, konstanta kategori, modul, prioritas, status approval |
| `app/Models/User.php` → `inboxNotifications()` | Relasi kotak masuk (bukan `notifications()` bawaan `Notifiable`) |
| `app/Events/NotificationCenter/ApprovalRequested.php` | Ada objek baru menunggu persetujuan |
| `app/Events/NotificationCenter/ApprovalDecided.php` | Persetujuan diputuskan (approved / rejected / cancelled / resolved) |
| `app/Events/NotificationCenter/ActivityOccurred.php` | Notifikasi langsung ke user tertentu (activity / system / comment / mention) |
| `app/Listeners/NotificationCenter/*` | `SendApprovalRequestNotifications`, `SyncApprovalDecision`, `SendActivityNotification` |
| `app/Services/NotificationCenter/NotificationCenter.php` | Menulis notifikasi, menentukan penerima, sinkron status approval |
| `app/Services/NotificationCenter/ApprovalSources.php` + `Sources/*` | Deskripsi tiap proses persetujuan existing (judul, referensi, tautan, permission penindak, status) |
| `app/Services/NotificationCenter/InboxService.php` | Daftar, filter, jumlah tab, ringkasan, dropdown, tandai baca, arsip — selalu lewat `$user->inboxNotifications()` |
| `app/Http/Controllers/NotificationCenterController.php` | Route `inbox.*` |
| `resources/views/notifications/center.blade.php`, `_item.blade.php`, `_dropdown.blade.php` | Tampilan |
| `public/assets/js/notifications.js` | Lonceng: muat dropdown saat dibuka, badge dari event `sky:live-summary`, polling cadangan, toast notifikasi baru |
| `public/assets/css/live.css` (bagian Notification Center) | Gaya lonceng & daftar, dropdown selebar layar di HP |

**Kenapa bukan tabel `notifications` bawaan Laravel?** Isinya kolom JSON `data`. Filter server-side yang diminta (kategori, modul, pengirim, status approval, prioritas, nomor referensi, tanggal) butuh kolom nyata ber-index, dan arsip butuh kolom sendiri. Trait `Notifiable` di `User` dibiarkan (dipakai reset password Breeze).

## 3. Tabel `user_notifications`

| Kolom | Isi |
|---|---|
| `user_id` | Penerima (pemilik). Semua akses dibatasi kolom ini. |
| `category` | `approval`, `comment`, `mention`, `activity`, `system` |
| `type` | Jenis rinci, mis. `collection_receipt.requested`, `network_action.failed` |
| `module` | `collection`, `payments`, `network`, `compensations`, `portal`, `billing`, `system` |
| `priority` | `high`, `normal`, `low` |
| `title`, `body` | Judul (≤160) & ringkasan |
| `reference` | Nomor invoice / kwitansi / dokumen untuk pencarian |
| `url` | **Path internal** objek sumber, relatif terhadap root aplikasi. Host dari luar dibuang. |
| `subject_type`, `subject_id` | Objek sumber (morph) |
| `approval_status` | `pending`, `approved`, `rejected`, `cancelled`, `resolved` (disinkronkan dari objek sumber) |
| `action_permission` | Permission penindak approval (untuk menampilkan tombol "Tinjau") |
| `actor_id`, `actor_name` | Pelaku / pengaju (nama disalin agar tetap terbaca bila user dihapus; pelanggan & sistem tanpa `actor_id`) |
| `dedupe_key` | Unik per user (`approval:{sumber}:{id}`, `decision:{sumber}:{id}:{status}`) — kirim ulang tidak membuat duplikat |
| `read_at`, `archived_at` | Status milik penerima. Arsip tidak menghapus apa pun. |

Index: `(user_id, dedupe_key)` unik, `(user_id, archived_at, read_at)`, `(user_id, category, created_at)`, `(user_id, created_at)`, `reference`.

## 4. Kategori & tab

| Kategori | Tab | Sumber saat ini |
|---|---|---|
| `approval` | Approval | 7 proses persetujuan existing (bagian 5) |
| `activity` | Aktivitas | Kabar keputusan approval ke pengaju |
| `system` | Aktivitas | Tindakan jaringan gagal |
| `comment` | Diskusi | Komentar baru pada objek yang pernah Anda komentari / Anda miliki (bagian 13) |
| `mention` | Mention | Anda disebut `@nama` di komentar (bagian 13) |

Tab **Semua** = semua yang belum diarsipkan; **Riwayat** = yang diarsipkan. Angka di tab = belum dibaca (Riwayat = jumlah arsip).

## 5. Aturan penerima

Penerima selalu dihitung dari permission atau aturan bisnis, **bukan broadcast**. `NotificationCenter::usersWithPermission()` = user aktif (`users.status = aktif`) yang memiliki permission lewat role / langsung, ditambah superadmin (role Billing `superadmin` atau role Gudang `superadmin`).

| Sumber (`ApprovalSources`) | Dipicu di | Tugas approval ke | Tidak dikirim ke | Kabar keputusan ke |
|---|---|---|---|---|
| `collection_receipt` setoran kolektif | `FieldService::report/submitReceipt` → `approve/reject` | `collection.approve-payment` | petugas pengaju (tidak boleh sahkan sendiri) | petugas pengaju saja |
| `sync_conflict` data offline bermasalah | `OfflineSyncService::sync` → `resolve` | `collection.approve-payment` (prioritas tinggi) | petugas pengaju | petugas pengaju |
| `reprint_request` cetak ulang kwitansi | `ReceiptPrintGuard::request` → `decide` | `receipts.reprint` | peminta | peminta |
| `network_action` suspend/restore | `NetworkActionService::request` (bukan auto-approve) → `approve/cancel`, pembatalan otomatis | `network.actions.approve` | pelaku pengajuan | pengaju |
| `compensation` | `CompensationService::create` → `approve/cancel` | `compensations.approve` | pelaku pengajuan | pembuat |
| `portal_change` ubah data portal | `ChangeRequestService::submit` → `approve/reject/cancel` | `portal.manage` | – | (pelanggan, lewat WA lama) |
| `portal_activation` aktivasi mandiri | `CustomerAccountService::requestActivation` → `invite/rejectRequest` | `portal.manage` | – | (pelanggan) |
| `mitra_takedown` take down invoice mitra | `MitraTakedownService::request` (bukan pengaju yang memegang izin, itu langsung dijalankan) → `approve/reject` | `mitras.invoices.takedown` (superadmin / owner) | pengaju | pengaju |
| `manual_billing` tagihan manual masa migrasi | `ManualBillingService::submit` → `approve/reject` | `billings.manual-approve` (superadmin / owner) | pengaju | pengaju |
| `billing_takedown` take down tagihan pelanggan | `BillingTakedownRequestService::request` → `approve/reject` | `billings.takedown` (admin) | pengaju | pengaju |
| Tindakan jaringan gagal (`ActivityOccurred`, kategori `system`) | `NetworkActionService::fail` | – | – | pengaju + penyetuju tindakan itu |

Aturan penting:

- **Pelaku tidak menerima notifikasi atas tindakannya sendiri.**
- **Admin tidak otomatis menjadi PIC kolektor.** Kabar "setoran disahkan/ditolak" hanya ke petugas pengaju, bukan ke semua admin.
- Notifikasi **tidak memberi akses**. Tautan diarahkan ke halaman modul asal yang tetap dijaga `perm:` masing-masing. Tombol "Tinjau" hanya tampil bila approval masih menunggu **dan** user punya `action_permission`.
- Persetujuan **tidak** dijalankan dari Notification Center. Membaca atau mengarsipkan notifikasi tidak mengubah status objek sumber.

## 6. Approval menunggu vs belum dibaca

- **Badge lonceng** = jumlah notifikasi belum dibaca milik user.
- **Approval menunggu** (kartu ringkasan, blok di dropdown) = `LiveSummaryService::approvals()`, dihitung **langsung dari tabel sumber** sesuai permission user (`receipts_pending`, `sync_conflicts`, `reprint_requests`, `network_approval`, `compensations_pending`, `portal_requests`). Angka ini tetap ada walau notifikasinya sudah dibaca atau diarsipkan, dan baru hilang setelah diputuskan di modul asal.
- Notifikasi approval yang masih `pending` **tidak bisa diarsipkan**.

### 6a. Notifikasi selesai hilang sendiri

Selesai = pindah ke **Riwayat** (`archived_at` + `read_at` diisi), tidak dihapus dan bisa dikembalikan user.

| Kejadian | Yang pindah | Kode |
|---|---|---|
| Approval diputuskan / dibatalkan | Tugasnya untuk **semua** penyetuju, bukan hanya yang memutuskan | `NotificationCenter::syncApprovalStatus` |
| Router / area pulih | Peringatan down kejadian itu | `NotificationCenter::closeAlerts` dari `NetworkAlertService` |
| Tindakan jaringan berhasil | Peringatan "gagal" sebelumnya untuk layanan itu | `closeAlerts` dari `NetworkActionService` |
| Sudah dibaca, 7 hari tidak berubah | Semua kategori selain approval menunggu | `notifications:tidy` (harian 02:45) |
| Tidak pernah dibaca 30 hari | Hanya `activity` & `system`; mention dan diskusi tetap | `notifications:tidy` |

Isi dropdown lonceng hanya yang **belum dibaca** atau **approval menunggu**; yang sudah dibaca tetap ada di Pusat Notifikasi. `notifications:tidy` juga menutup approval dan gangguan yang selesai tanpa event. Modul yang menulis notifikasi kategori `approval` tanpa `ApprovalSource` (konfirmasi bayar mitra) wajib mengisi `approval_status` dan memanggil `syncApprovalStatus` saat diputuskan.

- Saat ditampilkan, `InboxService::refreshApprovalStatuses()` menyamakan `approval_status` dengan status objek sumber (jaga-jaga perubahan yang tidak lewat event). Objek sumber yang sudah dihapus (mis. aktivasi portal ditolak) dianggap `resolved`.

## 7. Route

Semua di grup `auth` + `billing.access`. **Tidak ada permission baru**: setiap user hanya mengakses notifikasinya sendiri; id milik user lain → 404 (tidak membocorkan keberadaan).

| Method | URL | Nama | Keterangan |
|---|---|---|---|
| GET | `pusat-notifikasi` | `inbox.index` | Halaman. Query: `tab`, `q`, `from`, `to`, `module`, `actor`, `read` (`unread`/`read`), `approval`, `priority`, `page` |
| GET | `pusat-notifikasi/lonceng` | `inbox.dropdown` | HTML parsial dropdown (throttle 120/menit) |
| POST | `pusat-notifikasi/baca-semua` | `inbox.read-all` | Tandai semua dibaca (opsional `tab`) |
| GET | `pusat-notifikasi/{id}/buka` | `inbox.open` | Tandai dibaca lalu redirect ke objek sumber |
| POST | `pusat-notifikasi/{id}/baca` | `inbox.read` | |
| POST | `pusat-notifikasi/{id}/belum-dibaca` | `inbox.unread` | |
| POST | `pusat-notifikasi/{id}/arsip` | `inbox.archive` | Ditolak untuk approval yang masih menunggu |
| POST | `pusat-notifikasi/{id}/pulihkan` | `inbox.restore` | |
| GET | `live/summary` | `live.summary` | (sudah ada) kini berisi `inbox: {unread, latest_id, latest_title, url}` |

Tindakan POST menjawab JSON (`message`, `unread`) bila diminta `Accept: application/json`, selain itu redirect kembali dengan flash.

## 8. Realtime & fallback

Reverb/Echo **tidak dipasang**: server dev XAMPP Windows dan prod Debian tidak punya proses WebSocket, dan modul live yang ada sudah berbasis polling. Lonceng memakai mekanisme yang sama:

1. `live.js` (Badges) memanggil `/live/summary` tiap 60 detik saat tab terlihat, lalu mengirim event `sky:live-summary`.
2. `notifications.js` memperbarui badge dari `inbox.unread` dan menampilkan toast bila `latest_id` bertambah (sekali per notifikasi per tab).
3. Bila event tidak datang dalam 75 detik, lonceng mem-polling `/live/summary` sendiri.
4. Isi dropdown selalu diambil baru dari server saat dibuka.

Bila suatu saat Reverb dipasang, cukup memancarkan event broadcast dari listener; polling tetap menjadi cadangan.

## 9. Menambah notifikasi dari modul lain

**Approval baru (proses persetujuan yang sudah ada di modul itu):**

1. Buat kelas di `app/Services/NotificationCenter/Sources/` yang mewarisi `ApprovalSource` (key, model, module, permission penindak, title, body, reference, reviewUrl, status ternormalisasi; opsional requesterId/requesterName/excludedApproverIds/decisionTitle/priority).
2. Daftarkan di `ApprovalSources::SOURCES`.
3. Di service modul, di dalam transaksi yang sama dengan pembuatan / keputusan:
   ```php
   ApprovalRequested::dispatch('kunci_sumber', $model->id, $actor?->id);
   ApprovalDecided::dispatch('kunci_sumber', $model->id, 'approved', $actor->id, $catatan);
   ```
4. Bila perlu angka "approval menunggu", tambahkan definisi di `LiveSummaryService` dan kuncinya di `APPROVAL_KEYS`.

**Aktivitas / sistem / mention ke user tertentu:**

```php
ActivityOccurred::dispatch([$userId], [
    'category' => 'activity',            // activity | system | comment | mention
    'type' => 'modul.kejadian',
    'module' => 'billing',
    'title' => 'Judul singkat',
    'body' => 'Ringkasan',
    'reference' => $invoice->invoice_number,
    'url' => route('billings.show', $invoice),
    'subject_type' => $invoice->getMorphClass(), 'subject_id' => $invoice->id,
    'actor_id' => $actor->id, 'actor_name' => $actor->name,
    'dedupe_key' => 'modul.kejadian:'.$invoice->id,
]);
```

Penerima ditentukan modul pemanggil (mis. pemilik tugas, atau `app(NotificationCenter::class)->usersWithPermission('x')`). Jangan mengirim ke semua user. Kegagalan listener ditangkap `rescue()` sehingga tidak menggagalkan proses bisnis.

## 10. Testing

`tests/Feature/NotificationCenterTest.php` (16 test) ditambah satu pemeriksaan di `Portal/CustomerPortalTest`: penerima per permission (termasuk superadmin Gudang, bukan kasir/petugas pengaju), notifikasi hanya setelah commit, tidak ada notifikasi bila transaksi gagal, keputusan memperbarui status & hanya mengabari pengaju, cetak ulang hanya ke `receipts.reprint`, kompensasi, badge & dropdown (8 terbaru + approval), `/live/summary` (fallback polling), pagination & tab, filter & pencarian, tandai dibaca/belum/semua, notifikasi user lain → 404, tautan sumber tanpa memberi akses & URL luar dibuang, approval tetap ada walau dibaca/diarsipkan, tombol Tinjau butuh permission, semua peran bisa membuka halamannya.

Tidak diuji otomatis: perilaku JavaScript lonceng di browser (diperiksa manual di desktop & 375 px).

## 11. Troubleshooting

| Gejala | Periksa |
|---|---|
| Tidak ada notifikasi approval | Apakah penerima punya permission penindak (Hak Akses) dan `users.status = aktif`? Pelaku sendiri tidak menerima. Apakah transaksi commit (event dibuang bila rollback)? `php artisan event:list` harus menampilkan 3 listener NotificationCenter (bila `event:cache` dipakai di prod, jalankan ulang setelah deploy). |
| Badge tidak berubah | Tab tersembunyi tidak polling. Cek `GET /live/summary` di DevTools berisi `inbox`. Lonceng hanya untuk user login. |
| Notifikasi dobel | Tidak mungkin untuk `dedupe_key` yang sama per user; periksa `type`/`dedupe_key` di modul pemanggil. |
| Status approval di notifikasi tidak sesuai | Dibetulkan otomatis saat ditampilkan; event `ApprovalDecided` mungkin belum dipasang di jalur keputusan baru. |
| Tautan "Buka" → 403 | Benar: notifikasi tidak memberi akses. Atur permission user di modul asal. |
| Listener error | Ditangkap `rescue()` dan dicatat di `storage/logs/laravel.log`. Proses bisnis tetap jalan. |

## 12. Belum diimplementasikan (tahap berikutnya)

- Approval engine lintas modul.
- Komentar pada objek lain (customer, layanan, tindakan jaringan, kompensasi): cukup tambah entri di `CommentSubjects::TYPES`.
- Gambar di komentar, lampiran non-gambar di chat, edit komentar, chat grup, WebSocket untuk chat, pembersihan otomatis gambar chat lama.
- Notifikasi untuk proses yang belum punya alur persetujuan: refund saldo/layanan, ubah paket terjadwal, saldo awal, router offline, pembayaran online sukses/gagal, penugasan kolektif baru.
- Pengaturan preferensi notifikasi per user, pembersihan otomatis notifikasi lama, broadcast WebSocket (Reverb).
- Endpoint API v1 untuk frontend terpisah (saat ini hanya web session).

## 13. Diskusi (komentar + @mention)

Komentar kontekstual untuk evaluasi terarah. Polymorphic: tabel `comments` (`commentable_type/id`, `user_id`, `body`, soft delete) + `comment_mentions` (komentar ↔ user yang disebut).

| Kunci URL | Objek | Boleh lihat & komentar bila punya salah satu | Pemilik (selalu boleh) | Tempat panel/tombol |
|---|---|---|---|---|
| `tagihan` | `Billing` | `billings.view` | petugas kolektif yang sedang ditugasi tagihan itu | panel di detail tagihan |
| `pembayaran` | `Payment` | `payments.view`, `billings.view`, `cashier.report` | pencatat pembayaran + petugas setoran asalnya | ikon diskusi di baris pembayaran (detail tagihan, laporan pembayaran) |
| `setoran` | `CollectionReceipt` | `collection.view`, `collection.approve-payment` | petugas penyetor | ikon di daftar setoran, tautan di tugas petugas |
| `penugasan` | `CollectionAssignment` | `collection.view` | petugas yang ditugasi | panel di detail penugasan & halaman tugas petugas |
| `kunjungan` | `CollectionVisit` | `collection.view`, `collection.approve-payment` | petugas yang berkunjung | tautan di riwayat kunjungan |

Aturan (semua di `App\Services\Discussion\CommentSubjects` + `CommentService`):

- **Anti-IDOR**: setiap route `komentar/{tipe}/{id}` memanggil `canView()` (user aktif, punya akses Billing, permission di tabel atau pemilik). Gagal → 403; tipe tak dikenal → 404. Hapus komentar milik objek yang tak boleh dilihat → 404.
- **Mention** hanya untuk user yang berhak melihat objek (`viewerIds()`); autocomplete `GET komentar/{tipe}/{id}/pengguna?q=` hanya mengembalikan mereka. Mention ke user tanpa akses → error validasi `body`, komentar tidak disimpan.
- **Penerima notifikasi** (lewat `ActivityOccurred`, setelah commit, `dedupe_key = comment:{id}`): yang di-mention → kategori `mention`; pengomentar sebelumnya + pemilik objek → kategori `comment`; penulis tidak pernah menerima; semua penerima disaring ulang dengan `viewerIds()`. Tautan notifikasi = `komentar/{tipe}/{id}#komentar-{id}`.
- Hanya **penulis** yang bisa menghapus (soft delete, tampil "Komentar dihapus oleh penulisnya"). Tidak ada edit.
- Isi di-escape; `@Nama` hanya disorot (`Comment::renderedBody()`). Audit: `comment.created`, `comment.deleted`.
- Komponen: `<x-comments :subject="$model" />` (panel) dan `<x-comment-link :subject="$model" />` (ikon ke halaman diskusi). JS: `public/assets/js/comments.js`.

## 14. Pesan (chat privat 1-on-1)

- Tabel `chat_conversations` (pasangan unik `user_one_id < user_two_id`, `last_message_at`) dan `chat_messages` (`sender_id`, `body`, `read_at`).
- **Privat penuh**: semua query lewat `ChatConversation::forUser()`; selain dua peserta (termasuk superadmin) → 404. Isi chat **tidak** dicatat di audit log dan tidak ada menu admin untuk membacanya (keputusan default, lihat DECISIONS).
- Lawan bicara: user aktif yang punya akses Billing (`ChatService::canChatWith`), bukan diri sendiri.
- Realtime = polling: `chat.js` memanggil `GET pesan/{id}/baru?after={id}` tiap 4 detik saat tab terlihat (30 detik saat tersembunyi, backoff saat gagal). Respons berisi pesan baru + `read_up_to` (tanda ✓✓ dibaca). Membuka/polling menandai pesan masuk dibaca.
- Badge ikon **Pesan** di header berasal dari `GET /live/summary` → `chat: {unread, latest_id, latest_from, url}` (tiap ±60 detik); `notifications.js` menampilkan toast "Pesan baru dari …" kecuali sedang membuka percakapan itu.
- Pesan chat **tidak** masuk Notification Center (agar kotak masuk tidak banjir); cukup badge + toast.
- **Gambar** (satu per pesan, boleh tanpa teks; tombol gambar, atau tempel dari clipboard):
  - Tidak ada ukuran minimal. Hasil akhir yang disimpan **selalu ≤ 250 KB** (`ChatImageCompressor::MAX_BYTES`).
  - Browser (`chat.js`) mengompres dulu sebelum unggah: WebP (JPEG bila browser tidak mendukung), sisi terpanjang ≤ 1600 px, kualitas 0,78 → 0,40 bertahap, lalu dimensi diperkecil 20% per putaran sampai ≤ 250 KB. File asli tidak ikut terkirim.
  - Server (`App\Services\Chat\ChatImageCompressor`, GD) **selalu** meng-encode ulang dengan aturan yang sama: menjamin batas walau JS dilewati, membuang EXIF (termasuk lokasi GPS foto HP) setelah memutar sesuai orientasinya, dan menolak file yang bukan gambar. Masukan mentah maks. 20 MB / 50 megapiksel (`ChatMessage::MAX_UPLOAD_KB`, `MAX_SOURCE_PIXELS`); format JPG, PNG, WebP, GIF (frame pertama), BMP. HEIC hanya lewat browser yang bisa membacanya (iPhone biasanya mengirim JPEG).
  - Disimpan di disk privat `local` (`storage/app/private/chat-images/Y/m/…`, nama acak) **terenkripsi**, kolom `image_path`, `image_size`, `image_width`, `image_height`. Diunduh lewat `GET pesan/{id}/gambar/{pesan}` yang mengecek peserta (selain dua peserta → 404).

### 14c. Balas, data yang dibahas, pesan suara

**Balas (reply).** Tombol balas di samping setiap bubble. Kolom `chat_messages.reply_to_id` (hanya pesan di percakapan yang sama, selain itu 422). Balasan menampilkan kutipan (pengirim + cuplikan, atau "Foto" / "Pesan suara"); klik kutipan → lompat ke pesan asli dan disorot.

**Pembahasan terarah (data tertaut).** Kolom `ref_type` + `ref_id` memakai kunci `CommentSubjects::TYPES` (tagihan, pembayaran, setoran, penugasan, kunjungan).
- Masuk dari tombol **Bahas via chat** di panel Diskusi (detail tagihan, penugasan, tugas petugas, dan halaman diskusi setiap objek) → `pesan?ref=tagihan:12` → pilih rekan → `pesan/{id}?ref=…`. Composer menampilkan chip "Membahas …"; data menempel di **pesan berikutnya** saja, lalu chip hilang.
- Pengirim wajib berhak melihat data itu (`CommentSubjects::canView`), selain itu 422. `?ref` ke data yang tidak boleh dilihat diabaikan.
- Kartu di bubble: judul + 4 baris ringkasan + tautan **Buka data** & **Diskusi**. Penerima yang **tidak** berhak hanya melihat jenisnya ("Tagihan (tidak bisa Anda buka)"), tanpa nomor, pelanggan, atau nominal.
- Balasan atas pesan bertaut membawa label topiknya di kutipan (`reply.ref_label`), sehingga rangkaian evaluasi tetap jelas.

**Pesan suara (VN).**
- Direkam di browser (`MediaRecorder`): mono, echo/noise suppression, **Opus 16 kbps** di WebM/Ogg (Chrome, Edge, Firefox, Android) ≈ 105–120 KB per menit (diukur: 14 kbps). Safari/iPhone memakai AAC (MP4) bitrate rendah. Maks. 5 menit; mikrofon dilepas setelah selesai.
- Server tidak punya ffmpeg, jadi tidak mengubah audio; `ChatVoiceNote` **memeriksa**: magic bytes (WebM `1A45DFA3`, Ogg `OggS`, MP4 `ftyp`), durasi 1–300 detik, ukuran ≤ 1,5 MB, dan rata-rata bitrate ≤ 40 kbps (Opus) / 72 kbps (AAC) + 24 KB header. Rekaman "bengkak" ditolak.
- Disimpan terenkripsi (`ChatFileCipher`) di `chat-voice/Y/m/…`, kolom `voice_path`, `voice_mime`, `voice_size`, `voice_duration`. Diputar lewat `GET pesan/{id}/suara/{pesan}` (hanya peserta, no-store).
- Pemutar sendiri (putar/jeda, progres, 1x/1,5x/2x) memakai durasi dari server karena file WebM rekaman browser tidak menyimpan durasi. Satu pesan suara diputar pada satu waktu.
- Rekam suara butuh **HTTPS** (atau localhost) dan izin mikrofon.

### 14a. Keamanan chat

| Lapisan | Perlindungan |
|---|---|
| Akses | Semua query lewat `ChatConversation::forUser()`; selain dua peserta (termasuk admin/superadmin) → 404, tidak membocorkan keberadaan percakapan. User nonaktif / tanpa akses Billing → 403 (`ChatService::canUse`). |
| Isi pesan di DB | Cast `encrypted` (AES-256-CBC + MAC, `APP_KEY`). Dump/backup DB, phpMyAdmin, atau admin server tidak bisa membaca isi chat langsung. |
| File gambar | `ChatFileCipher`: AES-256-GCM biner (kunci HKDF dari `APP_KEY`), format `SKC1|iv|tag|ciphertext`, overhead 32 byte, sehingga file di disk tetap ≤ 250 KB. Gambar dikompres ke 250 KB − 32 byte. |
| Browser | Middleware `PrivateNoStore` di semua route `pesan/*`: `Cache-Control: no-store`, `Pragma: no-cache`, `Referrer-Policy: no-referrer`, `X-Robots-Tag: noindex`, `nosniff`. Tombol Back setelah logout di komputer bersama tidak menampilkan chat dari cache. |
| XSS | Isi selalu di-escape (Blade) / `textContent` (JS). |
| Audit & log | Isi chat tidak pernah ditulis ke `audit_logs`, notifikasi, atau toast (toast hanya nama pengirim). |

**Rotasi `APP_KEY`**: isi chat & gambar lama hanya terbaca bila kunci lama dimasukkan ke `APP_PREVIOUS_KEYS` (dipakai cast `encrypted` dan `ChatFileCipher`). Kehilangan `APP_KEY` = chat lama tidak bisa dibuka lagi; ikutkan `.env` (secara aman) dalam backup.

### 14b. Status online

- Kolom `users.last_seen_at`, diperbarui middleware `TrackPresence` (grup web) pada setiap request login, paling sering 1x/menit per session, lewat query langsung (tanpa event model). Polling `/live/summary` (±60 detik) menjaga status selama aplikasi terbuka.
- `App\Support\Presence`: **Online** bila terlihat ≤ 3 menit terakhir; selain itu "Aktif 5 menit lalu", "Aktif 2 jam lalu", "Aktif kemarin 14:20", atau tanggal; "Belum pernah aktif" bila kosong.
- Tampil di kepala percakapan (titik hijau pada avatar + label) dan titik hijau di daftar percakapan. Polling chat (`pesan/{id}/baru`) mengirim `presence: {online, label}` tiap 4 detik sehingga label berubah tanpa refresh.

| Route | Fungsi |
|---|---|
| `GET pesan` | daftar percakapan |
| `GET pesan/cari-pengguna?q=` | cari user untuk mulai chat (JSON) |
| `POST pesan/mulai/{user}` | buka / buat percakapan |
| `GET pesan/{id}` | percakapan (menandai dibaca) |
| `GET pesan/{id}/baru?after=` | polling (throttle 240/menit) |
| `POST pesan/{id}` | kirim teks (maks 2000 karakter), `image` atau `voice` + `voice_duration`, opsional `reply_to`, `ref_type` + `ref_id` (throttle 60/menit) |
| `GET pesan/{id}/gambar/{pesan}` | gambar chat, hanya peserta |
| `GET pesan/{id}/suara/{pesan}` | pesan suara, hanya peserta |
| `GET pesan?ref=tagihan:12` | pilih rekan untuk membahas data (dari tombol "Bahas via chat") |

Tes: `tests/Feature/DiscussionAndChatTest.php`.
