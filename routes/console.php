<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduler (Phase 7 — Billing Automation)
|--------------------------------------------------------------------------
| Server wajib menjalankan setiap menit:  php artisan schedule:run
| (cron Linux, atau Task Scheduler di Windows/XAMPP). Lihat docs/OPERATIONS.md.
*/

Schedule::command('billing:generate-monthly')
    ->dailyAt('01:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();
