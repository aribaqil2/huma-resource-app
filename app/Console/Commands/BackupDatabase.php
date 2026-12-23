<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackupService;
use Illuminate\Console\Command;

/**
 * Backup database harian (dijadwalkan di routes/console.php).
 * Hasil gzip di storage/app/private/backups dengan rotasi retensi.
 */
class BackupDatabase extends Command
{
    protected $signature = 'backup:database';

    protected $description = 'Buat backup database terkompresi gzip dan rotasi berkas lama';

    public function handle(DatabaseBackupService $backups): int
    {
        try {
            $path = $backups->create();
        } catch (\Throwable $e) {
            $this->error('Backup gagal: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Backup selesai: {$path}");

        return self::SUCCESS;
    }
}
