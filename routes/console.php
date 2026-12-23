<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Pengingat harian Fase 5: deadline task, kontrak/masa percobaan,
// aset lewat tanggal kembali, persetujuan menunggu. Aman dijalankan
// berkali-kali (dedupe per hari). Server produksi perlu cron:
// * * * * * cd /path/aplikasi && php artisan schedule:run >> /dev/null 2>&1
Schedule::command('reminders:daily')->dailyAt('07:00');

// Backup database harian (Fase 6C) ke storage/app/private/backups
// dengan rotasi config('backup.retention') berkas.
Schedule::command('backup:database')->dailyAt('02:00');
