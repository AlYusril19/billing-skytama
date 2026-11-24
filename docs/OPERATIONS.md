# Skytama Billing — Operasional Server

## Setelah update kode

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Migration Phase 7 (`2026_11_24_100000_add_billing_automation`):

- menambah index unik `billings (billing_period_id, customer_service_id)` — satu layanan satu billing per periode;
- menambah konfigurasi `auto_generate_enabled` (default **nonaktif**) dan `auto_generate_day` (default 1).
  Nilai konfigurasi yang sudah diatur tidak ditimpa.

> Sebelum migrate di production, pastikan tidak ada billing ganda untuk layanan & periode yang sama
> (sebelumnya dicegah di aplikasi, jadi seharusnya tidak ada):
>
> ```sql
> SELECT billing_period_id, customer_service_id, COUNT(*) FROM billings
> GROUP BY billing_period_id, customer_service_id HAVING COUNT(*) > 1;
> ```

## Zona waktu

`.env`: `APP_TIMEZONE=Asia/Jakarta` **disarankan** sebelum dipakai production. Tanggal jatuh tempo
dan status overdue memakai tanggal "hari ini" menurut zona waktu ini. Dengan nilai default `UTC`,
hari baru dimulai pukul 07:00 WIB.

Catatan: mengubah zona waktu juga menggeser tampilan jam data lama (`created_at` dsb.) sebesar 7 jam.

## Scheduler (generate billing otomatis)

Aktifkan di **Konfigurasi → Penagihan → Generate billing otomatis**, lalu pastikan scheduler Laravel berjalan.

Linux (cron):

```cron
* * * * * cd /path/ke/billing && php artisan schedule:run >> /dev/null 2>&1
```

Windows / XAMPP (Task Scheduler, setiap 1 menit):

```
Program : C:\xampp\php\php.exe
Argumen : artisan schedule:run
Start in: C:\xampp\htdocs\billing - by Claude
```

Jadwal: `billing:generate-monthly` setiap hari 01:00 WIB. Mulai tanggal `auto_generate_day`, periode bulan
berjalan dibuat otomatis (tanggal penagihan = `billing_day`) lalu digenerate. Hari-hari berikutnya hanya
menagih layanan yang baru aktif.

Uji manual:

```bash
php artisan schedule:list
php artisan billing:generate-monthly --date=2026-12-01          # mengikuti konfigurasi
php artisan billing:generate-monthly --date=2026-12-01 --force  # abaikan aktif/tanggal
```

Hasil generate otomatis dicatat di `storage/logs/laravel.log`.
