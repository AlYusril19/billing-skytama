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
| `comment` | Diskusi | **Belum ada sumber** (struktur siap) |
| `mention` | Mention | **Belum ada sumber** (struktur siap) |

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

- Sumber **comment** dan **mention** (butuh modul diskusi/komentar; struktur kategori, tab, dan `ActivityOccurred` sudah siap).
- Approval engine lintas modul dan Live Chat (di luar lingkup tahap ini).
- Notifikasi untuk proses yang belum punya alur persetujuan: refund saldo/layanan, ubah paket terjadwal, saldo awal, router offline, pembayaran online sukses/gagal, penugasan kolektif baru.
- Pengaturan preferensi notifikasi per user, pembersihan otomatis notifikasi lama, broadcast WebSocket (Reverb).
- Endpoint API v1 untuk frontend terpisah (saat ini hanya web session).
