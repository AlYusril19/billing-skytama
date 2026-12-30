<?php

/**
 * Generator dokumentasi database: docs/database/SCHEMA.md + docs/database/ERD.md.
 *
 * Membaca struktur AKTUAL dari database yang dipakai .env (information_schema),
 * memetakan tabel ke model Eloquent (app/Models & landing/src/Models) dan
 * mencocokkan tabel dengan file migration. Tidak mengubah data apa pun.
 *
 * Jalankan dari root proyek setelah `php artisan migrate`:
 *     php docs/tools/gen_schema.php
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$root = realpath(__DIR__.'/../..');
$db = DB::getDatabaseName();

// ── Modul & deskripsi singkat tiap tabel (ditulis manual, diverifikasi terhadap kode) ──
$modules = [
    'Pelanggan & layanan' => [
        'customers' => 'Data pelanggan (soft delete = arsip / blacklist). NIK & NPWP unik; phone boleh kosong & boleh sama.',
        'code_sequences' => 'Penghitung nomor urut kode (mis. customer_code) per periode reset; dikunci saat dipakai.',
        'customer_files' => 'Berkas lampiran customer.',
        'customer_ratings' => 'Rating pelanggan semu 1–10 (tabel turunan, dihitung harian `customers:rate`): skor, tier prioritas, kandidat undian, rincian komponen JSON, versi rumus. Pelanggan terarsip tidak dinilai.',
        'customer_services' => 'Layanan internet pelanggan (aturan: 1 customer = 1 layanan aktif). Status pending/active/suspended/terminated.',
        'service_catalogs' => 'Katalog / kelompok layanan (induk paket).',
        'service_packages' => 'Paket internet & harga bulanan (sumber harga untuk billing dan landing page).',
        'service_package_changes' => 'Riwayat & jadwal ubah paket (upgrade prorata / downgrade siklus berikutnya).',
        'service_connections' => 'Pemetaan layanan ke router MikroTik & PPPoE secret; monitoring IP layanan dedicated/mitra (ip_*).',
    ],
    'Penagihan' => [
        'billing_periods' => 'Periode tagihan bulanan (kode BPYYYYMM), status draft/generated/closed.',
        'billings' => 'Tagihan (invoice) per layanan per periode. Status unpaid/paid/cancelled; snapshot nama, paket, nomor layanan.',
        'collection_targets' => 'Snapshot Target 1/2 penagihan PERUSAHAAN per periode.',
        'compensation_applications' => 'Penerapan kompensasi ke tagihan (potongan).',
        'customer_compensations' => 'Pengajuan kompensasi gangguan (draft/approved/cancelled).',
        'receipt_prints' => 'Log setiap kali kwitansi (kasir KWK, pembayaran KWP, kolektif) dibuka dalam mode cetak: original / reprint, dasar izin (first, own_limit, admin, approved).',
        'receipt_reprint_requests' => 'Permintaan cetak ulang kwitansi di luar batas (lebih dari 3x / lewat hari transaksi): pending → approved/rejected oleh admin (receipts.reprint), approved → used setelah dicetak.',
        'cashier_offices' => 'Kantor kasir (geofence): titik latitude/longitude + radius_m. Akun role kasir-magang hanya bisa menyimpan pembayaran lewat APK dari dalam radius kantor aktif; kasir lain bebas. Lokasi transaksi dicatat di audit_logs.',
        'cashier_receipts' => 'Kwitansi loket kasir (KWK-yymmdd-nnnn): satu transaksi tunai di kantor; uang diterima, kembalian, titipan deposit, snapshot rincian tagihan (items). Baris payments menunjuk lewat cashier_receipt_id.',
        'opening_balance_batches' => 'Batch impor saldo awal (migrasi piutang dari pembukuan lama): total, total kontrol, ID tagihan/deposit di items, status posted/reverted.',
    ],
    'Pembayaran & saldo' => [
        'manual_billing_requests' => 'Pengajuan tagihan manual masa migrasi per pelanggan: daftar perubahan per layanan per bulan (items), total sebelum-sesudah, dan keputusan superadmin / owner.',
        'billing_takedown_requests' => 'Pengajuan take down / koreksi tagihan pelanggan biasa oleh operator: isian form (payload), total sebelum-sesudah, dan keputusan pemegang billings.takedown.',
        'payment_cancellations' => 'Pengajuan pembatalan transaksi salah catat: jenis (kind) + subject_id, alasan, salinan data, dan keputusan pemegang payments.cancel-approve.',
        'cancelled_transactions' => 'Arsip baris uang yang dibatalkan (pembayaran, deposit, pemakaian saldo, refund deposit): sumber, id asli, dan salinan isinya. Dibaca API finance agar id yang sama tetap terkirim berstatus dibatalkan.',
        'payments' => 'Pembayaran tagihan (manual, Duitku, deposit, setoran kolektif yang disahkan). Info bank transfer (bank asal & rekening tujuan) & verifikasi.',
        'company_bank_accounts' => 'Rekening perusahaan = rekening tujuan transfer pelanggan (bank, nomor, atas nama, aktif). Dirujuk payments / customer_deposits / collection_receipts.destination_account_id untuk pencocokan mutasi; bank & nomor dikunci setelah dipakai.',
        'online_payments' => 'Transaksi Duitku (checkout, status, callback) untuk tagihan / isi saldo.',
        'customer_deposits' => 'Saldo / deposit pelanggan (manual, kelebihan bayar, online, refund layanan).',
        'deposit_allocations' => 'Pemakaian saldo deposit untuk membayar tagihan.',
        'deposit_refunds' => 'Refund saldo deposit ke pelanggan.',
        'service_refunds' => 'Antrian refund saat layanan diputus (sisa hari prabayar).',
    ],
    'Penagihan kolektif' => [
        'collection_collectors' => 'User yang ditunjuk sebagai petugas kolektif (aktif/nonaktif, tim).',
        'collection_teams' => 'Tim / kelompok penagihan.',
        'collection_village_pics' => 'PIC penagihan per desa (riwayat: baris lama ditutup ended_at).',
        'collection_assignments' => 'Penugasan pelanggan ke petugas per periode (snapshot nominal tanggung jawab).',
        'collection_assignment_billings' => 'Tagihan yang tercakup dalam penugasan + outstanding saat ditugaskan.',
        'collection_visits' => 'Hasil kunjungan petugas (status tindak lanjut, janji bayar, nomor kwitansi).',
        'collection_receipts' => 'Setoran petugas (pending → disahkan menjadi payment / ditolak).',
        'collection_collector_targets' => 'Target khusus / snapshot target petugas & tim per periode.',
        'collection_sync_items' => 'Transaksi offline dari aplikasi petugas (idempotensi UUID, hasil & konflik).',
        'collection_sync_states' => 'Status sinkronisasi terakhir per petugas / perangkat.',
        'collection_duty_sessions' => 'Sesi "bertugas" petugas (dimulai & diakhiri petugas di APK); lokasi berkala hanya dicatat di dalam sesi ini.',
        'collection_locations' => 'Titik lokasi berkala petugas saat bertugas (idempotent per UUID); dihapus otomatis setelah masa simpan (bawaan 90 hari).',
    ],
    'Portal pelanggan' => [
        'customer_accounts' => 'Akun login portal pelanggan (guard customer).',
        'customer_account_tokens' => 'Token API portal pelanggan.',
        'customer_change_requests' => 'Permintaan ubah data pelanggan dari portal (disetujui admin).',
    ],
    'Jaringan MikroTik' => [
        'network_routers' => 'Router MikroTik (kredensial terenkripsi).',
        'network_actions' => 'Tindakan suspend / restore (persetujuan, antrian, verifikasi router).',
        'network_action_logs' => 'Log langkah eksekusi tindakan jaringan.',
        'network_sync_logs' => 'Log sinkronisasi PPPoE secret (dipangkas model:prune).',
        'network_monitor_events' => 'Riwayat gangguan client (PPPoE / dedicated, priority high di details) / router / area; dipangkas 90 hari setelah selesai.',
        'revenue_shares' => 'Revenue share / cashback pelanggan mitra per tagihan lunas (terpisah dari invoice), dicairkan admin.',
        'mitra_bandwidth_changes' => 'Riwayat bandwidth & harga internet per Mbps mitra reseller per tanggal berlaku (dasar hitung cashback prorata upgrade).',
        'mitra_invoice_takedowns' => 'Permintaan take down (pembatalan) invoice mitra satu bulan yang belum dibayar; disetujui / ditolak pemegang mitras.invoices.takedown (superadmin / owner).',
        'mitra_payment_confirmations' => 'Konfirmasi pembayaran manual dari portal mitra: bukti transfer, bank asal, rekening tujuan, nominal, tanggal; diputuskan pemegang payments.create (diterima → payment_id).',
    ],
    'Notifikasi, konfigurasi & audit' => [
        'notification_logs' => 'Antrian & riwayat WhatsApp / Telegram (pending/sending/sent/failed).',
        'user_notifications' => 'Notification Center: notifikasi in-app per user (kategori approval/comment/mention/activity/system, status baca & arsip, status approval disinkronkan dari objek sumber). Lihat NOTIFICATION_CENTER.md.',
        'comments' => 'Diskusi: komentar polymorphic pada tagihan/pembayaran/setoran/penugasan/kunjungan (soft delete oleh penulis). Lihat NOTIFICATION_CENTER.md bagian 13.',
        'comment_mentions' => 'User yang di-mention (@nama) di sebuah komentar; hanya user yang berhak melihat objeknya.',
        'chat_conversations' => 'Chat privat 1-on-1: pasangan user unik (user_one_id < user_two_id). Hanya dua peserta yang bisa membaca.',
        'chat_messages' => 'Isi pesan chat privat, TERENKRIPSI (cast encrypted, APP_KEY), dan/atau satu gambar ≤ 250 KB atau pesan suara terenkripsi di disk privat; reply_to_id (balasan), ref_type/ref_id (data yang dibahas) + read_at. Tidak dicatat di audit log.',
        'configurations' => 'Konfigurasi aplikasi key-value (perusahaan, billing, notifikasi, target, prorata).',
        'audit_logs' => 'Audit trail (hanya tambah; trigger DB menolak update/delete).',
        'integration_settings' => 'Koneksi API keluar diatur dari web (Gudang, WhatsApp, Telegram, Duitku), menimpa .env; satu baris per field, rahasia terenkripsi APP_KEY.',
        'api_clients' => 'Klien API per project (web teknisi, web finance): hash SHA-256 API key, permission, whitelist IP, terakhir dipakai.',
    ],
    'Landing page' => [
        'landing_settings' => 'Pengaturan landing (WA admin/sales, hero, profil, SEO).',
        'landing_banners' => 'Slider / banner.',
        'landing_addon_services' => 'Katalog layanan tambahan (CCTV, hosting, dll.).',
        'landing_posts' => 'Berita / acara / karir.',
        'landing_gallery_items' => 'Galeri foto (soft delete = arsip).',
        'landing_package_displays' => 'Info pemasaran & status publikasi paket (harga tetap dari service_packages).',
        'landing_promos' => 'Promo paket.',
        'landing_promo_package' => 'Pivot promo ↔ paket.',
    ],
    'User & hak akses' => [
        'user_themes' => 'Tema tampilan pilihan pengguna (JSON); tidak ada baris = tampilan bawaan.',
        'users' => 'User Billing (salinan user Gudang: master_user_id, role Gudang, status).',
        'roles' => 'Role spatie (superadmin, admin, operator, kolektif + role kustom).',
        'permissions' => 'Permission spatie (daftar resmi di App\\Support\\Permissions).',
        'role_has_permissions' => 'Pivot role ↔ permission.',
        'model_has_roles' => 'Pivot user ↔ role.',
        'model_has_permissions' => 'Pivot user ↔ permission langsung (tidak dipakai aplikasi; permission diberikan lewat role).',
        'password_reset_tokens' => 'Bawaan Laravel (fitur reset password lokal dinonaktifkan; login via Gudang).',
    ],
    'Infrastruktur Laravel' => [
        'sessions' => 'Session web (SESSION_DRIVER=database).',
        'cache' => 'Cache database (CACHE_STORE=database).',
        'cache_locks' => 'Lock cache.',
        'jobs' => 'Antrian job (QUEUE_CONNECTION=database), mis. ExecuteNetworkAction.',
        'job_batches' => 'Batch job bawaan Laravel.',
        'failed_jobs' => 'Job gagal.',
        'migrations' => 'Riwayat migration.',
    ],
];

// ── Peta tabel → model ──
$models = [];
foreach ([['app/Models', 'App\\Models\\'], ['landing/src/Models', 'Landing\\Models\\']] as [$dir, $ns]) {
    foreach (glob($root.'/'.$dir.'/*.php') as $file) {
        $class = $ns.basename($file, '.php');
        if (! class_exists($class)) {
            continue;
        }
        $ref = new ReflectionClass($class);
        if ($ref->isAbstract() || ! $ref->isSubclassOf(Model::class)) {
            continue;
        }
        $models[(new $class)->getTable()][] = str_replace('\\\\', '\\', $class);
    }
}

// ── Tabel yang dibuat / diubah oleh migration ──
$migrationText = '';
foreach (array_merge(glob($root.'/database/migrations/*.php'), glob($root.'/landing/database/migrations/*.php'), glob($root.'/vendor/spatie/laravel-permission/database/migrations/*.stub') ?: []) as $f) {
    $migrationText .= file_get_contents($f);
}

$tables = collect(DB::select('SELECT table_name AS name, table_comment AS comment FROM information_schema.tables WHERE table_schema = ? ORDER BY table_name', [$db]))->pluck('name')->all();
$columns = collect(DB::select('SELECT table_name, column_name, column_type, is_nullable, column_default, column_key, extra FROM information_schema.columns WHERE table_schema = ? ORDER BY table_name, ordinal_position', [$db]))->groupBy('table_name');
$fks = collect(DB::select('SELECT k.table_name, k.column_name, k.referenced_table_name, k.referenced_column_name, r.delete_rule FROM information_schema.key_column_usage k JOIN information_schema.referential_constraints r ON r.constraint_name = k.constraint_name AND r.constraint_schema = k.table_schema WHERE k.table_schema = ? AND k.referenced_table_name IS NOT NULL', [$db]))->groupBy('table_name');
$indexes = collect(DB::select('SELECT table_name, index_name, non_unique, GROUP_CONCAT(column_name ORDER BY seq_in_index) AS cols FROM information_schema.statistics WHERE table_schema = ? GROUP BY table_name, index_name, non_unique', [$db]))->groupBy('table_name');
$triggers = collect(DB::select('SELECT event_object_table AS t, trigger_name AS name, action_timing AS timing, event_manipulation AS event FROM information_schema.triggers WHERE trigger_schema = ?', [$db]))->groupBy('t');

$described = collect($modules)->flatMap(fn ($t) => $t);
$moduleOf = collect($modules)->flatMap(fn ($t, $m) => collect($t)->map(fn () => $m));
$unknown = array_values(array_diff($tables, $described->keys()->all()));

$md = fn ($s) => str_replace('|', '\\|', (string) $s);
$out = [];
$out[] = '# Skema Database (dibuat otomatis)';
$out[] = '';
$out[] = '> **Jangan edit manual.** Dibuat oleh `php docs/tools/gen_schema.php` dari struktur aktual database `'.$db.'` pada '.now()->format('Y-m-d H:i').'.';
$out[] = '> Penjelasan konsep, aturan & alur transaksi: [DATABASE.md](../DATABASE.md). Diagram relasi: [ERD.md](ERD.md).';
$out[] = '';
$out[] = 'Total **'.count($tables).' tabel**. Kolom `Kunci`: PRI = primary key, UNI = unik, MUL = ter-index / foreign key.';
$out[] = '';
if ($unknown) {
    $out[] = '> ⚠️ Tabel tanpa deskripsi di generator (tambahkan ke `$modules`): '.implode(', ', $unknown);
    $out[] = '';
}
$out[] = '## Daftar isi';
$out[] = '';
foreach ($modules as $module => $list) {
    $present = array_values(array_intersect(array_keys($list), $tables));
    if ($present) {
        $out[] = '- **'.$module.'**: '.implode(', ', array_map(fn ($t) => '['.$t.'](#'.$t.')', $present));
    }
}
$out[] = '';

foreach ($modules as $module => $list) {
    $present = array_values(array_intersect(array_keys($list), $tables));
    if (! $present) {
        continue;
    }
    $out[] = '## '.$module;
    $out[] = '';
    foreach ($present as $table) {
        $cols = $columns[$table] ?? collect();
        $soft = $cols->contains(fn ($c) => $c->column_name === 'deleted_at');
        $inMigration = str_contains($migrationText, "'".$table."'") || str_contains($migrationText, '"'.$table.'"') || in_array($table, ['roles', 'permissions', 'role_has_permissions', 'model_has_roles', 'model_has_permissions', 'migrations'], true);

        $out[] = '### '.$table;
        $out[] = '';
        $out[] = $list[$table];
        $meta = [];
        if (! empty($models[$table])) {
            $meta[] = 'Model: `'.implode('`, `', $models[$table]).'`';
        }
        if ($soft) {
            $meta[] = 'Soft delete (`deleted_at`)';
        }
        if (! $inMigration) {
            $meta[] = '⚠️ tidak ditemukan di file migration';
        }
        if (! empty($triggers[$table])) {
            $meta[] = 'Trigger: '.$triggers[$table]->map(fn ($t) => '`'.$t->name.'` ('.$t->timing.' '.$t->event.')')->implode(', ');
        }
        if ($meta) {
            $out[] = '';
            $out[] = implode(' · ', $meta);
        }
        $out[] = '';
        $out[] = '| Kolom | Tipe | Null | Default | Kunci |';
        $out[] = '|---|---|---|---|---|';
        foreach ($cols as $c) {
            $default = $c->column_default === null ? '' : ($c->column_default === 'NULL' ? '' : '`'.$md(trim($c->column_default, "'")).'`');
            $key = trim($c->column_key.' '.str_replace('auto_increment', 'auto_increment', $c->extra));
            $out[] = '| `'.$c->column_name.'` | '.$md($c->column_type).' | '.($c->is_nullable === 'YES' ? 'ya' : '').' | '.$default.' | '.$md($key).' |';
        }
        if (! empty($fks[$table])) {
            $out[] = '';
            $out[] = '**Foreign key:** '.$fks[$table]->map(fn ($f) => '`'.$f->column_name.'` → `'.$f->referenced_table_name.'.'.$f->referenced_column_name.'` (on delete '.strtolower($f->delete_rule).')')->implode('; ');
        }
        $idx = ($indexes[$table] ?? collect())->reject(fn ($i) => $i->index_name === 'PRIMARY');
        if ($idx->isNotEmpty()) {
            $out[] = '';
            $out[] = '**Index:** '.$idx->map(fn ($i) => ($i->non_unique ? '' : 'UNIQUE ').'`'.$i->index_name.'` ('.$i->cols.')')->implode('; ');
        }
        $out[] = '';
    }
}

if ($unknown) {
    $out[] = '## Tabel lain';
    $out[] = '';
    foreach ($unknown as $t) {
        $out[] = '- `'.$t.'`';
    }
    $out[] = '';
}

@mkdir($root.'/docs/database', 0777, true);
file_put_contents($root.'/docs/database/SCHEMA.md', implode("\n", $out));

// ── ERD (Mermaid) per kelompok, dari foreign key aktual ──
$erdGroups = [
    'Inti: pelanggan, layanan, tagihan, pembayaran' => ['customers', 'customer_services', 'service_packages', 'service_catalogs', 'service_package_changes', 'billing_periods', 'billings', 'payments', 'billing_takedown_requests', 'payment_cancellations', 'cancelled_transactions', 'online_payments', 'customer_deposits', 'deposit_allocations', 'deposit_refunds', 'service_refunds', 'customer_compensations', 'compensation_applications', 'collection_targets', 'opening_balance_batches', 'cashier_offices', 'cashier_receipts', 'receipt_prints', 'receipt_reprint_requests', 'revenue_shares', 'mitra_bandwidth_changes', 'mitra_invoice_takedowns', 'mitra_payment_confirmations'],
    'Penagihan kolektif' => ['users', 'collection_collectors', 'collection_teams', 'collection_village_pics', 'collection_assignments', 'collection_assignment_billings', 'collection_visits', 'collection_receipts', 'collection_collector_targets', 'collection_sync_items', 'collection_sync_states', 'collection_duty_sessions', 'collection_locations', 'billings', 'customers', 'payments', 'billing_periods'],
    'Jaringan MikroTik' => ['customer_services', 'service_connections', 'network_routers', 'network_actions', 'network_action_logs', 'network_sync_logs', 'network_monitor_events'],
    'Portal pelanggan' => ['customers', 'customer_accounts', 'customer_account_tokens', 'customer_change_requests', 'online_payments'],
    'Landing page' => ['landing_package_displays', 'landing_promos', 'landing_promo_package', 'service_packages'],
];
$erd = ['# ERD (dibuat otomatis)', '', '> **Jangan edit manual.** Dibuat oleh `php docs/tools/gen_schema.php` dari foreign key aktual. Kolom detail: [SCHEMA.md](SCHEMA.md).', '> Relasi tanpa foreign key (mis. `audit_logs.auditable_*` polimorfik, `created_by`/`updated_by` ke `users`) tidak digambar agar diagram tetap terbaca.', ''];
foreach ($erdGroups as $title => $set) {
    $set = array_values(array_intersect($set, $tables));
    $lines = [];
    foreach ($set as $table) {
        foreach ($fks[$table] ?? [] as $f) {
            if (! in_array($f->referenced_table_name, $set, true) || in_array($f->column_name, ['created_by', 'updated_by', 'assigned_by', 'ended_by', 'reviewed_by', 'verified_by', 'approved_by', 'requested_by', 'cancelled_by'], true)) {
                continue;
            }
            $nullable = ($columns[$table] ?? collect())->firstWhere('column_name', $f->column_name)?->is_nullable === 'YES';
            $lines[] = '    '.Str::upper($f->referenced_table_name).' ||--'.($nullable ? 'o{' : '|{').' '.Str::upper($table).' : "'.$f->column_name.'"';
        }
    }
    $erd[] = '## '.$title;
    $erd[] = '';
    $erd[] = '```mermaid';
    $erd[] = 'erDiagram';
    foreach (array_unique($lines) as $l) {
        $erd[] = $l;
    }
    $erd[] = '```';
    $erd[] = '';
}
file_put_contents($root.'/docs/database/ERD.md', implode("\n", $erd));

echo 'SCHEMA.md & ERD.md ditulis: '.count($tables).' tabel'.($unknown ? ' (tanpa deskripsi: '.implode(', ', $unknown).')' : '').PHP_EOL;
