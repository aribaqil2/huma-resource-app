<?php

/*
|--------------------------------------------------------------------------
| Backup Database (Fase 6C)
|--------------------------------------------------------------------------
|
| Berkas hasil `php artisan backup:database` disimpan terkompresi gzip
| di direktori private (tidak pernah URL publik) dan dirotasi: hanya
| sejumlah `retention` berkas terbaru yang dipertahankan.
*/

return [
    'directory' => env('BACKUP_DIRECTORY', storage_path('app/private/backups')),

    'retention' => (int) env('BACKUP_RETENTION', 7),

    // Biner mysqldump untuk koneksi MySQL/MariaDB (boleh path absolut).
    'mysqldump_binary' => env('BACKUP_MYSQLDUMP_BINARY', 'mysqldump'),
];
